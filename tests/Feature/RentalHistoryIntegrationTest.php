<?php

use App\Models\User;
use App\Services\CatalogService;
use App\Services\CustomerService;
use App\Services\RentalManagementService;
use App\Services\RentalService;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function historyIntegrationFixture(): array
{
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create();
    $customer = app(CustomerService::class)->save($owner, ['name' => 'Customer Lama', 'phone' => '081234567890']);
    $other = app(CustomerService::class)->save($owner, ['name' => 'Customer Lain', 'phone' => '081234567890']);
    $product = app(CatalogService::class)->saveProduct($owner, ['name' => 'Kebaya', 'rental_price' => 50000, 'total_quantity' => 50, 'is_active' => true]);
    $payload = ['request_id' => (string) Str::uuid(), 'customer_ulid' => $customer->ulid, 'pickup_date' => '2026-12-16', 'due_date' => '2026-12-18', 'items' => [['product_ulid' => $product->ulid, 'quantity' => 1]], 'payment_method' => 'cash', 'expected_subtotal' => 100000, 'expected_policy_revision' => 1];
    $rental = app(RentalService::class)->create($cashier, $payload);
    return compact('owner', 'cashier', 'customer', 'other', 'product', 'payload', 'rental');
}

test('customer rental history follows the customer foreign key and preserves original identity', function () {
    $f = historyIntegrationFixture();
    app(RentalService::class)->create($f['cashier'], [...$f['payload'], 'request_id' => (string) Str::uuid(), 'customer_ulid' => $f['other']->ulid]);
    app(CustomerService::class)->save($f['owner'], ['name' => 'Customer Baru', 'phone' => '081299999999'], $f['customer']);
    app(CustomerService::class)->setStatus($f['owner'], $f['customer'], ['is_active' => false, 'reason' => 'Tidak aktif']);
    $this->actingAs($f['owner'])->get(route('admin.customers.show', $f['customer']))->assertOk()
        ->assertInertia(fn (Assert $p) => $p->component('admin/customers/Show')
            ->where('customer.name', 'Customer Baru')->where('customer.is_active', false)
            ->where('rentals.total', 1)->where('rentals.data.0.ulid', $f['rental']->ulid)
            ->where('rentals.data.0.customer_snapshot.name', 'Customer Lama')->where('rentals.data.0.total_amount', 100000)
            ->missing('rentals.data.0.id')->missing('rentals.data.0.request_id')->where('histories.total', 3));
    expect($f['rental']->histories()->count())->toBe(1);
});

test('product history links allocations and cancellations to the same immutable rental reference', function () {
    $f = historyIntegrationFixture();
    app(RentalManagementService::class)->cancel($f['owner'], $f['rental'], [
        'revision' => $f['rental']->histories()->max('id'), 'reason' => 'Batal', 'refund_confirmed' => true, 'stock_confirmed' => true, 'payment_method' => 'cash',
    ]);
    $this->actingAs($f['owner'])->get(route('admin.products.history', $f['product']))->assertOk()
        ->assertInertia(fn (Assert $p) => $p->component('admin/catalog/History')->where('histories.total', 3)
            ->where('histories.data.0.action', 'rental_cancelled')->where('histories.data.0.rental_ulid', $f['rental']->ulid)
            ->where('histories.data.1.action', 'rental_allocated')->where('histories.data.1.rental_ulid', $f['rental']->ulid)
            ->where('histories.data.2.rental_ulid', null));
    $this->get(route('admin.customers.show', $f['customer']))->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('rentals.data.0.status', 'cancelled')->where('rentals.data.0.total_amount', 100000));
    $this->get(route('pos.rentals.show', $f['rental']))->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('rental.status', 'cancelled')->where('rental.customer_snapshot.ulid', $f['customer']->ulid)
            ->where('rental.items.0.product_snapshot.ulid', $f['product']->ulid));
});

test('customer rental and profile history pagination are independent', function () {
    $f = historyIntegrationFixture();
    for ($i = 0; $i < 20; $i++) {
        app(RentalService::class)->create($f['cashier'], [...$f['payload'], 'request_id' => (string) Str::uuid()]);
        app(CustomerService::class)->save($f['owner'], ['name' => 'Customer '.$i, 'phone' => '081234567890'], $f['customer']);
    }
    $this->actingAs($f['owner'])->get(route('admin.customers.show', ['customer' => $f['customer'], 'rental_page' => 2, 'history_page' => 1]))->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('rentals.total', 21)->where('rentals.current_page', 2)->has('rentals.data', 1)
            ->where('rentals.data.0.ulid', $f['rental']->ulid)->where('histories.total', 21)->where('histories.current_page', 1)->has('histories.data', 20));
    $this->get(route('admin.customers.show', ['customer' => $f['customer'], 'rental_page' => 1, 'history_page' => 2]))->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('rentals.current_page', 1)->has('rentals.data', 20)->where('histories.current_page', 2)->has('histories.data', 1));
});

test('cross entity navigation does not grant cashier access to administrative data', function () {
    $f = historyIntegrationFixture();
    $this->actingAs($f['cashier'])->get(route('pos.rentals.show', $f['rental']))->assertOk();
    $this->get(route('admin.customers.show', $f['customer']))->assertForbidden();
    $this->get(route('admin.products.history', $f['product']))->assertForbidden();
});
