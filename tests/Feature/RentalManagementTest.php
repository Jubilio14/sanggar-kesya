<?php

use App\Models\User;
use App\Models\RentalHistory;
use App\Services\CatalogService;
use App\Services\CustomerService;
use Illuminate\Support\Str;
use App\Services\RentalManagementService;
use App\Services\RentalService;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

function managementFixture(): array
{
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create();
    $customer = app(CustomerService::class)->save($owner, ['name' => 'Pelanggan', 'phone' => '081234567890']);
    $product = app(CatalogService::class)->saveProduct($owner, ['name' => 'Kebaya', 'rental_price' => 50000, 'total_quantity' => 5, 'is_active' => true]);
    $payload = ['request_id' => (string) Str::uuid(), 'customer_ulid' => $customer->ulid, 'pickup_date' => '2026-12-16', 'due_date' => '2026-12-18', 'items' => [['product_ulid' => $product->ulid, 'quantity' => 2]], 'payment_method' => 'cash', 'expected_subtotal' => 200000, 'expected_policy_revision' => 1];
    $rental = app(RentalService::class)->create($cashier, $payload);
    return compact('owner', 'cashier', 'customer', 'product', 'payload', 'rental');
}
function managementEdit(array $f): array
{
    return ['revision' => $f['rental']->histories()->max('id'), 'pickup_date' => '2026-12-16', 'due_date' => '2026-12-18', 'items' => $f['payload']['items'], 'discount' => 0, 'notes' => 'Koreksi', 'reason' => 'Koreksi data', 'stock_confirmed' => true];
}
function managementCancel(array $f): array
{
    return ['revision' => $f['rental']->histories()->max('id'), 'reason' => 'Batal', 'refund_confirmed' => true, 'stock_confirmed' => true, 'payment_method' => 'cash'];
}

test('cashier can search and open transaction details but cannot edit or cancel', function () {
    $f = managementFixture();
    $this->actingAs($f['cashier'])->get(route('pos.rentals.index', ['search' => 'Pelanggan']))->assertOk()->assertInertia(fn (Assert $p) => $p->component('pos/rentals/Index')->where('rows.total', 1));
    $this->get(route('pos.rentals.show', $f['rental']))->assertOk()->assertInertia(fn (Assert $p) => $p->component('pos/rentals/Show')->where('rental.total_amount', 200000));
    $this->patchJson(route('pos.rentals.update', $f['rental']), managementEdit($f))->assertForbidden();
    $this->postJson(route('pos.rentals.cancel', $f['rental']), managementCancel($f))->assertForbidden();
});

test('repeated corrections append independent history and reject stale revisions', function () {
    $f = managementFixture(); $service = app(RentalManagementService::class);
    $old = managementEdit($f); $service->update($f['owner'], $f['rental'], $old);
    $service->update($f['owner'], $f['rental'], [...managementEdit($f), 'notes' => 'Koreksi kedua']);
    expect($f['rental']->histories()->count())->toBe(3)->and($f['rental']->histories()->oldest('id')->first()->after['notes'])->toBeNull()->and($f['rental']->histories()->latest('id')->first()->before['notes'])->toBe('Koreksi');
    expect(fn () => $service->update($f['owner'], $f['rental'], $old))->toThrow(ValidationException::class);
});

test('editing quantity and dates reconciles stock and preserves original unit price and policy', function () {
    $f = managementFixture();
    app(CatalogService::class)->saveProduct($f['owner'], ['name' => 'Kebaya baru', 'rental_price' => 90000, 'is_active' => true], $f['product']);
    $payload = [...managementEdit($f), 'due_date' => '2026-12-20', 'items' => [['product_ulid' => $f['product']->ulid, 'quantity' => 1]]];
    $updated = app(RentalManagementService::class)->update($f['owner'], $f['rental'], $payload);
    expect($updated->items->sole()->unit_price)->toBe(50000)->and($updated->items->sole()->product_snapshot['name'])->toBe('Kebaya')->and($updated->billable_days)->toBe(4)->and($updated->total_amount)->toBe(200000)->and($updated->late_fee_snapshot)->toEqual($f['rental']->late_fee_snapshot)->and($f['product']->refresh()->rented_quantity)->toBe(1);
});

test('edit without confirmed payment adjustment rolls back stock and all audit records', function () {
    $f = managementFixture(); $count = $f['product']->histories()->count();
    $payload = [...managementEdit($f), 'items' => [['product_ulid' => $f['product']->ulid, 'quantity' => 1]]];
    expect(fn () => app(RentalManagementService::class)->update($f['owner'], $f['rental'], $payload))->toThrow(ValidationException::class);
    expect($f['product']->refresh()->rented_quantity)->toBe(2)->and($f['product']->histories()->count())->toBe($count)->and($f['rental']->histories()->count())->toBe(1);
});

