<?php

use App\Models\Product;
use App\Models\User;
use App\Services\CatalogService;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function catalogOwner(): User
{
    return User::factory()->create(['is_superadmin' => true]);
}

function catalogFixture(User $owner): Product
{
    $service = app(CatalogService::class);
    return $service->saveProduct($owner, ['name' => 'Kebaya Pink', 'rental_price' => 50000, 'total_quantity' => 6, 'is_active' => true]);
}

test('cashier cannot administer catalog or change stock', function () {
    $product = catalogFixture(catalogOwner());
    $this->actingAs(User::factory()->create());
    $this->get(route('admin.catalog.index'))->assertForbidden();
    $this->postJson(route('admin.products.store'), [])->assertForbidden();
    $this->patchJson(route('admin.products.update', $product), [])->assertForbidden();
    $this->postJson(route('admin.products.stock', $product), [])->assertForbidden();
    $this->get(route('admin.products.history', $product))->assertForbidden();
});

test('owner creates product without category with public ulid and initial history', function () {
    $owner = catalogOwner();
    $this->actingAs($owner)->post(route('admin.products.store'), ['name' => 'Jas Hitam', 'rental_price' => 50000, 'total_quantity' => 6, 'is_active' => true])->assertSessionHasNoErrors();
    $product = Product::where('name', 'Jas Hitam')->sole();
    expect(Str::isUlid($product->ulid))->toBeTrue()->and($product->available_quantity)->toBe(6)->and($product->getRawOriginal('category_id'))->toBeNull();
    expect($product->histories()->sole()->action)->toBe('created')->and($product->histories()->sole()->actor_id)->toBe($owner->id);
});

test('catalog list filters on backend and exposes availability rather than numeric ids', function () {
    $owner = catalogOwner(); $product = catalogFixture($owner);
    $this->actingAs($owner)->get(route('admin.catalog.index', ['search' => 'Pink', 'status' => 'active']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/catalog/Index')->where('rows.total', 1)->where('rows.data.0.ulid', $product->ulid)->where('rows.data.0.available_quantity', 6)->missing('rows.data.0.id'));
    $this->get(route('admin.products.history', ['product' => $product->id]))->assertNotFound();
});

test('duplicate catalog names and invalid price are rejected', function () {
    $owner = catalogOwner(); $product = catalogFixture($owner);
    $data = ['name' => $product->name, 'rental_price' => -1, 'total_quantity' => 0, 'is_active' => true];
    $this->actingAs($owner)->postJson(route('admin.products.store'), $data)->assertUnprocessable()->assertJsonValidationErrors('rental_price');
    $data['rental_price'] = 100;
    $this->postJson(route('admin.products.store'), $data)->assertUnprocessable()->assertJsonValidationErrors('name');
});

test('identity edit does not modify total or rented stock', function () {
    $owner = catalogOwner(); $product = catalogFixture($owner);
    $data = ['name' => 'Kebaya Baru', 'rental_price' => 60000, 'is_active' => true];
    $this->actingAs($owner)->patchJson(route('admin.products.update', $product), [...$data, 'total_quantity' => 1, 'rented_quantity' => 1, 'available_quantity' => 1])->assertUnprocessable()->assertJsonValidationErrors(['total_quantity', 'rented_quantity', 'available_quantity']);
    $this->patch(route('admin.products.update', $product), $data)->assertSessionHasNoErrors();
    expect($product->refresh()->total_quantity)->toBe(6)->and($product->rental_price)->toBe(60000)->and($product->histories()->count())->toBe(2);
});

test('stock adjustment requires reason and never reduces total below rented count', function () {
    $owner = catalogOwner(); $product = catalogFixture($owner);
    // Simulate future rental service reservation; no public endpoint can set this counter.
    $product->forceFill(['rented_quantity' => 3])->save();
    $this->actingAs($owner)->postJson(route('admin.products.stock', $product), ['delta' => -4, 'reason' => 'Rusak'])->assertUnprocessable()->assertJsonValidationErrors('delta');
    $this->postJson(route('admin.products.stock', $product), ['delta' => 1, 'reason' => ''])->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->post(route('admin.products.stock', $product), ['delta' => -2, 'reason' => 'Rusak'])->assertSessionHasNoErrors();
    expect($product->refresh()->total_quantity)->toBe(4)->and($product->available_quantity)->toBe(1)->and($product->histories()->count())->toBe(2);
    $history = $product->histories()->latest('id')->firstOrFail();
    expect($history->before['total_quantity'])->toBe(6)->and($history->after['total_quantity'])->toBe(4)->and($history->reason)->toBe('Rusak');
});

test('rented goods cannot be deactivated', function () {
    $owner = catalogOwner(); $product = catalogFixture($owner);
    $product->forceFill(['rented_quantity' => 1])->save();
    $this->actingAs($owner)->patchJson(route('admin.products.update', $product), ['name' => $product->name, 'rental_price' => 50000, 'is_active' => false])->assertUnprocessable()->assertJsonValidationErrors('is_active');
});

test('catalog history can be viewed by owner with actor and stock change', function () {
    $owner = catalogOwner(); $product = catalogFixture($owner);
    app(CatalogService::class)->adjustStock($owner, $product, 2, 'Stok tambahan');
    $this->actingAs($owner)->get(route('admin.products.history', $product))->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/catalog/History')->where('histories.data.0.action', 'stock_adjusted')->where('histories.data.0.reason', 'Stok tambahan')->where('histories.data.0.actor.name', $owner->name));
});
