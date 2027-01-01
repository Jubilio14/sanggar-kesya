<?php

use App\Models\Rental;
use App\Models\RentalPayment;
use App\Models\RentalSetting;
use App\Models\User;
use App\Services\BusinessIntegrityQueryService;
use App\Services\CatalogService;
use App\Services\CustomerService;
use App\Services\ReceiptQueryService;
use App\Services\RentalManagementService;
use App\Services\RentalPaymentService;
use App\Services\RentalReturnService;
use App\Services\RentalService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

function paymentV215Fixture(): array
{
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create();
    RentalSetting::query()->update(['daily_rate' => 50000]);
    $customer = app(CustomerService::class)->save($owner, ['name' => 'Pelanggan DP', 'phone' => '081234567890']);
    $product = app(CatalogService::class)->saveProduct($owner, ['name' => 'Kebaya DP', 'is_active' => true]);
    $payload = [
        'request_id' => (string) Str::uuid(), 'customer_ulid' => $customer->ulid,
        'pickup_date' => '2026-12-16', 'due_date' => '2026-12-18',
        'items' => [['product_ulid' => $product->ulid, 'quantity' => 2]],
        'payment_mode' => 'dp', 'dp_amount' => 30000, 'payment_method' => 'cash', 'cash_tendered' => 50000,
    ];
    return compact('owner', 'cashier', 'customer', 'product', 'payload');
}

function paymentV215Settlement(Rental $rental, int $amount = 70000): array
{
    return ['revision' => $rental->histories()->max('id'), 'expected_balance' => $amount,
        'settlement_method' => 'transfer', 'settlement_confirmed' => true];
}

function paymentV215Return(Rental $rental): array
{
    return ['revision' => $rental->histories()->max('id'), 'stock_confirmed' => true, 'returned_by_name' => 'Pengembali',
        'items' => $rental->items()->get()->map(fn ($i) => ['item_ulid' => $i->ulid, 'quantity' => $i->quantity])->all()];
}

test('DP checkout stores only the received amount and preserves exact retry idempotency', function () {
    $f = paymentV215Fixture();
    $url = route('pos.rentals.store');
    $this->actingAs($f['cashier'])->postJson($url, $f['payload'])->assertCreated()
        ->assertJsonPath('data.payment_status', 'partial')->assertJsonPath('data.paid_amount', 30000)
        ->assertJsonPath('data.balance_due', 70000);
    $rental = Rental::sole();
    expect($rental->paid_at)->toBeNull()->and($rental->payments()->sole()->kind)->toBe('deposit')
        ->and($rental->payments()->sole()->amount)->toBe(30000)
        ->and($rental->payments()->sole()->cash_tendered)->toBe(50000)->and($rental->payments()->sole()->cashChange())->toBe(20000);
    $this->postJson($url, $f['payload'])->assertOk()->assertJsonPath('data.ulid', $rental->ulid);
    $this->postJson($url, [...$f['payload'], 'dp_amount' => 40000])->assertUnprocessable()->assertJsonValidationErrors('request_id');
    expect(Rental::count())->toBe(1)->and(RentalPayment::count())->toBe(1);
    $receipt = app(ReceiptQueryService::class)->receipt($rental);
    expect($receipt['text'])->toContain('Status pembayaran: DP', 'DP: Rp30.000', 'Sisa pembayaran: Rp70.000', 'Uang diberikan (DP): Rp50.000', 'Kembalian (DP): Rp20.000')->not->toContain('Status sewa', 'AKTIF');
    expect(app(BusinessIntegrityQueryService::class)->discrepancies()['payment_balances'])->toBe(0);
});

test('DP must be positive below total and requires an active payment method', function () {
    $f = paymentV215Fixture();
    $this->actingAs($f['cashier']);
    foreach ([0, 100000, 100001, -1, 30000.5] as $amount) {
        $this->postJson(route('pos.rentals.store'), [...$f['payload'], 'dp_amount' => $amount])->assertUnprocessable()->assertJsonValidationErrors('dp_amount');
    }
    $this->postJson(route('pos.rentals.store'), [...$f['payload'], 'payment_method' => null])->assertUnprocessable()->assertJsonValidationErrors('payment_method');
    $this->postJson(route('pos.rentals.store'), [...$f['payload'], 'payment_mode' => 'unpaid', 'dp_amount' => 0])->assertUnprocessable()->assertJsonValidationErrors('payment_method');
    expect(Rental::count())->toBe(0);
});

