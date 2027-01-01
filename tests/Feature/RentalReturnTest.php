<?php

use App\Models\RentalHistory;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\CustomerService;
use App\Services\RentalManagementService;
use App\Services\RentalReturnService;
use App\Services\RentalService;
use App\Services\RentalSettingService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

function returnFixture(bool $feeEnabled = false): array
{
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create();
    if ($feeEnabled) app(RentalSettingService::class)->update($owner, [
        'revision' => 1, 'late_fee_enabled' => true, 'late_fee_mode' => 'transaction', 'late_fee_rate' => 10000, 'reason' => 'Denda aktif',
    ]);
    \App\Models\RentalSetting::query()->update(['daily_rate' => 100000]); // Test fixture only.
    $customer = app(CustomerService::class)->save($owner, ['name' => 'Pelanggan kembali', 'phone' => '081234567890']);
    $first = app(CatalogService::class)->saveProduct($owner, ['name' => 'Kebaya', 'is_active' => true]);
    $second = app(CatalogService::class)->saveProduct($owner, ['name' => 'Selendang', 'is_active' => true]);
    $items = [['product_ulid' => $first->ulid, 'quantity' => 2], ['product_ulid' => $second->ulid, 'quantity' => 1]];
    $rental = app(RentalService::class)->create($cashier, [
        'request_id' => (string) Str::uuid(), 'customer_ulid' => $customer->ulid,
        'pickup_date' => '2026-12-16', 'due_date' => '2026-12-18', 'items' => $items,
        'payment_method' => 'cash', 'expected_subtotal' => 300000, 'expected_policy_revision' => $feeEnabled ? 2 : 1,
    ]);
    $payload = ['revision' => $rental->histories()->max('id'), 'items' => $items, 'stock_confirmed' => true, 'returned_by_name' => 'Pengembali', 'reason' => 'Diperiksa fisik'];
    return compact('owner', 'cashier', 'first', 'second', 'rental', 'payload');
}

test('cashier confirms full return with actual timestamp and independent rental history without stock mutations', function () {
    $this->travelTo(Carbon::parse('2026-12-18 10:00:00', 'Asia/Jakarta'));
    $f = returnFixture();
    $old = $f['rental']->histories()->sole()->getRawOriginal('after');
    $this->actingAs($f['cashier'])->post(route('pos.rentals.return', $f['rental']), $f['payload'])->assertRedirect(route('pos.rentals.show', $f['rental']));
    $rental = $f['rental']->refresh();
    expect($rental->status)->toBe('completed')->and($rental->returned_at->timestamp)->toBe(now()->timestamp)
        ->and($rental->total_amount)->toBe(300000)->and($rental->items()->count())->toBe(2)->and($rental->payments()->count())->toBe(1)
        ->and($f['first']->refresh()->rented_quantity)->toBe(0)->and($f['second']->refresh()->rented_quantity)->toBe(0);
    $history = $rental->histories()->latest('id')->first();
    expect($history->action)->toBe('returned')->and($history->actor_id)->toBe($f['cashier']->id)
        ->and($history->before['returned_at'])->toBeNull()->and($history->after['returned_at'])->not->toBeNull()
        ->and($history->after['stock_confirmed'])->toBeTrue()->and($rental->histories()->count())->toBe(2)
        ->and($rental->histories()->oldest('id')->first()->getRawOriginal('after'))->toBe($old);
    foreach ([$f['first'], $f['second']] as $product) {
        expect($product->histories()->count())->toBe(1);
    }
    $this->get(route('pos.rentals.index', ['status' => 'completed']))->assertOk()->assertInertia(fn (Assert $p) => $p->where('rows.total', 1));
    $this->get(route('pos.rentals.show', $rental))->assertOk()->assertInertia(fn (Assert $p) => $p->where('rental.status', 'completed')->where('rental.returned_at', $rental->returned_at->toIso8601String()));
});

