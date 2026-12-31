<?php

use App\Models\Rental;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\CustomerService;
use App\Services\RentalSettingService;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function checkoutFixture(): array
{
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create();
    \App\Models\RentalSetting::query()->update(['daily_rate' => 50000]); // Test fixture only.
    $customer = app(CustomerService::class)->save($owner, ['name' => 'Pelanggan', 'phone' => '081234567890']);
    $product = app(CatalogService::class)->saveProduct($owner, ['name' => 'Kebaya', 'is_active' => true]);
    $payload = [
        'request_id' => (string) Str::uuid(), 'customer_ulid' => $customer->ulid,
        'pickup_date' => '2026-12-16', 'due_date' => '2026-12-18',
        'items' => [['product_ulid' => $product->ulid, 'quantity' => 2]],
        'payment_method' => 'cash', 'expected_subtotal' => 200000, 'expected_policy_revision' => 1,
    ];
    return compact('owner', 'cashier', 'customer', 'product', 'payload');
}

test('active cashier and superadmin can open checkout while guests and inactive accounts cannot', function () {
    $this->get(route('pos.rentals.create'))->assertRedirect(route('login'));
    foreach ([false, true] as $superadmin) {
        $this->actingAs(User::factory()->create(['is_superadmin' => $superadmin]))->get(route('pos.rentals.create'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('pos/rentals/Create')->where('today', now('Asia/Jakarta')->toDateString()));
    }
    $this->actingAs(User::factory()->create(['is_active' => false]))->get(route('pos.rentals.create'))->assertRedirect(route('login'));
});

test('checkout rejects a stale subtotal without creating rental or allocating stock', function () {
    $f = checkoutFixture();
    $this->actingAs($f['cashier'])->postJson(route('pos.rentals.store'), [...$f['payload'], 'expected_subtotal' => 100000])
        ->assertUnprocessable()->assertJsonValidationErrors('expected_subtotal');
    expect(Rental::count())->toBe(0)->and($f['product']->refresh()->rented_quantity)->toBe(0);
    $this->postJson(route('pos.rentals.store'), $f['payload'])->assertCreated()->assertJsonPath('data.total_amount', 200000);
});

test('checkout rejects stale late fee policy and accepts the newly reviewed revision', function () {
    $f = checkoutFixture();
    app(RentalSettingService::class)->update($f['owner'], ['late_fee_enabled' => true, 'late_fee_mode' => 'transaction', 'late_fee_rate' => 10000, 'revision' => 1, 'reason' => 'Kebijakan baru']);
    $this->actingAs($f['cashier'])->postJson(route('pos.rentals.store'), $f['payload'])->assertUnprocessable()->assertJsonValidationErrors('expected_policy_revision');
    expect(Rental::count())->toBe(0)->and($f['product']->refresh()->rented_quantity)->toBe(0);
    $this->postJson(route('pos.rentals.store'), [...$f['payload'], 'expected_policy_revision' => 2])->assertCreated()->assertJsonPath('data.late_fee_snapshot.revision', 2);
});

test('checkout retry retains the original transaction and snapshot after a policy change', function () {
    $f = checkoutFixture();
    $this->actingAs($f['cashier'])->postJson(route('pos.rentals.store'), $f['payload'])->assertCreated();
    $rental = Rental::sole();
    app(RentalSettingService::class)->update($f['owner'], ['late_fee_enabled' => true, 'late_fee_mode' => 'item', 'late_fee_rate' => 10000, 'revision' => 1, 'reason' => 'Kebijakan baru']);
    $this->postJson(route('pos.rentals.store'), $f['payload'])->assertOk()->assertJsonPath('data.ulid', $rental->ulid)->assertJsonPath('data.late_fee_snapshot.revision', 1);
    expect(Rental::count())->toBe(1)->and($f['product']->refresh()->rented_quantity)->toBe(0)->and($rental->histories()->count())->toBe(1);
});

test('cashier checkout supports free sponsor rental with complete audit record and no stock mutation', function () {
    $f = checkoutFixture();
    $this->actingAs($f['cashier'])->postJson(route('pos.rentals.store'), [...$f['payload'], 'discount' => 200000, 'discount_reason' => 'Sponsor acara', 'payment_method' => null])
        ->assertCreated()->assertJsonPath('data.total_amount', 0)->assertJsonPath('data.payment_method_snapshot', null);
    $rental = Rental::sole();
    expect($rental->histories()->sole()->after['discount_reason'])->toBe('Sponsor acara')->and($f['product']->refresh()->rented_quantity)->toBe(0);
});
