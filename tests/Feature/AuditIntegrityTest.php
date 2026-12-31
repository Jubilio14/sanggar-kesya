<?php

use App\Models\ProductHistory;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\UserAccountService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

function auditOwner(): User
{
    return User::factory()->create(['name' => 'Owner Awal', 'username' => 'owner-audit', 'is_superadmin' => true]);
}

function auditProduct(User $owner): \App\Models\Product
{
    return app(CatalogService::class)->saveProduct($owner, [
        'name' => 'Baju Audit', 'is_active' => true,
    ]);
}

test('separate user changes retain their own timestamps and before after snapshots', function () {
    $accounts = app(UserAccountService::class);
    $owner = auditOwner();
    $this->travelTo(now()->setDate(2026, 12, 13)->setTime(9, 0));
    $user = $accounts->create('Awal', 'kasir-audit', 'password', $owner);
    $accounts->updateIdentity($owner, $user, 'Minggu', $user->username);
    $first = $user->histories()->latest('id')->firstOrFail();
    $this->travelTo(now()->setDate(2026, 12, 14)->setTime(9, 0));
    $accounts->updateIdentity($owner, $user, 'Senin', $user->username);
    $second = $user->histories()->latest('id')->firstOrFail();
    expect($user->refresh()->name)->toBe('Senin')
        ->and($user->histories()->count())->toBe(3)
        ->and($first->refresh()->before['name'])->toBe('Awal')
        ->and($first->after['name'])->toBe('Minggu')
        ->and($first->created_at->toDateString())->toBe('2026-12-13')
        ->and($second->before['name'])->toBe('Minggu')
        ->and($second->after['name'])->toBe('Senin')
        ->and($second->created_at->toDateString())->toBe('2026-12-14');
    $this->travelBack();
});

test('historical actor identity does not change when the actor renames their account', function () {
    $accounts = app(UserAccountService::class);
    $owner = auditOwner();
    $user = $accounts->create('Kasir Audit', 'kasir-audit', 'password', $owner);
    $product = auditProduct($owner);
    $accounts->updateProfile($owner, 'Owner Baru', 'owner-baru');
    $selfHistory = $owner->histories()->sole();
    expect($selfHistory->actor_snapshot['name'])->toBe('Owner Awal')
        ->and($selfHistory->after['name'])->toBe('Owner Baru')
        ->and($user->histories()->sole()->actor_snapshot['username'])->toBe('owner-audit')
        ->and($product->histories()->sole()->actor_snapshot['name'])->toBe('Owner Awal');
    // Even a stale actor instance must use the identity read under the database lock.
    app(CatalogService::class)->saveProduct($owner, ['name' => 'Baju Audit Baru', 'is_active' => true], $product);
    expect($product->histories()->latest('id')->firstOrFail()->actor_snapshot['name'])->toBe('Owner Baru');
    $this->actingAs($owner->refresh())->get(route('admin.users.show', $user))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('histories.data.0.actor.name', 'Owner Awal')->where('histories.data.0.actor_is_historical', true));
    $this->get(route('admin.products.history', $product))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('histories.data.1.actor.name', 'Owner Awal')->where('histories.data.1.actor_is_historical', true));
});

test('repeated product changes and activation events append history without overwriting', function () {
    $owner = auditOwner();
    $product = auditProduct($owner);
    $catalog = app(CatalogService::class);
    $catalog->saveProduct($owner, ['name' => 'Baju Baru', 'is_active' => true], $product);
    $catalog->saveProduct($owner, ['name' => 'Baju Kedua', 'is_active' => true], $product);
    $data = ['name' => $product->name, 'is_active' => false];
    $catalog->saveProduct($owner, $data, $product);
    $catalog->saveProduct($owner, $data, $product); // no-op
    $catalog->saveProduct($owner, [...$data, 'is_active' => true], $product);
    $logs = $product->histories()->orderBy('id')->get();
    expect($logs)->toHaveCount(5)
        ->and($logs[1]->after['name'])->toBe('Baju Baru')
        ->and($logs[2]->before['name'])->toBe('Baju Baru')
        ->and($logs[2]->after['name'])->toBe('Baju Kedua')
        ->and($logs[3]->after['is_active'])->toBeFalse()
        ->and($logs[4]->after['is_active'])->toBeTrue();
});

test('service rejects invalid profile and password writes even without a form request', function () {
    $user = auditOwner();
    $accounts = app(UserAccountService::class);
    expect(fn () => $accounts->updateProfile($user, ' ', 'invalid@email'))->toThrow(ValidationException::class);
    expect(fn () => $accounts->changePassword($user, 'password', 'short', 'unused-session'))->toThrow(ValidationException::class);
    expect($user->refresh()->name)->toBe('Owner Awal')
        ->and(Hash::check('password', $user->password))->toBeTrue()
        ->and($user->histories()->count())->toBe(0);
});

test('history model changes and hard deletion of audited entities are rejected', function () {
    $owner = auditOwner();
    $user = app(UserAccountService::class)->create('Kasir Audit', 'kasir-audit', 'password', $owner);
    $product = auditProduct($owner);
    $entry = $product->histories()->sole();
    expect(fn () => $entry->update(['action' => 'forged']))->toThrow(LogicException::class);
    expect(fn () => $entry->delete())->toThrow(LogicException::class);
    expect(fn () => $product->delete())->toThrow(QueryException::class);
    expect(fn () => $user->delete())->toThrow(QueryException::class);
    expect($product->histories()->count())->toBe(1)->and($user->histories()->count())->toBe(1);
});

test('catalog mutation rolls back when appending its history fails', function () {
    $owner = auditOwner();
    $product = auditProduct($owner);
    Event::listen('eloquent.creating: '.ProductHistory::class, function () {
        throw new RuntimeException('Simulated audit insert failure');
    });
    try {
        expect(fn () => app(CatalogService::class)->saveProduct($owner, ['name' => 'Gagal', 'is_active' => true], $product))
            ->toThrow(RuntimeException::class, 'Simulated audit insert failure');
    } finally {
        Event::forget('eloquent.creating: '.ProductHistory::class);
    }
    expect($product->refresh()->name)->toBe('Baju Audit')->and($product->histories()->count())->toBe(1);
});
