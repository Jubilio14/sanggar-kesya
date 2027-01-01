<?php

use App\Models\Rental;
use App\Models\RentalSetting;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\CustomerService;
use App\Services\ReceiptQueryService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

test('cashier creates institution and class, records actual pickup and return, and settles a three-day flat rental', function () {
    $this->travelTo(Carbon::parse('2027-01-01 09:00:00', 'Asia/Jakarta'));
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create();
    RentalSetting::query()->update(['daily_rate' => 40000]);
    $product = app(CatalogService::class)->saveProduct($owner, ['name' => 'Kebaya', 'is_active' => true]);
    $this->actingAs($cashier);
    $institution = $this->postJson(route('pos.institutions.store'), ['name' => 'SMA 2'])->assertCreated()->json('data.ulid');
    $group = $this->postJson(route('pos.institutions.groups.store', $institution), ['name' => 'Kelas 10B'])->assertCreated()->json('data.ulid');
    $this->postJson(route('pos.institutions.store'), ['name' => 'SMA 2'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->postJson(route('admin.institutions.update', $institution), ['name' => 'SMA 3', 'is_active' => true])->assertForbidden();
    $other = $this->postJson(route('pos.institutions.store'), ['name' => 'SMP 1'])->assertCreated()->json('data.ulid');
    $customerData = ['name' => 'Wali kelas', 'phone' => '081234567890', 'institution_ulid' => $institution, 'institution_group_ulid' => $group];
    $this->postJson(route('pos.customers.store'), [...$customerData, 'institution_ulid' => $other])->assertUnprocessable()->assertJsonValidationErrors('institution_group_ulid');
    $customer = $this->postJson(route('pos.customers.store'), $customerData)->assertCreated()->assertJsonPath('data.institution_group_name', 'Kelas 10B')->json('data.ulid');
    $this->getJson(route('pos.customers.index', ['search' => 'Kelas 10B']))->assertOk()->assertJsonPath('data.0.ulid', $customer);

    $payload = [
        'request_id' => (string) Str::uuid(), 'customer_ulid' => $customer,
        'institution_ulid' => $institution, 'institution_group_ulid' => $group,
        'picked_up_by_name' => 'Ayu', 'pricing_mode' => 'unit', 'transaction_rate' => 10000,
        'pickup_date' => '2027-01-01', 'due_date' => '2027-01-04',
        'items' => [['product_ulid' => $product->ulid, 'quantity' => 10, 'expected_unit_price' => 10000]],
        'expected_subtotal' => 100000, 'discount' => 20000, 'discount_reason' => 'Harga teman',
        'payment_mode' => 'dp', 'dp_amount' => 30000, 'payment_method' => 'transfer',
    ];
    $this->postJson(route('pos.rentals.store'), [...$payload, 'picked_up_by_name' => ''])->assertUnprocessable()->assertJsonValidationErrors('picked_up_by_name');
    $this->postJson(route('pos.rentals.store'), $payload)->assertCreated()
        ->assertJsonPath('data.billable_days', 3)->assertJsonPath('data.total_amount', 80000)
        ->assertJsonPath('data.balance_due', 50000)->assertJsonPath('data.customer_snapshot.institution_name', 'SMA 2');
    $rental = Rental::sole();
    expect($rental->picked_up_by_name)->toBe('Ayu')
        ->and($rental->items()->sole()->unit_price)->toBe(10000)
        ->and(RentalSetting::sole()->daily_rate)->toBe(40000)
        ->and($product->refresh()->daily_rate_override)->toBeNull();
    $this->postJson(route('pos.rentals.store'), $payload)->assertOk();
    $this->postJson(route('pos.rentals.store'), [...$payload, 'transaction_rate' => 11000])->assertUnprocessable()->assertJsonValidationErrors('request_id');
    $this->actingAs($owner)->postJson(route('admin.institutions.update', $institution), ['name' => 'SMA 2 Baru', 'is_active' => true])->assertOk();
    $this->travelTo(Carbon::parse('2027-01-04 09:00:00', 'Asia/Jakarta'));
$this->actingAs($cashier);
    $return = ['revision' => $rental->histories()->max('id'), 'stock_confirmed' => true,
        'items' => [['item_ulid' => $rental->items()->sole()->ulid, 'quantity' => 10]],
        'expected_balance' => 50000, 'settlement_method' => 'transfer', 'settlement_confirmed' => true];
    $this->postJson(route('pos.rentals.return', $rental), $return)->assertUnprocessable()->assertJsonValidationErrors('returned_by_name');
    $this->post(route('pos.rentals.return', $rental), [...$return, 'returned_by_name' => 'Bima'])->assertRedirect();
    expect($rental->refresh()->returned_by_name)->toBe('Bima')->and($rental->status)->toBe('completed')
        ->and($rental->paymentState()['balance_due'])->toBe(0)
        ->and($rental->payments()->orderBy('id')->pluck('amount')->all())->toBe([30000, 50000]);
    expect(app(ReceiptQueryService::class)->receipt($rental)['text'])->toContain('Instansi: SMA 2', 'Unit / bagian: Kelas 10B', 'Pengambil: Ayu', 'Pengembali: Bima', 'Total sewa: Rp80.000', 'Status pembayaran: LUNAS')->not->toContain('SMA 2 Baru');
});

test('individual overrides beat special prices without changing the master, and durations do not multiply prices', function () {
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create();
    $customer = app(CustomerService::class)->save($owner, ['name' => 'Perorangan', 'phone' => '081234567890']);
    RentalSetting::query()->update(['daily_rate' => 40000]);
    $catalog = app(CatalogService::class);
    $regular = $catalog->saveProduct($owner, ['name' => 'Reguler', 'is_active' => true]);
    $special = $catalog->saveProduct($owner, ['name' => 'Khusus', 'is_active' => true, 'daily_rate_override' => 25000]);
    $payload = ['request_id' => (string) Str::uuid(), 'customer_ulid' => $customer->ulid,
        'pricing_mode' => 'unit', 'picked_up_by_name' => 'Perorangan', 'transaction_rate' => 10000,
        'pickup_date' => '2027-01-01', 'due_date' => '2027-01-09', 'payment_method' => 'transfer',
        'items' => [
            ['product_ulid' => $special->ulid, 'quantity' => 2, 'unit_price_override' => 8000, 'expected_unit_price' => 8000],
            ['product_ulid' => $special->ulid, 'quantity' => 1, 'expected_unit_price' => 25000],
            ['product_ulid' => $regular->ulid, 'quantity' => 1, 'expected_unit_price' => 10000],
        ], 'expected_subtotal' => 51000];
    $this->actingAs($cashier)->postJson(route('pos.rentals.store'), [...$payload, 'transaction_rate' => 999])->assertUnprocessable()->assertJsonValidationErrors('transaction_rate');
    $this->postJson(route('pos.rentals.store'), [...$payload, 'pricing_mode' => 'daily'])->assertUnprocessable()->assertJsonValidationErrors('pricing_mode');
    $this->postJson(route('pos.rentals.store'), $payload)->assertCreated()->assertJsonPath('data.total_amount', 51000);
    $this->postJson(route('pos.rentals.store'), [...$payload, 'request_id' => (string) Str::uuid(), 'due_date' => '2027-01-01'])->assertCreated()->assertJsonPath('data.total_amount', 51000);
    expect($special->refresh()->daily_rate_override)->toBe(25000)->and(RentalSetting::sole()->daily_rate)->toBe(40000);
});