test('partial or incorrect checklist and missing confirmation do not complete the rental', function () {
    $this->travelTo(Carbon::parse('2026-12-18 10:00:00', 'Asia/Jakarta'));
    $f = returnFixture();
    $service = app(RentalReturnService::class);
    foreach ([['items' => [$f['payload']['items'][0]]], ['items' => [['product_ulid' => $f['first']->ulid, 'quantity' => 1], $f['payload']['items'][1]]], ['stock_confirmed' => false], ['revision' => 999999], ['returned_at' => '2026-12-16']] as $override) {
        expect(fn () => $service->complete($f['cashier'], $f['rental'], [...$f['payload'], ...$override]))->toThrow(ValidationException::class);
    }
    expect($f['rental']->refresh()->status)->toBe('active')->and($f['rental']->histories()->count())->toBe(1)
        ->and($f['first']->refresh()->rented_quantity)->toBe(0)->and($f['second']->refresh()->rented_quantity)->toBe(0);
});

test('duplicate return and subsequent cancellation are rejected', function () {
    $this->travelTo(Carbon::parse('2026-12-18 10:00:00', 'Asia/Jakarta'));
    $f = returnFixture();
    $service = app(RentalReturnService::class);
    $r = $service->complete($f['cashier'], $f['rental'], $f['payload']);
    expect(fn () => $service->complete($f['cashier'], $r, $f['payload']))->toThrow(ValidationException::class);
    expect(fn () => $service->complete($f['cashier'], $r, [...$f['payload'], 'revision' => $r->histories()->max('id')]))->toThrow(ValidationException::class);
    expect(fn () => app(RentalManagementService::class)->cancel($f['owner'], $r, ['revision' => $r->histories()->max('id'), 'reason' => 'Batal', 'no_refund_confirmed' => true, 'stock_confirmed' => true]))->toThrow(ValidationException::class);
    expect($r->histories()->count())->toBe(2)->and($f['first']->refresh()->rented_quantity)->toBe(0)->and($r->payments()->count())->toBe(1);
});

test('return date uses Jakarta calendar and enabled late fee cannot silently be skipped', function () {
    $this->travelTo(Carbon::parse('2026-12-18 17:30:00', 'UTC'));
    $f = returnFixture(true);
    expect(fn () => app(RentalReturnService::class)->complete($f['cashier'], $f['rental'], $f['payload']))->toThrow(ValidationException::class);
    expect($f['rental']->refresh()->status)->toBe('active')->and($f['first']->refresh()->rented_quantity)->toBe(0);
    $this->actingAs($f['cashier'])->get(route('pos.rentals.show', $f['rental']))->assertOk()->assertInertia(fn (Assert $p) => $p->where('return_block_reason', null)->where('late_fee_quote.days', 1)->where('late_fee_quote.assessed', 10000));
});

test('return before pickup is rejected and late return with disabled policy is allowed', function () {
    $this->travelTo(Carbon::parse('2026-12-15 10:00:00', 'Asia/Jakarta'));
    $f = returnFixture();
    $service = app(RentalReturnService::class);
    expect(fn () => $service->complete($f['cashier'], $f['rental'], $f['payload']))->toThrow(ValidationException::class);
    $this->travelTo(Carbon::parse('2026-12-19 10:00:00', 'Asia/Jakarta'));
    $returned = $service->complete($f['cashier'], $f['rental'], $f['payload']);
    expect($returned->status)->toBe('completed')->and($returned->late_fee_settlement['days'])->toBe(1)
        ->and($returned->late_fee_settlement['assessed'])->toBe(0)->and($returned->payments()->count())->toBe(1);
});

test('failed audit insert rolls back physical return', function () {
    $this->travelTo(Carbon::parse('2026-12-18 10:00:00', 'Asia/Jakarta'));
    $f = returnFixture();
    $count = $f['first']->histories()->count();
    RentalHistory::creating(fn () => throw new RuntimeException('Audit failure'));
    try {
        expect(fn () => app(RentalReturnService::class)->complete($f['cashier'], $f['rental'], $f['payload']))->toThrow(RuntimeException::class);
    } finally {
        \Illuminate\Support\Facades\Event::forget('eloquent.creating: '.RentalHistory::class);
    }
    expect($f['rental']->refresh()->status)->toBe('active')->and($f['rental']->returned_at)->toBeNull()
        ->and($f['first']->refresh()->rented_quantity)->toBe(0)->and($f['second']->refresh()->rented_quantity)->toBe(0)
        ->and($f['first']->histories()->count())->toBe($count)->and($f['rental']->histories()->count())->toBe(1);
});

