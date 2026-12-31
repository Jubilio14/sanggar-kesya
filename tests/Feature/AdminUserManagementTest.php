<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function kesyaOwner(): User
{
    return User::factory()->create(['is_superadmin' => true]);
}

test('only active superadmins may use account management endpoints', function () {
    $cashier = User::factory()->create();
    $target = kesyaOwner();
    $this->get(route('admin.users.index'))->assertRedirect(route('login'));
    $this->actingAs($cashier);
    $this->get(route('admin.users.index'))->assertForbidden();
    $this->get(route('admin.users.show', $target))->assertForbidden();
    $this->postJson(route('admin.users.store'), [])->assertForbidden();
    $this->patchJson(route('admin.users.update', $target), [])->assertForbidden();
    $this->patchJson(route('admin.users.access', $target), [])->assertForbidden();
    $this->putJson(route('admin.users.password', $target), [])->assertForbidden();
    $inactive = User::factory()->create(['is_superadmin' => true, 'is_active' => false]);
    $this->actingAs($inactive)->get(route('admin.users.index'))->assertRedirect(route('login'));
});

test('superadmin can search and filter accounts without exposing credentials', function () {
    $owner = kesyaOwner();
    $cashier = User::factory()->create(['name' => 'Kasir Bunga', 'username' => 'bunga01']);
    User::factory()->create(['name' => 'Kasir Bunga Nonaktif', 'is_active' => false]);
    $this->actingAs($owner)->get(route('admin.users.index', ['search' => 'Bunga', 'status' => 'active']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/users/Index')
            ->where('users.total', 1)->where('users.data.0.ulid', $cashier->ulid)
            ->missing('users.data.0.password')->missing('users.data.0.remember_token')->missing('users.data.0.id')
            ->where('account', null)->where('histories', null));
});

test('account list prioritizes all superadmins before applying pagination and sorts names within each role', function () {
    $owner = User::factory()->create(['is_superadmin' => true, 'name' => 'Zeta']);
    $second = User::factory()->create(['is_superadmin' => true, 'name' => 'Omega', 'is_active' => false]);
    $first = User::factory()->create(['name' => 'Alpha']);
    User::factory()->count(10)->create(['name' => 'Beta']);
    $this->actingAs($owner)->get(route('admin.users.index', ['per_page' => 10]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('users.data.0.ulid', $second->ulid)->where('users.data.1.ulid', $owner->ulid)
            ->where('users.data.2.ulid', $first->ulid)->where('users.total', 13)
            ->has('users.data', 10));
    $this->get(route('admin.users.index', ['per_page' => 10, 'page' => 2]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->has('users.data', 3)
            ->where('users.data.0.is_superadmin', false));
    $this->get(route('admin.users.index', ['status' => 'active']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('users.data.0.ulid', $owner->ulid)->where('users.total', 12));
});

test('detail modal keeps list context and pagination while edits return to the selected account', function () {
    $owner = kesyaOwner();
    $target = app(\App\Services\UserAccountService::class)->create('Kasir Bunga', 'bunga-modal', 'password', $owner);
    $context = ['search' => 'Bunga', 'status' => 'active', 'page' => 1, 'per_page' => 10];
    $route = ['user' => $target, ...$context];
    $this->actingAs($owner)->get(route('admin.users.show', $route))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/users/Index')
            ->where('account.ulid', $target->ulid)->where('users.total', 1)
            ->where('users.per_page', 10)->where('filters.search', 'Bunga')->where('histories.total', 1));
    $this->patch(route('admin.users.update', $route), ['name' => 'Kasir Mawar', 'username' => 'mawar-modal'])
        ->assertRedirect(route('admin.users.show', $route))->assertSessionHasNoErrors();
    $this->get(route('admin.users.show', $route))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/users/Index')
            ->where('account.name', 'Kasir Mawar')->where('users.total', 0)->where('histories.total', 2));
    $this->get(route('admin.users.show', ['user' => $owner, ...$context]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('isSelf', true)->where('account.ulid', $owner->ulid));
});

test('modal history pages remain scoped to the selected user independently of the account list', function () {
    $owner = kesyaOwner();
    $accounts = app(\App\Services\UserAccountService::class);
    $target = $accounts->create('Kasir Riwayat', 'kasir-riwayat', 'password', $owner);
    for ($i = 1; $i <= 11; $i++) {
        $accounts->updateIdentity($owner, $target->refresh(), 'Kasir Riwayat '.$i, 'kasir-riwayat');
    }
    $this->actingAs($owner)->get(route('admin.users.show', [
        'user' => $target, 'search' => 'Riwayat', 'per_page' => 25, 'history_per_page' => 10, 'history_page' => 2,
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/users/Index')
        ->where('account.ulid', $target->ulid)->where('users.total', 1)->where('users.per_page', 25)
        ->where('histories.total', 12)->where('histories.current_page', 2)->has('histories.data', 2)
        ->where('histories.data.1.action', 'created'));
});

test('superadmin creates a cashier with normalized username and history but no implicit elevated access', function () {
    $owner = kesyaOwner();
    $this->actingAs($owner)->post(route('admin.users.store'), [
        'name' => 'Kasir Baru', 'username' => 'Kasir.Baru', 'password' => 'secret-password',
        'password_confirmation' => 'secret-password', 'is_superadmin' => true, 'is_active' => false,
    ])->assertSessionHasNoErrors();
    $account = User::where('username', 'kasir.baru')->sole();
    expect($account->is_active)->toBeTrue()->and($account->is_superadmin)->toBeFalse()
        ->and(Str::isUlid($account->ulid))->toBeTrue()->and(Hash::check('secret-password', $account->password))->toBeTrue();
    $history = $account->histories()->sole();
    expect($history->action)->toBe('created')->and($history->actor_id)->toBe($owner->id);
    expect($history->after)->not->toHaveKey('password');
});

test('account creation rejects duplicate username and invalid password confirmation', function () {
    $owner = kesyaOwner();
    $existing = User::factory()->create(['username' => 'kasir01']);
    $this->actingAs($owner)->postJson(route('admin.users.store'), [
        'name' => 'Duplicate', 'username' => 'KASIR01', 'password' => 'password', 'password_confirmation' => 'wrong',
    ])->assertUnprocessable()->assertJsonValidationErrors(['username', 'password']);
    expect(User::where('username', $existing->username)->count())->toBe(1);
});

test('superadmin can edit identity with history without changing privileges', function () {
    $owner = kesyaOwner();
    $cashier = User::factory()->create(['username' => 'oldname']);
    $this->actingAs($owner)->patch(route('admin.users.update', $cashier), [
        'name' => 'New Cashier', 'username' => 'NEWNAME', 'is_superadmin' => true,
    ])->assertRedirect(route('admin.users.show', $cashier))->assertSessionHasNoErrors();
    expect($cashier->refresh()->username)->toBe('newname')->and($cashier->is_superadmin)->toBeFalse();
    $history = $cashier->histories()->sole();
    expect($history->before['username'])->toBe('oldname')->and($history->after['username'])->toBe('newname')
        ->and($history->actor_id)->toBe($owner->id);
});

test('detail uses public ulid and includes safe history', function () {
    $owner = kesyaOwner();
    $cashier = app(\App\Services\UserAccountService::class)->create('Kasir', 'detail01', 'password', $owner);
    $this->actingAs($owner)->get(route('admin.users.show', $cashier))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/users/Index')
            ->where('account.ulid', $cashier->ulid)->where('isSelf', false)
            ->where('histories.data.0.action', 'created')->where('histories.data.0.actor.username', $owner->username)
            ->missing('account.password')->missing('account.remember_token')->missing('account.id')
            ->missing('histories.data.0.after.password'));
    $this->get(route('admin.users.show', ['user' => $cashier->id]))->assertNotFound();
});

test('access changes require the acting superadmin password and record changes', function () {
    $owner = kesyaOwner();
    $cashier = User::factory()->create();
    $this->actingAs($owner)->patchJson(route('admin.users.access', $cashier), [
        'is_active' => false, 'is_superadmin' => true, 'current_password' => 'wrong',
    ])->assertUnprocessable()->assertJsonValidationErrors('current_password');
    expect($cashier->refresh()->is_active)->toBeTrue()->and($cashier->is_superadmin)->toBeFalse();
    $this->patch(route('admin.users.access', $cashier), [
        'is_active' => true, 'is_superadmin' => true, 'current_password' => 'password',
    ])->assertRedirect(route('admin.users.show', $cashier))->assertSessionHasNoErrors();
    expect($cashier->refresh()->is_superadmin)->toBeTrue();
    $this->patch(route('admin.users.access', $cashier), [
        'is_active' => false, 'is_superadmin' => false, 'current_password' => 'password',
    ])->assertSessionHasNoErrors();
    expect($cashier->refresh()->is_active)->toBeFalse()->and($cashier->histories()->count())->toBe(2);
});

test('superadmin cannot alter own access or reset own password through the admin panel', function () {
    $owner = kesyaOwner();
    $this->actingAs($owner)->patchJson(route('admin.users.access', $owner), [
        'is_active' => false, 'is_superadmin' => false, 'current_password' => 'password',
    ])->assertForbidden();
    $this->putJson(route('admin.users.password', $owner), [
        'password' => 'new-password', 'password_confirmation' => 'new-password', 'current_password' => 'password',
    ])->assertForbidden();
    expect($owner->refresh()->is_active)->toBeTrue()->and($owner->is_superadmin)->toBeTrue();
    expect(Hash::check('password', $owner->password))->toBeTrue();
});

test('admin password reset validates confirmation and current password then revokes target sessions', function () {
    $owner = kesyaOwner();
    $cashier = User::factory()->create();
    DB::table('sessions')->insert(['id' => 'cashier-old-session', 'user_id' => $cashier->id, 'payload' => '', 'last_activity' => time()]);
    $this->actingAs($owner)->putJson(route('admin.users.password', $cashier), [
        'password' => 'new-password', 'password_confirmation' => 'wrong', 'current_password' => 'wrong',
    ])->assertUnprocessable()->assertJsonValidationErrors(['password', 'current_password']);
    $this->put(route('admin.users.password', $cashier), [
        'password' => 'new-password', 'password_confirmation' => 'new-password', 'current_password' => 'password',
    ])->assertRedirect(route('admin.users.show', $cashier))->assertSessionHasNoErrors();
    expect(Hash::check('new-password', $cashier->refresh()->password))->toBeTrue();
    $this->assertDatabaseMissing('sessions', ['id' => 'cashier-old-session']);
    $history = $cashier->histories()->sole();
    expect($history->action)->toBe('password_reset')->and($history->before)->toBeNull()->and($history->after)->toBeNull();
});

test('editing another user rejects a duplicate username and preserves account data', function () {
    $owner = kesyaOwner();
    $cashier = User::factory()->create(['username' => 'cashier01']);
    $this->actingAs($owner)->patchJson(route('admin.users.update', $cashier), [
        'name' => 'New Name', 'username' => strtoupper($owner->username),
    ])->assertUnprocessable()->assertJsonValidationErrors('username');
    expect($cashier->refresh()->username)->toBe('cashier01')->and($cashier->histories()->count())->toBe(0);
});