test('unpaid checkout has no cash receipt and cannot complete return without full settlement', function () {
    $this->travelTo(Carbon::parse('2026-12-18 09:00:00', 'Asia/Jakarta'));
    $f = paymentV215Fixture();
    $rental = app(RentalService::class)->create($f['cashier'], [...$f['payload'], 'payment_mode' => 'unpaid', 'dp_amount' => 0, 'payment_method' => null, 'cash_tendered' => null]);
    expect($rental->paymentState())->toBe(['paid_amount' => 0, 'balance_due' => 100000, 'payment_status' => 'unpaid'])
        ->and($rental->payments()->count())->toBe(0);
    $payload = paymentV215Return($rental);
    $returnUrl = route('pos.rentals.return', $rental);
    $this->actingAs($f['cashier'])->postJson($returnUrl, $payload)->assertUnprocessable()->assertJsonValidationErrors('expected_balance');
    $this->postJson($returnUrl, [...$payload, ...paymentV215Settlement($rental, 30000)])->assertUnprocessable()->assertJsonValidationErrors('expected_balance');
    expect($rental->refresh()->status)->toBe('active')->and($rental->payments()->count())->toBe(0);
    $this->post($returnUrl, [...$payload, ...paymentV215Settlement($rental, 100000)])->assertRedirect(route('pos.rentals.show', $rental));
    expect($rental->refresh()->status)->toBe('completed')->and($rental->paymentState()['balance_due'])->toBe(0)
        ->and($rental->payments()->sole()->kind)->toBe('settlement')
        ->and($rental->histories()->orderBy('id')->pluck('action')->all())->toBe(['created', 'settled', 'returned']);
});

test('DP can be settled before return only once and reports each receipt on its WIB date', function () {
    $this->travelTo(Carbon::parse('2026-12-16 10:00:00', 'Asia/Jakarta'));
    $f = paymentV215Fixture();
    $rental = app(RentalService::class)->create($f['cashier'], $f['payload']);
    $receiptNumber = $rental->receiptNumber();
    $oldRevision = $rental->histories()->max('id');
    $settlement = paymentV215Settlement($rental);
    $this->travelTo(Carbon::parse('2026-12-18 10:00:00', 'Asia/Jakarta'));
    $url = route('pos.rentals.settle', $rental);
    $this->actingAs($f['cashier'])->postJson($url, [...$settlement, 'settlement_confirmed' => false])->assertUnprocessable()->assertJsonValidationErrors('expected_balance');
    $this->postJson($url, [...$settlement, 'settlement_method' => 'missing'])->assertUnprocessable()->assertJsonValidationErrors('settlement_method');
    $this->post($url, $settlement)->assertRedirect(route('pos.rentals.show', $rental));
    expect($rental->refresh()->status)->toBe('active')->and($rental->paymentState()['payment_status'])->toBe('paid')
        ->and($rental->paid_amount)->toBe(100000)->and($rental->receiptNumber())->toBe($receiptNumber);
    $this->postJson($url, [...$settlement, 'revision' => $oldRevision])->assertUnprocessable()->assertJsonValidationErrors('revision');
    $this->postJson($url, paymentV215Settlement($rental))->assertUnprocessable()->assertJsonValidationErrors('expected_balance');
    $receipt = app(ReceiptQueryService::class)->receipt($rental);
    expect($receipt['text'])->toContain('Status pembayaran: LUNAS', 'DP: Rp30.000', 'Pelunasan: Rp70.000', 'Sisa pembayaran: Rp0');
    $this->post(route('pos.rentals.return', $rental), paymentV215Return($rental))->assertRedirect();
    expect($rental->refresh()->status)->toBe('completed')->and($rental->payments()->orderBy('id')->pluck('kind')->all())->toBe(['deposit', 'settlement']);
    $this->actingAs($f['owner'])->get(route('admin.revenue-report.index', ['from' => '2026-12-16', 'to' => '2026-12-16']))
        ->assertOk()->assertInertia(fn (Assert $p) => $p->where('summary.deposit', 30000)->where('summary.received', 30000)->where('summary.settlement', 0)->where('rows.data.0.kind_label', 'DP'));
    $this->get(route('admin.revenue-report.index', ['from' => '2026-12-18', 'to' => '2026-12-18']))
        ->assertOk()->assertInertia(fn (Assert $p) => $p->where('summary.deposit', 0)->where('summary.settlement', 70000)->where('summary.received', 70000)->where('rows.data.0.kind_label', 'Pelunasan'));
    expect(app(BusinessIntegrityQueryService::class)->discrepancies()['payment_balances'])->toBe(0);
});

