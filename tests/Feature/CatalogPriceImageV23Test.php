<?php

use App\Models\Product;
use App\Models\Rental;
use App\Models\RentalSetting;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\CustomerService;
use App\Services\RentalSettingService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

function catalogV23Fixture(): array
{
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create();
    $customer = app(CustomerService::class)->save($owner, ['name' => 'Penyewa V23', 'phone' => '081234567890']);
    $setting = app(RentalSettingService::class)->update($owner, [
        'daily_rate' => 40000, 'revision' => RentalSetting::sole()->revision,
        'late_fee_enabled' => false, 'late_fee_mode' => 'transaction', 'late_fee_rate' => 0, 'reason' => 'Tarif awal',
    ]);
    $catalog = app(CatalogService::class);
    $default = $catalog->saveProduct($owner, ['name' => 'Kebaya Premium', 'is_active' => true]);
    $special = $catalog->saveProduct($owner, ['name' => 'Kebaya Biasa', 'is_active' => true, 'daily_rate_override' => 20000]);
    $input = ['request_id' => (string) Str::uuid(), 'customer_ulid' => $customer->ulid,
        'pickup_date' => '2026-12-30', 'due_date' => '2026-12-31', 'payment_method' => 'cash',
        'expected_subtotal' => 60000, 'expected_policy_revision' => $setting->revision,
        'items' => [
            ['product_ulid' => $default->ulid, 'quantity' => 1, 'expected_unit_price' => 40000],
            ['product_ulid' => $special->ulid, 'quantity' => 1, 'expected_unit_price' => 20000],
        ],
    ];
    return compact('owner', 'cashier', 'default', 'special', 'input');
}

function catalogV23Photo(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('garment.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAYAAAAGCAIAAABvrngfAAAAFElEQVQI12NcXlHBgAqYGDAANYUAtV0Bo31S9XAAAAAASUVORK5CYII='));
}

test('catalog price and photo changes require superadmin and validate every submitted value', function () {
    $f = catalogV23Fixture();
    $data = ['name' => 'Kebaya Biasa', 'is_active' => true, 'daily_rate_override' => 30000];
    $route = route('admin.products.update', $f['special']);
    $this->actingAs($f['cashier'])->patchJson($route, $data)->assertForbidden();
    $this->post(route('admin.products.store'), ['name' => 'Unauthorized', 'is_active' => true, 'image' => catalogV23Photo()])->assertForbidden();
    $this->actingAs($f['owner'])->patchJson($route, [...$data, 'daily_rate_override' => 0])->assertUnprocessable()->assertJsonValidationErrors('daily_rate_override');
    $this->patchJson($route, [...$data, 'image_path' => 'anything'])->assertUnprocessable()->assertJsonValidationErrors('image_path');
    $this->patchJson($route, [...$data, 'daily_rate_override' => 1000000001])->assertUnprocessable()->assertJsonValidationErrors('daily_rate_override');
    $this->patch($route, $data)->assertSessionHasNoErrors();
    expect($f['special']->refresh()->daily_rate_override)->toBe(30000)
        ->and($f['special']->histories()->latest('id')->first()->after['daily_rate_override'])->toBe(30000);
    $this->patch($route, [...$data, 'daily_rate_override' => null])->assertSessionHasNoErrors();
    expect($f['special']->refresh()->daily_rate_override)->toBeNull();
});

