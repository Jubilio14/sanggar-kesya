<?php

use App\Models\Customer;
use App\Models\CustomerHistory;
use App\Models\User;
use App\Services\CustomerService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

function customerOwner(): User
{
    return User::factory()->create(['is_superadmin' => true, 'name' => 'Owner Awal']);
}

function customerData(array $overrides = []): array
{
    return array_replace(['name' => 'Putri Amelia', 'phone' => '081234567890', 'address' => null, 'notes' => null], $overrides);
}

function customerFixture(User $owner, array $overrides = []): Customer
{
    return app(CustomerService::class)->save($owner, customerData($overrides));
}

test('customer management endpoints are restricted to superadmins', function () {
    $customer = customerFixture(customerOwner());
    $this->get(route('admin.customers.index'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create());
    $this->get(route('admin.customers.index'))->assertForbidden();
    $this->get(route('admin.customers.show', $customer))->assertForbidden();
    $this->postJson(route('admin.customers.store'), customerData())->assertForbidden();
    $this->patchJson(route('admin.customers.update', $customer), customerData())->assertForbidden();
    $this->patchJson(route('admin.customers.status', $customer), ['is_active' => false, 'reason' => 'Uji'])->assertForbidden();
});

test('new customer has normalized phone public ulid and immutable creation snapshot', function () {
    $owner = customerOwner();
    $this->actingAs($owner)->post(route('admin.customers.store'), ['name' => '  Putri Amelia  ', 'phone' => '+62 812-3456-7890'])
        ->assertSessionHasNoErrors();
    $customer = Customer::where('name', 'Putri Amelia')->sole();
    expect(Str::isUlid($customer->ulid))->toBeTrue()
        ->and($customer->phone)->toBe('081234567890')
        ->and($customer->is_active)->toBeTrue();
    $entry = $customer->histories()->sole();
    expect($entry->action)->toBe('created')->and($entry->before)->toBeNull()
        ->and($entry->after['phone'])->toBe('081234567890')
        ->and($entry->actor_id)->toBe($owner->id)
        ->and($entry->actor_snapshot['name'])->toBe('Owner Awal');
});

test('customer filters run on backend and numeric ids are not route identifiers', function () {
    $owner = customerOwner();
    $customer = customerFixture($owner);
    $other = customerFixture($owner, ['name' => 'Sarah', 'phone' => '081234567890']);
    app(CustomerService::class)->setStatus($owner, $other, ['is_active' => false, 'reason' => 'Uji']);
    $this->actingAs($owner)->get(route('admin.customers.index', ['search' => '+62 812-3456', 'status' => 'active']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/customers/Index')->where('rows.total', 1)->where('rows.data.0.ulid', $customer->ulid)->missing('rows.data.0.id'));
    $this->get(route('admin.customers.index', ['search' => 'Sarah']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('rows.total', 1)->where('rows.data.0.ulid', $other->ulid));
    $this->get(route('admin.customers.show', ['customer' => $customer->id]))->assertNotFound();
});

test('invalid customer identity and unauthorized status fields fail backend validation', function () {
    $owner = customerOwner();
    $customer = customerFixture($owner);
    $this->actingAs($owner)->postJson(route('admin.customers.store'), customerData(['name' => ' ', 'phone' => 'not-a-number']))
        ->assertUnprocessable()->assertJsonValidationErrors(['name', 'phone']);
    $this->patchJson(route('admin.customers.update', $customer), customerData(['is_active' => false, 'ulid' => (string) Str::ulid()]))
        ->assertUnprocessable()->assertJsonValidationErrors(['is_active', 'ulid']);
    expect($customer->refresh()->is_active)->toBeTrue()->and($customer->histories()->count())->toBe(1);
});

test('repeated identity changes preserve separate timestamps and no op does not create history', function () {
    $owner = customerOwner();
    $service = app(CustomerService::class);
    $this->travelTo(now()->setDate(2026, 12, 13)->setTime(9, 0));
    $customer = customerFixture($owner);
    $service->save($owner, customerData(['name' => 'Minggu']), $customer);
    $this->travelTo(now()->setDate(2026, 12, 14)->setTime(9, 0));
    $this->actingAs($owner)->patch(route('admin.customers.update', $customer), customerData(['name' => 'Senin']))->assertSessionHasNoErrors();
    $service->save($owner, customerData(['name' => 'Senin']), $customer);
    $logs = $customer->histories()->orderBy('id')->get();
    expect($logs)->toHaveCount(3)->and($logs[1]->before['name'])->toBe('Putri Amelia')
        ->and($logs[1]->after['name'])->toBe('Minggu')->and($logs[1]->created_at->toDateString())->toBe('2026-12-13')
        ->and($logs[2]->before['name'])->toBe('Minggu')->and($logs[2]->after['name'])->toBe('Senin')
        ->and($logs[2]->created_at->toDateString())->toBe('2026-12-14');
    $this->travelBack();
});

test('activation and deactivation are separate events with required reasons', function () {
    $owner = customerOwner();
    $customer = customerFixture($owner);
    $this->actingAs($owner)->patchJson(route('admin.customers.status', $customer), ['is_active' => false, 'reason' => ' '])
        ->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->patch(route('admin.customers.status', $customer), ['is_active' => false, 'reason' => 'Tidak aktif'])->assertSessionHasNoErrors();
    expect($customer->refresh()->is_active)->toBeFalse();
    $this->patch(route('admin.customers.status', $customer), ['is_active' => true, 'reason' => 'Aktif kembali'])->assertSessionHasNoErrors();
    $logs = $customer->histories()->orderBy('id')->get();
    expect($logs)->toHaveCount(3)->and($logs[1]->action)->toBe('deactivated')
        ->and($logs[1]->before['is_active'])->toBeTrue()->and($logs[1]->after['is_active'])->toBeFalse()
        ->and($logs[1]->reason)->toBe('Tidak aktif')->and($logs[2]->action)->toBe('activated')
        ->and($customer->refresh()->is_active)->toBeTrue();
});

test('historical customer actor is retained after user identity changes', function () {
    $owner = customerOwner();
    $customer = customerFixture($owner);
    app(\App\Services\UserAccountService::class)->updateProfile($owner, 'Owner Baru', $owner->username);
    app(CustomerService::class)->save($owner, customerData(['name' => 'Putri Baru']), $customer);
    $this->actingAs($owner->refresh())->get(route('admin.customers.show', $customer))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/customers/Show')->where('histories.data.0.actor.name', 'Owner Baru')->where('histories.data.1.actor.name', 'Owner Awal')->missing('customer.id'));
});

test('customer service enforces validation and current authorization without controller', function () {
    $owner = customerOwner();
    $service = app(CustomerService::class);
    expect(fn () => $service->save($owner, customerData(['phone' => 'abc'])))->toThrow(ValidationException::class);
    expect(fn () => $service->save(User::factory()->create(), customerData()))->toThrow(AuthorizationException::class);
    // A stale model must not retain old privileges after access changes in the database.
    User::whereKey($owner->id)->update(['is_active' => false]);
    expect(fn () => $service->save($owner, customerData()))->toThrow(AuthorizationException::class);
    expect(Customer::count())->toBe(0);
});

test('customer history model cannot be updated deleted or lost by hard deleting customer', function () {
    $customer = customerFixture(customerOwner());
    $entry = $customer->histories()->sole();
    expect(fn () => $entry->update(['action' => 'forged']))->toThrow(LogicException::class);
    expect(fn () => $entry->delete())->toThrow(LogicException::class);
    expect(fn () => $customer->delete())->toThrow(QueryException::class);
    expect($customer->histories()->count())->toBe(1);
});

test('customer mutation rolls back when history insert fails', function () {
    $owner = customerOwner();
    $customer = customerFixture($owner);
    Event::listen('eloquent.creating: '.CustomerHistory::class, function () {
        throw new RuntimeException('Simulated customer history failure');
    });
    try {
        expect(fn () => app(CustomerService::class)->save($owner, customerData(['name' => 'Should rollback']), $customer))
            ->toThrow(RuntimeException::class, 'Simulated customer history failure');
    } finally {
        Event::forget('eloquent.creating: '.CustomerHistory::class);
    }
    expect($customer->refresh()->name)->toBe('Putri Amelia')->and($customer->histories()->count())->toBe(1);
});