test('guest and inactive cashier cannot confirm returns', function () {
    $this->travelTo(Carbon::parse('2026-12-18 10:00:00', 'Asia/Jakarta'));
    $f = returnFixture();
    $this->postJson(route('pos.rentals.return', $f['rental']), $f['payload'])->assertUnauthorized();
    $f['cashier']->forceFill(['is_active' => false])->save();
    expect(fn () => app(RentalReturnService::class)->complete($f['cashier'], $f['rental'], $f['payload']))->toThrow(\Illuminate\Auth\Access\AuthorizationException::class);
    expect($f['rental']->refresh()->status)->toBe('active');
});

test('late fee is paid once and recorded separately from rental principal', function () {
    $this->travelTo(Carbon::parse('2026-12-20 10:00:00', 'Asia/Jakarta'));
    $f = returnFixture(true);
    // Subsequent policy changes cannot alter the original quote.
    app(RentalSettingService::class)->update($f['owner'], ['revision' => 2, 'late_fee_enabled' => true, 'late_fee_mode' => 'item', 'late_fee_rate' => 50000, 'reason' => 'Tarif baru']);
    $payload = [...$f['payload'], 'expected_late_fee' => 20000, 'late_fee_action' => 'pay', 'payment_method' => 'cash', 'payment_confirmed' => true];
    $this->actingAs($f['cashier'])->post(route('pos.rentals.return', $f['rental']), $payload)->assertRedirect(route('pos.rentals.show', $f['rental']));
    $rental = $f['rental']->refresh();
    expect($rental->status)->toBe('completed')->and($rental->total_amount)->toBe(300000)
        ->and($rental->late_fee_settlement['days'])->toBe(2)->and($rental->late_fee_settlement['paid'])->toBe(20000)
        ->and($rental->payments()->where('kind', 'late_fee')->sole()->amount)->toBe(20000)
        ->and((int) $rental->payments()->sum('amount'))->toBe(320000)
        ->and($rental->histories()->latest('id')->first()->after['late_fee_settlement'])->toEqual($rental->late_fee_settlement);
    expect(fn () => app(RentalReturnService::class)->complete($f['cashier'], $rental, $payload))->toThrow(ValidationException::class);
    expect($rental->payments()->count())->toBe(2)->and($f['first']->refresh()->rented_quantity)->toBe(0);
    $this->get(route('pos.rentals.show', $rental))->assertOk()->assertInertia(fn (Assert $p) => $p->where('payment_summary.net', 320000)->where('payment_summary.late_fee_received', 20000));
});

test('per item policy calculates quantity and only superadmin may waive with reason', function () {
    $this->travelTo(Carbon::parse('2026-12-20 10:00:00', 'Asia/Jakarta'));
    $f = returnFixture(true);
    // Use another rental with the new policy, without modifying any historical snapshot.
    app(RentalSettingService::class)->update($f['owner'], ['revision' => 2, 'late_fee_enabled' => true, 'late_fee_mode' => 'item', 'late_fee_rate' => 10000, 'reason' => 'Per unit']);
    $rental = app(RentalService::class)->create($f['cashier'], ['request_id' => (string) Str::uuid(), 'customer_ulid' => $f['rental']->customer_snapshot['ulid'], 'pickup_date' => '2026-12-16', 'due_date' => '2026-12-18', 'items' => $f['payload']['items'], 'payment_method' => 'cash', 'expected_subtotal' => 300000, 'expected_policy_revision' => 3]);
    $payload = [...$f['payload'], 'revision' => $rental->histories()->max('id'), 'expected_late_fee' => 60000, 'late_fee_action' => 'waive', 'late_fee_waiver_reason' => 'Kebijakan pemilik'];
    $service = app(RentalReturnService::class);
    expect(fn () => $service->complete($f['cashier'], $rental, $payload))->toThrow(\Illuminate\Auth\Access\AuthorizationException::class);
    expect(fn () => $service->complete($f['owner'], $rental, [...$payload, 'late_fee_waiver_reason' => ' ']))->toThrow(ValidationException::class);
    $result = $service->complete($f['owner'], $rental, $payload);
    expect($result->late_fee_settlement['assessed'])->toBe(60000)->and($result->late_fee_settlement['waived'])->toBe(60000)
        ->and($result->late_fee_settlement['paid'])->toBe(0)->and($result->payments()->count())->toBe(1)
        ->and($result->histories()->latest('id')->first()->actor_id)->toBe($f['owner']->id)->and($f['first']->refresh()->rented_quantity)->toBe(0);
});