test('settlement and return are atomic on ledger failure', function () {
    $this->travelTo(Carbon::parse('2026-12-18 10:00:00', 'Asia/Jakarta'));
    $f = paymentV215Fixture();
    $rental = app(RentalService::class)->create($f['cashier'], $f['payload']);
    RentalPayment::creating(fn (RentalPayment $p) => $p->kind === 'settlement' ? throw new RuntimeException('Test ledger failure') : null);
    try {
        expect(fn () => app(RentalReturnService::class)->complete($f['cashier'], $rental,
            [...paymentV215Return($rental), ...paymentV215Settlement($rental)]))->toThrow(RuntimeException::class, 'Test ledger failure');
    } finally {
        Event::forget('eloquent.creating: '.RentalPayment::class);
    }
    expect($rental->refresh()->status)->toBe('active')->and($rental->paid_amount)->toBe(30000)
        ->and($rental->histories()->count())->toBe(1)->and($rental->payments()->count())->toBe(1);
});

test('partial correction changes only outstanding and cancellation retains actual DP without refund', function () {
    $f = paymentV215Fixture();
    $rental = app(RentalService::class)->create($f['cashier'], $f['payload']);
    $service = app(RentalManagementService::class);
    $edit = ['revision' => $rental->histories()->max('id'), 'pickup_date' => '2026-12-16', 'due_date' => '2026-12-19',
        'items' => [[...$f['payload']['items'][0], 'quantity' => 3]], 'discount' => 0, 'stock_confirmed' => true, 'expected_total' => 150000];
    $rental = $service->update($f['owner'], $rental, $edit);
    expect($rental->paid_amount)->toBe(30000)->and($rental->paymentState()['balance_due'])->toBe(120000)->and($rental->payments()->count())->toBe(1);
    $rental = $service->cancel($f['owner'], $rental, ['revision' => $rental->histories()->max('id'), 'stock_confirmed' => true, 'no_refund_confirmed' => true]);
    expect($rental->paymentState())->toBe(['paid_amount' => 30000, 'balance_due' => 0, 'payment_status' => 'cancelled'])
        ->and($rental->histories()->latest('id')->first()->after['retained_amount'])->toBe(30000)->and($rental->payments()->count())->toBe(1);
    expect(fn () => app(RentalPaymentService::class)->settle($f['cashier'], $rental, paymentV215Settlement($rental)))->toThrow(ValidationException::class);
    expect(app(BusinessIntegrityQueryService::class)->discrepancies()['payment_balances'])->toBe(0);
});

test('correction below DP refunds only excess and marks rental paid', function () {
    $f = paymentV215Fixture();
    $rental = app(RentalService::class)->create($f['cashier'], $f['payload']);
    $rental = app(RentalManagementService::class)->update($f['owner'], $rental, [
        'revision' => $rental->histories()->max('id'), 'pickup_date' => '2026-12-16', 'due_date' => '2026-12-18',
        'items' => $f['payload']['items'], 'discount' => 80000, 'discount_reason' => 'Koreksi harga', 'stock_confirmed' => true,
        'expected_total' => 20000, 'payment_confirmed' => true, 'payment_method' => 'cash',
    ]);
    expect($rental->paid_amount)->toBe(20000)->and($rental->paymentState()['payment_status'])->toBe('paid')
        ->and($rental->payments()->orderBy('id')->pluck('amount')->all())->toBe([30000, -10000]);
});