test('paid cancellation requires physical stock and refund confirmation and releases allocation once', function () {
    $f = managementFixture(); $service = app(RentalManagementService::class); $payload = managementCancel($f);
    expect(fn () => $service->cancel($f['owner'], $f['rental'], [...$payload, 'refund_confirmed' => false]))->toThrow(ValidationException::class);
    expect(fn () => $service->cancel($f['owner'], $f['rental'], [...$payload, 'stock_confirmed' => false]))->toThrow(ValidationException::class);
    $r = $service->cancel($f['owner'], $f['rental'], $payload);
    expect($r->status)->toBe('cancelled')->and($r->items->count())->toBe(1)->and($r->total_amount)->toBe(200000)->and($r->histories()->latest('id')->first()->after['refund_amount'])->toBe(200000)->and($f['product']->refresh()->rented_quantity)->toBe(0);
    expect(fn () => $service->cancel($f['owner'], $r, managementCancel($f)))->toThrow(ValidationException::class);
    expect($f['product']->refresh()->rented_quantity)->toBe(0)->and($r->histories()->count())->toBe(2);
});

test('cancellation rolls back stock and status if rental history insert fails', function () {
    $f = managementFixture(); $count = $f['product']->histories()->count();
    RentalHistory::creating(fn () => throw new RuntimeException('Audit failure'));
    try {
        expect(fn () => app(RentalManagementService::class)->cancel($f['owner'], $f['rental'], managementCancel($f)))->toThrow(RuntimeException::class);
    } finally {
        \Illuminate\Support\Facades\Event::forget('eloquent.creating: '.RentalHistory::class);
    }
    expect($f['rental']->refresh()->status)->toBe('active')->and($f['product']->refresh()->rented_quantity)->toBe(2)->and($f['product']->histories()->count())->toBe($count);
});

test('initial payment is recorded once and checkout retries do not duplicate receipts', function () {
    $f = managementFixture();
    $payment = $f['rental']->payments()->sole();
    expect($payment->kind)->toBe('initial')->and($payment->amount)->toBe(200000)
        ->and($payment->actor_id)->toBe($f['cashier']->id)->and($payment->payment_method_snapshot['code'])->toBe('cash')
        ->and($payment->rental_history_id)->toBe($f['rental']->histories()->sole()->id);
    app(RentalService::class)->create($f['cashier'], $f['payload']);
    expect($f['rental']->payments()->count())->toBe(1);
});

test('additional payment then refund preserve original receipt and balance with independent history', function () {
    $f = managementFixture(); $service = app(RentalManagementService::class);
    $initial = $f['rental']->payments()->sole();
    $service->update($f['owner'], $f['rental'], [...managementEdit($f), 'due_date' => '2026-12-19', 'expected_total' => 300000, 'payment_confirmed' => true, 'payment_method' => 'transfer']);
    $result = $service->update($f['owner'], $f['rental'], [...managementEdit($f), 'discount' => 50000, 'discount_reason' => 'Koreksi', 'expected_total' => 150000, 'payment_confirmed' => true, 'payment_method' => 'qris']);
    expect($result->total_amount)->toBe(150000)->and((int) $result->payments()->sum('amount'))->toBe(150000)
        ->and($result->payments()->orderBy('id')->pluck('amount')->all())->toBe([200000, 100000, -150000])
        ->and($initial->refresh()->amount)->toBe(200000)->and($result->histories()->count())->toBe(3)
        ->and($result->histories()->latest('id')->first()->after['payment_delta'])->toBe(-150000);
    $this->actingAs($f['owner'])->get(route('pos.rentals.show', $result))->assertOk()->assertInertia(fn (Assert $p) => $p->where('payment_summary.received', 300000)->where('payment_summary.refunded', 150000)->where('payment_summary.net', 150000)->where('payments.total', 3));
});

test('correction rejects stale totals and missing or inactive payment methods', function () {
    $f = managementFixture(); $service = app(RentalManagementService::class);
    $payload = [...managementEdit($f), 'due_date' => '2026-12-19', 'expected_total' => 300000, 'payment_confirmed' => true, 'payment_method' => 'cash'];
    expect(fn () => $service->update($f['owner'], $f['rental'], [...$payload, 'expected_total' => 1]))->toThrow(ValidationException::class);
    expect(fn () => $service->update($f['owner'], $f['rental'], [...$payload, 'payment_method' => null]))->toThrow(ValidationException::class);
    \App\Models\PaymentMethod::where('code', 'cash')->sole()->update(['is_active' => false]);
    expect(fn () => $service->update($f['owner'], $f['rental'], $payload))->toThrow(ValidationException::class);
    expect($f['rental']->refresh()->total_amount)->toBe(200000)->and($f['rental']->payments()->count())->toBe(1)->and($f['rental']->histories()->count())->toBe(1);
});

