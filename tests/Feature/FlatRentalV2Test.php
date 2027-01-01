<?php

use App\Models\Rental;
use App\Models\RentalSetting;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\CustomerService;
use App\Services\RentalManagementService;
use App\Services\RentalReturnService;
use App\Services\RentalSettingService;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

function flatV2Fixture(): array
{
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create();
    $customer = app(CustomerService::class)->save($owner, ['name' => 'Penyewa', 'phone' => '081234567890']);
    $kebaya = app(CatalogService::class)->saveProduct($owner, ['name' => 'Kebaya', 'is_active' => true]);
    $jarik = app(CatalogService::class)->saveProduct($owner, ['name' => 'Jarik', 'is_active' => true]);
    // Simulate a legacy master count and price; V2 never uses or changes them.
    $kebaya->forceFill(['total_quantity' => 1, 'rented_quantity' => 1, 'rental_price' => 90000])->save();
    $input = ['request_id' => (string) Str::uuid(), 'customer_ulid' => $customer->ulid,
        'pickup_date' => '2026-12-16', 'due_date' => '2026-12-18', 'payment_method' => 'cash',
        'items' => [
            ['product_ulid' => $kebaya->ulid, 'quantity' => 1, 'notes' => 'Maroon, L'],
            ['product_ulid' => $kebaya->ulid, 'quantity' => 2, 'notes' => '<b>Sage, M</b>'],
            ['product_ulid' => $jarik->ulid, 'quantity' => 1, 'notes' => 'Motif batik'],
        ]];
    return compact('owner', 'cashier', 'customer', 'kebaya', 'jarik', 'input');
}

function flatV2Rate(User $owner, int $rate): RentalSetting
{
    $setting = RentalSetting::sole();
    return app(RentalSettingService::class)->update($owner, [
        'daily_rate' => $rate, 'revision' => $setting->revision, 'late_fee_enabled' => false,
        'late_fee_mode' => 'transaction', 'late_fee_rate' => 0, 'reason' => 'Penetapan tarif harian',
    ]);
}

test('only superadmin can configure the required flat rate; unconfigured checkout creates nothing', function () {
    $f = flatV2Fixture();
    $this->actingAs($f['cashier'])->postJson(route('pos.rentals.store'), $f['input'])->assertUnprocessable()->assertJsonValidationErrors('daily_rate');
    expect(Rental::count())->toBe(0);
    $this->patchJson(route('admin.rental-settings.update'), ['daily_rate' => 50000])->assertForbidden();
    $setting = flatV2Rate($f['owner'], 50000);
    expect($setting->daily_rate)->toBe(50000)->and($setting->histories()->latest('id')->first()->after['daily_rate'])->toBe(50000);
    $this->getJson(route('pos.late-fee-policy.show'))->assertOk()->assertJsonPath('data.daily_rate', 50000);
});

test('flat pricing permits repeated types and independent notes without touching old stock, including on retry', function () {
    $f = flatV2Fixture(); flatV2Rate($f['owner'], 50000);
    $this->actingAs($f['cashier'])->getJson(route('pos.products.index'))->assertOk()->assertJsonCount(2, 'data')->assertJsonMissingPath('data.0.available_quantity')->assertJsonMissingPath('data.0.rental_price');
    $this->postJson(route('pos.rentals.store'), $f['input'])->assertCreated()->assertJsonPath('data.total_amount', 200000)->assertJsonCount(3, 'data.items');
    $rental = Rental::sole();
    expect($rental->items()->pluck('unit_price')->unique()->values()->all())->toBe([50000])
        ->and($rental->items()->pluck('ulid')->unique()->count())->toBe(3)
        ->and($rental->items()->pluck('notes')->all())->toContain('Maroon, L', '<b>Sage, M</b>', 'Motif batik')
        ->and($f['kebaya']->refresh()->rented_quantity)->toBe(1)
        ->and($f['kebaya']->histories()->count())->toBe(1);
    $this->get(route('pos.rentals.receipt', $rental))->assertOk()->assertSee('Maroon, L')->assertSee('<b>Sage, M</b>')->assertDontSee('<b>Sage, M</b>', false);
    flatV2Rate($f['owner'], 75000);
    $this->postJson(route('pos.rentals.store'), [...$f['input'], 'items' => array_reverse($f['input']['items'])])->assertOk()->assertJsonPath('data.total_amount', 200000);
    $changed = $f['input']; $changed['items'][0]['notes'] = 'Changed';
    $this->postJson(route('pos.rentals.store'), $changed)->assertUnprocessable()->assertJsonValidationErrors('request_id');
    $this->postJson(route('pos.rentals.store'), [...$f['input'], 'request_id' => (string) Str::uuid(), 'expected_policy_revision' => 2])->assertUnprocessable()->assertJsonValidationErrors('expected_policy_revision');
    $this->postJson(route('pos.rentals.store'), [...$f['input'], 'request_id' => (string) Str::uuid()])->assertCreated()->assertJsonPath('data.total_amount', 300000);
});

test('correction preserves original rate and independent line IDs; return rejects ambiguous or repeated IDs', function () {
    $this->travelTo(now('Asia/Jakarta')->setDate(2026, 12, 18)->setTime(10, 0));
    $f = flatV2Fixture(); flatV2Rate($f['owner'], 50000);
    $this->actingAs($f['cashier'])->postJson(route('pos.rentals.store'), $f['input'])->assertCreated();
    $rental = Rental::sole();
    $items = $rental->items->map(fn ($i) => ['item_ulid' => $i->ulid, 'product_ulid' => $i->product_snapshot['ulid'], 'quantity' => $i->quantity, 'notes' => $i->notes])->all();
    flatV2Rate($f['owner'], 75000);
    $items[0]['notes'] = 'Catatan koreksi';
    $edit = ['revision' => $rental->histories()->max('id'), 'pickup_date' => '2026-12-16', 'due_date' => '2026-12-18', 'items' => $items, 'discount' => 0, 'reason' => 'Perbaiki catatan', 'stock_confirmed' => true, 'expected_total' => 200000];
    $rental = app(RentalManagementService::class)->update($f['owner'], $rental, $edit);
    expect($rental->items()->where('ulid', $items[0]['item_ulid'])->sole()->notes)->toBe('Catatan koreksi')
        ->and($rental->total_amount)->toBe(200000)->and($rental->payments()->count())->toBe(1);
    $return = ['revision' => $rental->histories()->max('id'), 'stock_confirmed' => true, 'returned_by_name' => 'Pengembali',
        'items' => $rental->items->map(fn ($i) => ['item_ulid' => $i->ulid, 'quantity' => $i->quantity])->all()];
    $service = app(RentalReturnService::class);
    expect(fn () => $service->complete($f['cashier'], $rental, [...$return, 'items' => [$return['items'][0], $return['items'][0], $return['items'][2]]]))->toThrow(ValidationException::class);
    expect(fn () => $service->complete($f['cashier'], $rental, [...$return, 'items' => [['product_ulid' => $f['kebaya']->ulid, 'quantity' => 3], ['product_ulid' => $f['jarik']->ulid, 'quantity' => 1]]]))->toThrow(ValidationException::class);
    expect($service->complete($f['cashier'], $rental, $return)->status)->toBe('completed')
        ->and($f['kebaya']->refresh()->rented_quantity)->toBe(1)->and($f['kebaya']->histories()->count())->toBe(1);
});