test('free checkout stays paid without method or ledger row', function () {
    $f = paymentV215Fixture();
    $rental = app(RentalService::class)->create($f['cashier'], [...$f['payload'], 'payment_mode' => 'full', 'dp_amount' => 0,
        'payment_method' => null, 'cash_tendered' => null, 'discount' => 100000, 'discount_reason' => 'Sponsor']);
    expect($rental->paymentState())->toBe(['paid_amount' => 0, 'balance_due' => 0, 'payment_status' => 'paid'])
        ->and($rental->payments()->count())->toBe(0);
});

test('database rejects a completed rental with outstanding balance', function () {
    $f = paymentV215Fixture();
    $rental = app(RentalService::class)->create($f['cashier'], $f['payload']);
    expect(fn () => DB::table('rentals')->where('id', $rental->id)->update(['status' => 'completed', 'returned_at' => now()]))
        ->toThrow(\Illuminate\Database\QueryException::class);
    expect($rental->refresh()->status)->toBe('active');
});

test('cash checkout validates tender and returns actual change without inflating ledger', function () {
    $f = paymentV215Fixture();
    $url = route('pos.rentals.store');
    $data = [...$f['payload'], 'payment_mode' => 'full', 'dp_amount' => 0];
    $this->actingAs($f['cashier']);
    foreach ([null, 99000, 100000.5, -1, 1000000000001] as $cash) {
        $this->postJson($url, [...$data, 'cash_tendered' => $cash])->assertUnprocessable()->assertJsonValidationErrors('cash_tendered');
    }
    $this->postJson($url, [...$data, 'payment_method' => 'transfer', 'cash_tendered' => 120000])->assertUnprocessable()->assertJsonValidationErrors('cash_tendered');
    $this->postJson($url, [...$data, 'cash_tendered' => 120000])->assertCreated()
        ->assertJsonPath('data.initial_cash_tendered', 120000)->assertJsonPath('data.initial_cash_change', 20000);
    $rental = Rental::sole();
    expect($rental->payments()->sole()->amount)->toBe(100000)->and($rental->payments()->sole()->cashChange())->toBe(20000);
    $this->postJson($url, [...$data, 'cash_tendered' => 150000])->assertUnprocessable()->assertJsonValidationErrors('request_id');
    expect(app(ReceiptQueryService::class)->receipt($rental)['text'])->toContain('Uang diberikan: Rp120.000', 'Kembalian: Rp20.000', 'Total diterima: Rp100.000');
});

test('cash settlement requires enough tender before completing a return', function () {
    $this->travelTo(Carbon::parse('2026-12-18 09:00:00', 'Asia/Jakarta'));
    $f = paymentV215Fixture();
    $rental = app(RentalService::class)->create($f['cashier'], $f['payload']);
    $data = [...paymentV215Return($rental), ...paymentV215Settlement($rental), 'settlement_method' => 'cash'];
    $url = route('pos.rentals.return', $rental);
    $this->actingAs($f['cashier'])->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('settlement_cash_tendered');
    $this->postJson($url, [...$data, 'settlement_cash_tendered' => 69000])->assertUnprocessable()->assertJsonValidationErrors('settlement_cash_tendered');
    expect($rental->refresh()->status)->toBe('active')->and($rental->payments()->count())->toBe(1);
    $this->post($url, [...$data, 'settlement_cash_tendered' => 100000])->assertRedirect();
    expect($rental->refresh()->status)->toBe('completed')->and($rental->payments()->sum('amount'))->toEqual(100000);
    $payment = $rental->payments()->where('kind', 'settlement')->sole();
    expect($payment->cash_tendered)->toBe(100000)->and($payment->cashChange())->toBe(30000);
    expect(app(ReceiptQueryService::class)->receipt($rental)['text'])->toContain('Uang diberikan (DP): Rp50.000', 'Kembalian (DP): Rp20.000', 'Uang diberikan (pelunasan): Rp100.000', 'Kembalian (pelunasan): Rp30.000');
});