test('stale fee or unconfirmed payment leaves rental and history unchanged', function () {
    $this->travelTo(Carbon::parse('2026-12-20 10:00:00', 'Asia/Jakarta'));
    $f = returnFixture(true);
    $payload = [...$f['payload'], 'expected_late_fee' => 20000, 'late_fee_action' => 'pay', 'payment_method' => 'cash', 'payment_confirmed' => true];
    foreach ([['expected_late_fee' => 10000], ['payment_confirmed' => false], ['payment_method' => 'invalid'], ['late_fee_action' => null]] as $override) {
        expect(fn () => app(RentalReturnService::class)->complete($f['cashier'], $f['rental'], [...$payload, ...$override]))->toThrow(ValidationException::class);
    }
    expect($f['rental']->refresh()->status)->toBe('active')->and($f['rental']->late_fee_settlement)->toBeNull()
        ->and($f['rental']->histories()->count())->toBe(1)->and($f['rental']->payments()->count())->toBe(1)->and($f['first']->refresh()->rented_quantity)->toBe(0);
});

test('failed late fee ledger insert rolls back entire return', function () {
    $this->travelTo(Carbon::parse('2026-12-20 10:00:00', 'Asia/Jakarta'));
    $f = returnFixture(true);
    $count = $f['first']->histories()->count();
    \App\Models\RentalPayment::creating(fn () => throw new RuntimeException('Ledger failure'));
    try {
        expect(fn () => app(RentalReturnService::class)->complete($f['cashier'], $f['rental'], [...$f['payload'], 'expected_late_fee' => 20000, 'late_fee_action' => 'pay', 'payment_method' => 'cash', 'payment_confirmed' => true]))->toThrow(RuntimeException::class);
    } finally {
        \Illuminate\Support\Facades\Event::forget('eloquent.creating: '.\App\Models\RentalPayment::class);
    }
    expect($f['rental']->refresh()->status)->toBe('active')->and($f['rental']->returned_at)->toBeNull()->and($f['rental']->late_fee_settlement)->toBeNull()
        ->and($f['first']->refresh()->rented_quantity)->toBe(0)->and($f['first']->histories()->count())->toBe($count)
        ->and($f['rental']->histories()->count())->toBe(1)->and($f['rental']->payments()->count())->toBe(1);
});

test('return and history lists expose a selected transaction without coupling pagination or tabs', function () {
    $this->travelTo(Carbon::parse('2026-12-18 10:00:00', 'Asia/Jakarta'));
    $f = returnFixture();
    $rental = $f['rental'];
    $this->actingAs($f['cashier'])->get(route('pos.rentals.index', ['view' => 'returns']))
        ->assertOk()->assertInertia(fn (Assert $p) => $p->where('filters.status', 'active')->where('selected_detail', null));
    $this->get(route('pos.rentals.index', ['view' => 'history', 'status' => 'active', 'detail' => $rental->ulid, 'per_page' => 25, 'histories_per_page' => 10]))
        ->assertOk()->assertInertia(fn (Assert $p) => $p->where('filters.view', 'history')->where('detail_mode', 'detail')
            ->where('rows.per_page', 25)->where('selected_detail.histories.per_page', 10)
            ->where('selected_detail.rental.ulid', $rental->ulid)->has('selected_detail.rental.items', 2));
    $this->get(route('pos.monitoring.index', ['detail' => $rental->ulid]))
        ->assertOk()->assertInertia(fn (Assert $p) => $p->where('selected_detail.rental.ulid', $rental->ulid));
    $this->post(route('pos.rentals.return', ['rental' => $rental, 'workspace' => 'rentals', 'list_view' => 'returns', 'list_status' => 'active', 'list_search' => 'Pelanggan', 'list_per_page' => '25']), $f['payload'])
        ->assertRedirect(route('pos.rentals.index', ['search' => 'Pelanggan', 'per_page' => 25, 'view' => 'returns', 'status' => 'active']));
    $this->get(route('pos.rentals.index', ['view' => 'returns']))->assertOk()->assertInertia(fn (Assert $p) => $p->where('rows.total', 0)->where('selected_detail', null));
    $this->get(route('pos.rentals.index', ['view' => 'history', 'detail' => $rental->ulid]))
        ->assertOk()->assertInertia(fn (Assert $p) => $p->where('selected_detail.rental.status', 'completed')->where('selected_detail.histories.total', 2));
});
