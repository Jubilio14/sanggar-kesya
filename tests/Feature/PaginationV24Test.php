<?php

use App\Models\User;
use App\Services\CatalogService;
use App\Services\CustomerService;
use Inertia\Testing\AssertableInertia as Assert;

function paginationV24Fixture(): array
{
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create();
    foreach (range(1, 26) as $i) {
        app(CatalogService::class)->saveProduct($owner, [
            'name' => sprintf('Kebaya %02d', $i), 'is_active' => $i <= 25,
        ]);
        app(CustomerService::class)->save($owner, [
            'name' => sprintf('Pelanggan %02d', $i), 'phone' => sprintf('08123456%04d', $i),
        ]);
    }
    return compact('owner', 'cashier');
}

test('master pagination honours allowed sizes, retains search and status, and bounds invalid sizes', function () {
    $f = paginationV24Fixture();
    $this->actingAs($f['owner'])->get(route('admin.catalog.index', ['search' => 'Kebaya', 'status' => 'active', 'per_page' => 10, 'page' => 2]))
        ->assertOk()->assertInertia(fn (Assert $p) => $p->where('rows.total', 25)->where('rows.per_page', 10)
            ->where('rows.current_page', 2)->where('rows.from', 11)->where('rows.to', 20)
            ->has('rows.data', 10)->where('rows.data.0.name', 'Kebaya 11')
            ->where('rows.next_page_url', fn ($url) => str_contains($url, 'per_page=10') && str_contains($url, 'status=active') && str_contains($url, 'search=Kebaya')));
    $this->get(route('admin.catalog.index', ['per_page' => 999999]))
        ->assertOk()->assertInertia(fn (Assert $p) => $p->where('rows.per_page', 25)->has('rows.data', 25));
    $this->get(route('admin.catalog.index', ['per_page' => [100]]))
        ->assertOk()->assertInertia(fn (Assert $p) => $p->where('rows.per_page', 25));
    $this->get(route('admin.customers.index', ['per_page' => 10, 'page' => 3]))
        ->assertOk()->assertInertia(fn (Assert $p) => $p->where('rows.per_page', 10)->where('rows.total', 26)->has('rows.data', 6));
    $this->actingAs($f['cashier'])->get(route('admin.catalog.index', ['per_page' => 100]))->assertForbidden();
});

test('cashier can page through eligible products and customers without leaking private fields', function () {
    $f = paginationV24Fixture();
    $this->actingAs($f['cashier'])->getJson(route('pos.products.index', ['paginate' => 1, 'per_page' => 10, 'page' => 3]))
        ->assertOk()->assertJsonPath('data.total', 25)->assertJsonPath('data.current_page', 3)->assertJsonPath('data.last_page', 3)
        ->assertJsonCount(5, 'data.items')->assertJsonPath('data.items.0.name', 'Kebaya 21')->assertJsonMissingPath('data.items.0.image_path');
    $this->getJson(route('pos.customers.index', ['paginate' => 1, 'per_page' => 10, 'page' => 3]))
        ->assertOk()->assertJsonPath('data.total', 26)->assertJsonCount(6, 'data.items')
        ->assertJsonPath('data.items.0.name', 'Pelanggan 21')->assertJsonMissingPath('data.items.0.address');
    $this->getJson(route('pos.products.index', ['paginate' => 1, 'per_page' => 500]))->assertUnprocessable()->assertJsonValidationErrors('per_page');
    // The existing search and selected-product quote contract stays unchanged.
    $this->getJson(route('pos.products.index'))->assertOk()->assertJsonCount(25, 'data');
    $selected = \App\Models\Product::where('name', 'Kebaya 01')->sole();
    $this->getJson(route('pos.products.index', ['product_ulids' => [$selected->ulid]]))->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.ulid', $selected->ulid);
});

test('detail pagination parameters are independent', function () {
    $f = paginationV24Fixture();
    $customer = \App\Models\Customer::where('name', 'Pelanggan 01')->sole();
    $this->actingAs($f['owner'])->get(route('admin.customers.show', [
        'customer' => $customer, 'history_per_page' => 10, 'rental_per_page' => 50,
    ]))->assertOk()->assertInertia(fn (Assert $p) => $p->where('histories.per_page', 10)->where('rentals.per_page', 50));
});