test('free rental can become paid and then free without erasing cash history', function () {
    $f = managementFixture(); $service = app(RentalManagementService::class);
    $free = app(RentalService::class)->create($f['cashier'], [...$f['payload'], 'request_id' => (string) Str::uuid(), 'discount' => 200000, 'discount_reason' => 'Sponsor', 'payment_method' => null]);
    expect($free->payments()->count())->toBe(0)->and($free->paid_at)->toBeNull();
    $f['rental'] = $free;
    $paid = $service->update($f['owner'], $free, [...managementEdit($f), 'expected_total' => 200000, 'payment_confirmed' => true, 'payment_method' => 'cash']);
    expect($paid->paid_at)->not->toBeNull()->and($paid->payments()->sole()->amount)->toBe(200000);
    $freeAgain = $service->update($f['owner'], $paid, [...managementEdit($f), 'discount' => 200000, 'discount_reason' => 'Sponsor', 'expected_total' => 0, 'payment_confirmed' => true, 'payment_method' => 'cash']);
    expect($freeAgain->total_amount)->toBe(0)->and($freeAgain->payments()->count())->toBe(2)->and((int) $freeAgain->payments()->sum('amount'))->toBe(0);
});

test('cancellation refunds only current balance once and preserves ledger records', function () {
    $f = managementFixture(); $service = app(RentalManagementService::class);
    $service->update($f['owner'], $f['rental'], [...managementEdit($f), 'discount' => 50000, 'discount_reason' => 'Diskon', 'expected_total' => 150000, 'payment_confirmed' => true, 'payment_method' => 'transfer']);
    $payload = managementCancel($f);
    $cancelled = $service->cancel($f['owner'], $f['rental'], $payload);
    expect($cancelled->total_amount)->toBe(150000)->and($cancelled->payments()->orderBy('id')->pluck('amount')->all())->toBe([200000, -50000, -150000])->and((int) $cancelled->payments()->sum('amount'))->toBe(0);
    expect(fn () => $service->cancel($f['owner'], $cancelled, $payload))->toThrow(ValidationException::class);
    $payment = $cancelled->payments()->first();
    expect(fn () => $payment->update(['amount' => 1]))->toThrow(LogicException::class);
    expect(fn () => $payment->delete())->toThrow(LogicException::class);
    expect($cancelled->payments()->count())->toBe(3);
});

test('ledger insert failure rolls back correction stock and rental history', function () {
    $f = managementFixture(); $count = $f['product']->histories()->count();
    \App\Models\RentalPayment::creating(fn () => throw new RuntimeException('Ledger failure'));
    try {
        expect(fn () => app(RentalManagementService::class)->update($f['owner'], $f['rental'], [...managementEdit($f), 'items' => [['product_ulid' => $f['product']->ulid, 'quantity' => 1]], 'expected_total' => 100000, 'payment_confirmed' => true, 'payment_method' => 'cash']))->toThrow(RuntimeException::class, 'Ledger failure');
    } finally {
        \Illuminate\Support\Facades\Event::forget('eloquent.creating: '.\App\Models\RentalPayment::class);
    }
    expect($f['rental']->refresh()->total_amount)->toBe(200000)->and($f['rental']->histories()->count())->toBe(1)->and($f['rental']->payments()->count())->toBe(1)->and($f['product']->refresh()->rented_quantity)->toBe(2)->and($f['product']->histories()->count())->toBe($count);
});

test('legacy ledger import retains original dates actors and leaves unrecorded refund method unknown', function () {
    $f = managementFixture();
    $cancelled = app(RentalManagementService::class)->cancel($f['owner'], $f['rental'], managementCancel($f));
    // Test database only: simulate the pre-upgrade schema's absence of ledger records.
    \Illuminate\Support\Facades\DB::table('rental_payments')->where('rental_id', $cancelled->id)->delete();
    $migration = require database_path('migrations/2026_12_16_000007_create_rental_payments.php');
    $import = new ReflectionMethod($migration, 'legacyEntries');
    $import->invoke($migration, false); $import->invoke($migration, true);
    $entries = $cancelled->payments()->orderBy('id')->get();
    expect($entries->pluck('amount')->all())->toBe([200000, -200000])->and($entries[0]->imported)->toBeTrue()
        ->and($entries[0]->actor_id)->toBe($f['cashier']->id)->and($entries[0]->created_at->toDateTimeString())->toBe($cancelled->paid_at->toDateTimeString())
        ->and($entries[1]->actor_id)->toBe($f['owner']->id)->and($entries[1]->payment_method_snapshot)->toBeNull()
        ->and($cancelled->histories()->count())->toBe(2);
});

test('checkout ledger failure rolls back rental inventory and both audit histories', function () {
    $f = managementFixture();
    $count = $f['product']->histories()->count();
    \App\Models\RentalPayment::creating(fn () => throw new RuntimeException('Ledger failure'));
    try {
        expect(fn () => app(RentalService::class)->create($f['cashier'], [...$f['payload'], 'request_id' => (string) Str::uuid()]))->toThrow(RuntimeException::class, 'Ledger failure');
    } finally {
        \Illuminate\Support\Facades\Event::forget('eloquent.creating: '.\App\Models\RentalPayment::class);
    }
    expect(\App\Models\Rental::count())->toBe(1)->and(\App\Models\RentalPayment::count())->toBe(1)->and(RentalHistory::count())->toBe(1)
        ->and($f['product']->refresh()->rented_quantity)->toBe(2)->and($f['product']->histories()->count())->toBe($count);
});
