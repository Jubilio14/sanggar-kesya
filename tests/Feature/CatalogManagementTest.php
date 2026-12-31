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
    return app(CatalogService::class)->saveProduct($owner, ['name' => 'Kebaya Pink', 'is_active' => true]);
}

test('cashier cannot administer master catalog', function () {
    $product = catalogFixture(catalogOwner());
    $this->actingAs(User::factory()->create());
    $this->get(route('admin.catalog.index'))->assertForbidden();
    $this->postJson(route('admin.products.store'), [])->assertForbidden();
    $this->patchJson(route('admin.products.update', $product), [])->assertForbidden();
    $this->get(route('admin.products.history', $product))->assertForbidden();
});

test('owner creates a named active type without price quantity or category', function () {
    $owner = catalogOwner();
    $this->actingAs($owner)->post(route('admin.products.store'), ['name' => 'Jas Hitam', 'is_active' => true])->assertSessionHasNoErrors();
    $product = Product::where('name', 'Jas Hitam')->sole();
    expect(Str::isUlid($product->ulid))->toBeTrue()->and($product->total_quantity)->toBe(0)->and($product->getRawOriginal('category_id'))->toBeNull();
    expect($product->histories()->sole()->action)->toBe('created')->and($product->histories()->sole()->actor_id)->toBe($owner->id);
});

test('catalog list exposes only public identity and state', function () {
    $owner = catalogOwner(); $product = catalogFixture($owner);
    $this->actingAs($owner)->get(route('admin.catalog.index', ['search' => 'Pink', 'status' => 'active']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/catalog/Index')->where('rows.total', 1)->where('rows.data.0.ulid', $product->ulid)->missing('rows.data.0.available_quantity')->missing('rows.data.0.rental_price')->missing('rows.data.0.id'));
    $this->get(route('admin.products.history', ['product' => $product->id]))->assertNotFound();
});

test('duplicate names and attempts to set obsolete price or quantity are rejected', function () {
    $owner = catalogOwner(); $product = catalogFixture($owner);
    $data = ['name' => $product->name, 'is_active' => true];
    $this->actingAs($owner)->postJson(route('admin.products.store'), [...$data, 'rental_price' => 100, 'total_quantity' => 0])->assertUnprocessable()->assertJsonValidationErrors(['rental_price', 'total_quantity']);
    $this->postJson(route('admin.products.store'), $data)->assertUnprocessable()->assertJsonValidationErrors('name');
});

test('master edits preserve legacy stock and price but can deactivate any type', function () {
    $owner = catalogOwner(); $product = catalogFixture($owner);
    $product->forceFill(['total_quantity' => 6, 'rented_quantity' => 3, 'rental_price' => 50000])->save();
    $data = ['name' => 'Kebaya Baru', 'is_active' => false];
    $this->actingAs($owner)->patchJson(route('admin.products.update', $product), [...$data, 'total_quantity' => 1, 'rented_quantity' => 1, 'available_quantity' => 1])->assertUnprocessable()->assertJsonValidationErrors(['total_quantity', 'rented_quantity', 'available_quantity']);
    $this->patch(route('admin.products.update', $product), $data)->assertSessionHasNoErrors();
    expect($product->refresh()->total_quantity)->toBe(6)->and($product->rented_quantity)->toBe(3)->and($product->rental_price)->toBe(50000)->and($product->is_active)->toBeFalse()->and($product->histories()->count())->toBe(2);
    $this->postJson('/admin/products/'.$product->ulid.'/stock', ['delta' => 1, 'reason' => 'Obsolete'])->assertNotFound();
});

test('catalog history still records master edits with actor', function () {
    $owner = catalogOwner(); $product = catalogFixture($owner);
    app(CatalogService::class)->saveProduct($owner, ['name' => 'Kebaya Baru', 'is_active' => true], $product);
    $this->actingAs($owner)->get(route('admin.products.history', $product))->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/catalog/History')->where('histories.data.0.action', 'updated')->where('histories.data.0.after.name', 'Kebaya Baru')->where('histories.data.0.actor.name', $owner->name));
});