test('private optional catalog photos support multipart edits and fallback without leaking paths', function () {
    Storage::fake('local');
    $f = catalogV23Fixture();
    $this->get(route('pos.products.image', $f['special']))->assertRedirect(route('login'));
    $this->actingAs($f['owner']);
    $route = route('admin.products.update', $f['special']);
    $data = ['_method' => 'PATCH', 'name' => $f['special']->name, 'is_active' => '1', 'daily_rate_override' => '20000'];
    $this->post($route, [...$data, 'image' => UploadedFile::fake()->createWithContent('bad.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')])->assertSessionHasErrors('image');
    $this->post($route, [...$data, 'image' => catalogV23Photo()])->assertSessionHasNoErrors();
    $product = $f['special']->refresh();
    Storage::disk('local')->assertExists($product->image_path);
    expect($product->imageVersion())->not->toBeNull();
    $url = $product->imageUrl();
    $this->actingAs($f['cashier'])->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
    $quote = route('pos.products.index', ['product_ulids' => [$product->ulid]]);
    $this->getJson($quote)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.daily_rate_override', 20000)
        ->assertJsonPath('data.0.image_url', $url)->assertJsonMissingPath('data.0.image_path');
    $this->actingAs($f['owner'])->post($route, [...$data, 'is_active' => '0'])->assertSessionHasNoErrors();
    $this->actingAs($f['cashier'])->get($url)->assertNotFound();
    $this->actingAs($f['owner'])->get($url)->assertOk();
    $this->post($route, [...$data, 'remove_image' => '1'])->assertSessionHasNoErrors();
    expect($product->refresh()->image_path)->toBeNull()->and($product->imageUrl())->toBeNull();
    $this->get($url)->assertNotFound();
    $this->actingAs($f['cashier'])->getJson($quote)->assertOk()->assertJsonPath('data.0.image_url', null);
});

test('mixed rates are calculated by server and stale offsetting quotes cannot silently change line prices', function () {
    $f = catalogV23Fixture();
    $this->actingAs($f['cashier'])->postJson(route('pos.rentals.store'), $f['input'])->assertCreated()->assertJsonPath('data.total_amount', 60000);
    $rental = Rental::sole();
    expect($rental->items()->pluck('unit_price')->sort()->values()->all())->toBe([20000, 40000]);
    $catalog = app(CatalogService::class);
    foreach ([$f['default'], $f['special']] as $p) {
        $catalog->saveProduct($f['owner'], ['name' => $p->name, 'is_active' => true, 'daily_rate_override' => 30000], $p);
    }
    $this->postJson(route('pos.rentals.store'), $f['input'])->assertOk()->assertJsonPath('data.total_amount', 60000);
    $new = [...$f['input'], 'request_id' => (string) Str::uuid()];
    $this->postJson(route('pos.rentals.store'), $new)->assertUnprocessable()->assertJsonValidationErrors('expected_subtotal');
    $new['items'][0]['expected_unit_price'] = $new['items'][1]['expected_unit_price'] = 30000;
    $this->postJson(route('pos.rentals.store'), $new)->assertCreated()->assertJsonPath('data.total_amount', 60000);
    expect($rental->items()->pluck('unit_price')->sort()->values()->all())->toBe([20000, 40000]);
    $new['request_id'] = (string) Str::uuid();
    $new['items'][0]['unit_price'] = 1;
    $this->postJson(route('pos.rentals.store'), $new)->assertUnprocessable();
    expect(Rental::count())->toBe(2);
});

test('correction keeps the historical line price and applies current special price to a newly added line', function () {
    $f = catalogV23Fixture();
    $this->actingAs($f['cashier'])->postJson(route('pos.rentals.store'), $f['input'])->assertCreated();
    $rental = Rental::sole();
    app(CatalogService::class)->saveProduct($f['owner'], ['name' => $f['special']->name, 'is_active' => true, 'daily_rate_override' => 25000], $f['special']);
    $items = $rental->items->map(fn ($i) => ['item_ulid' => $i->ulid, 'product_ulid' => $i->product_snapshot['ulid'], 'quantity' => $i->quantity, 'expected_unit_price' => $i->unit_price])->all();
    $items[] = ['item_ulid' => null, 'product_ulid' => $f['special']->ulid, 'quantity' => 1, 'expected_unit_price' => 25000];
    $edit = ['revision' => $rental->histories()->max('id'), 'pickup_date' => '2026-12-30', 'due_date' => '2026-12-31',
        'items' => $items, 'discount' => 0, 'reason' => 'Tambah barang', 'stock_confirmed' => true,
        'expected_total' => 85000, 'payment_confirmed' => true, 'payment_method' => 'cash'];
    $this->actingAs($f['owner'])->patch(route('pos.rentals.update', $rental), $edit)->assertSessionHasNoErrors();
    expect($rental->refresh()->total_amount)->toBe(85000)
        ->and($rental->items()->pluck('unit_price')->sort()->values()->all())->toBe([20000, 25000, 40000]);
});
