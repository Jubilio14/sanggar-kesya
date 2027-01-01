<?php

use App\Models\PaymentMethod;
use App\Models\RentalPayment;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\CustomerService;
use App\Services\PaymentMethodService;
use App\Services\RentalManagementService;
use App\Services\RentalReturnService;
use App\Services\RentalService;
use App\Services\RentalSettingService;
use App\Services\RevenueReportExportService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function revenueFixture(bool $fee = false, string $name = 'Customer laporan'): array
{
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create();
    if ($fee) app(RentalSettingService::class)->update($owner, ['revision' => 1, 'late_fee_enabled' => true, 'late_fee_mode' => 'transaction', 'late_fee_rate' => 10000, 'reason' => 'Uji laporan']);
    \App\Models\RentalSetting::query()->update(['daily_rate' => 50000]); // Test fixture only.
    $customer = app(CustomerService::class)->save($owner, ['name' => $name, 'phone' => '081234567890']);
    $product = app(CatalogService::class)->saveProduct($owner, ['name' => 'Kebaya laporan', 'is_active' => true]);
    $items = [['product_ulid' => $product->ulid, 'quantity' => 2]];
    $payload = ['request_id' => (string) Str::uuid(), 'customer_ulid' => $customer->ulid, 'pickup_date' => '2026-12-16', 'due_date' => '2026-12-18', 'items' => $items, 'payment_method' => 'cash'];
    $rental = app(RentalService::class)->create($cashier, $payload);
    return compact('owner', 'cashier', 'rental', 'items', 'payload');
}

function revenueCancel(array $f): void
{
    app(RentalManagementService::class)->cancel($f['owner'], $f['rental'], ['revision' => $f['rental']->histories()->max('id'), 'reason' => 'Pembatalan laporan', 'stock_confirmed' => true, 'no_refund_confirmed' => true]);
}

test('revenue uses inclusive WIB boundaries and historical cancellation refund occurs in its own period', function () {
    $this->travelTo(Carbon::parse('2026-12-15 16:59:59', 'UTC'));
    $f = revenueFixture();
    $this->travelTo(Carbon::parse('2026-12-15 17:00:00', 'UTC'));
    kesyaHistoricalCancellation($f);
    $this->actingAs($f['owner'])->get(route('admin.revenue-report.index', ['from' => '2026-12-15', 'to' => '2026-12-15']))->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/revenue-report/Index')->where('summary.initial', 100000)->where('summary.refunded', 0)->where('summary.net', 100000)->where('rows.total', 1));
    $this->get(route('admin.revenue-report.index', ['from' => '2026-12-16', 'to' => '2026-12-16']))->assertOk()->assertInertia(fn (Assert $p) => $p->where('summary.received', 0)->where('summary.refunded', 100000)->where('summary.net', -100000)->where('rows.data.0.occurred_at', '2026-12-16 00:00:00')->where('rows.data.0.kind', 'cancellation_refund'));
    expect($f['rental']->refresh()->status)->toBe('cancelled')->and($f['rental']->payments()->count())->toBe(2);
    expect(app(\App\Services\BusinessIntegrityQueryService::class)->discrepancies()['payment_balances'])->toBe(0);
});

test('new cancellation retains payment on the original WIB date without generating a refund', function () {
    $this->travelTo(Carbon::parse('2026-12-15 16:59:59', 'UTC'));
    $f = revenueFixture();
    $this->travelTo(Carbon::parse('2026-12-15 17:00:00', 'UTC'));
    revenueCancel($f);
    $this->actingAs($f['owner'])->get(route('admin.revenue-report.index'))
        ->assertOk()->assertInertia(fn (Assert $p) => $p->where('summary.net', 0)->where('summary.refunded', 0)->where('rows.total', 0));
    $this->get(route('admin.revenue-report.index', ['from' => '2026-12-15', 'to' => '2026-12-16']))
        ->assertOk()->assertInertia(fn (Assert $p) => $p->where('summary.net', 100000)->where('summary.refunded', 0)->where('rows.total', 1));
    expect($f['rental']->refresh()->status)->toBe('cancelled')->and($f['rental']->payments()->count())->toBe(1);
    expect(app(\App\Services\BusinessIntegrityQueryService::class)->discrepancies()['payment_balances'])->toBe(0);
});

test('opening and exporting the report defaults to the current WIB day only', function () {
    $this->travelTo(Carbon::parse('2026-12-15 16:59:59', 'UTC'));
    $f = revenueFixture();
    $this->travelTo(Carbon::parse('2026-12-15 17:00:00', 'UTC'));
    $second = app(RentalService::class)->create($f['cashier'], [...$f['payload'], 'request_id' => (string) Str::uuid()]);
    $this->actingAs($f['owner'])->get(route('admin.revenue-report.index'))
        ->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('filters.from', '2026-12-16')->where('filters.to', '2026-12-16')
            ->where('defaults.from', '2026-12-16')->where('defaults.to', '2026-12-16')
            ->where('summary.received', 100000)->where('rows.total', 1)
            ->where('rows.data.0.rental_ulid', $second->ulid)->where('rows.data.0.receipt_number', $second->receiptNumber())
            ->where('rows.data.0.kind', 'initial')->where('rows.data.0.kind_label', 'Lunas')
            ->has('daily', 1)->where('daily.0.date', '2026-12-16'));
    $response = $this->get(route('admin.revenue-report.export'));
    $response->assertOk()->assertDownload('laporan-pendapatan-2026-12-16-2026-12-16.csv');
    $csv = $response->streamedContent();
    expect($csv)->toContain($second->ulid)->toContain($second->receiptNumber())->toContain('Lunas')->not->toContain($f['rental']->ulid);
    $this->get(route('admin.revenue-report.index', ['from' => '2026-12-01', 'to' => '2026-12-16']))
        ->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('filters.from', '2026-12-01')->where('defaults.from', '2026-12-16')
            ->where('summary.net', 200000)->where('rows.total', 2));
});

test('daily chart aggregates the complete filtered ledger using WIB day boundaries', function () {
    $this->travelTo(Carbon::parse('2026-12-15 16:59:59', 'UTC'));
    $f = revenueFixture();
    // More payments than the requested page size: the chart must not depend on pagination.
    for ($i = 0; $i < 10; $i++) {
        app(RentalService::class)->create($f['cashier'], [...$f['payload'], 'request_id' => (string) Str::uuid()]);
    }
    $this->travelTo(Carbon::parse('2026-12-15 17:00:00', 'UTC'));
    kesyaHistoricalCancellation($f);
    $filters = ['from' => '2026-12-15', 'to' => '2026-12-16', 'per_page' => 10];
    $this->actingAs($f['owner'])->get(route('admin.revenue-report.index', $filters))
        ->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('rows.total', 12)->where('rows.per_page', 10)->has('rows.data', 10)
            ->has('daily', 2)->where('daily.0.date', '2026-12-15')->where('daily.0.received', 1100000)
            ->where('daily.0.refunded', 0)->where('daily.0.net', 1100000)
            ->where('daily.1.date', '2026-12-16')->where('daily.1.received', 0)
            ->where('daily.1.refunded', 100000)->where('daily.1.net', -100000)
            ->where('summary.net', 1000000));
    $method = PaymentMethod::where('code', 'transfer')->sole();
    $this->get(route('admin.revenue-report.index', [...$filters, 'method' => $method->ulid]))
        ->assertOk()->assertInertia(fn (Assert $p) => $p
            ->has('daily', 1)->where('daily.0.date', '2026-12-16')->where('daily.0.net', -100000)
            ->where('summary.net', -100000));
    $this->get(route('admin.revenue-report.index', [...$filters, 'method' => PaymentMethod::where('code', 'qris')->sole()->ulid]))
        ->assertOk()->assertInertia(fn (Assert $p) => $p->has('daily', 0)->where('summary.net', 0));
});

test('initial additional refund and late fee are reconciled without counting latest rental total twice', function () {
    $this->travelTo(Carbon::parse('2026-12-16 03:00:00', 'UTC'));
    $f = revenueFixture(true); $rental = $f['rental']; $manager = app(RentalManagementService::class);
    $base = ['reason' => 'Koreksi', 'stock_confirmed' => true, 'pickup_date' => '2026-12-16', 'items' => $f['items'], 'discount' => 0, 'payment_confirmed' => true, 'payment_method' => 'transfer'];
    $manager->update($f['owner'], $rental, [...$base, 'revision' => $rental->histories()->max('id'), 'due_date' => '2026-12-19', 'items' => [[...$f['items'][0], 'quantity' => 3]], 'expected_total' => 150000]);
    $manager->update($f['owner'], $rental, [...$base, 'revision' => $rental->histories()->max('id'), 'due_date' => '2026-12-18', 'expected_total' => 100000]);
    $this->travelTo(Carbon::parse('2026-12-20 03:00:00', 'UTC'));
    app(RentalReturnService::class)->complete($f['cashier'], $rental, ['revision' => $rental->histories()->max('id'), 'items' => $f['items'], 'stock_confirmed' => true, 'returned_by_name' => 'Pengembali', 'expected_late_fee' => 20000, 'late_fee_action' => 'pay', 'payment_method' => 'qris', 'payment_confirmed' => true]);
    $this->actingAs($f['owner'])->get(route('admin.revenue-report.index', ['from' => '2026-12-01', 'to' => '2026-12-31']))->assertOk()->assertInertia(fn (Assert $p) => $p->where('summary.initial', 100000)->where('summary.additional', 50000)->where('summary.late_fee', 20000)->where('summary.received', 170000)->where('summary.refunded', 50000)->where('summary.net', 120000)->where('summary.movements', 4)->where('summary.rentals', 1)->has('breakdown', 3));
});

test('report groups by method identity after rename and deactivation and retains historical labels', function () {
    $this->travelTo(Carbon::parse('2026-12-16 03:00:00', 'UTC'));
    $f = revenueFixture(); $method = PaymentMethod::where('code', 'cash')->sole(); $service = app(PaymentMethodService::class);
    $service->save($f['owner'], ['name' => 'Tunai baru', 'sort_order' => 1, 'revision' => $method->histories()->max('id'), 'reason' => 'Rename'], $method);
    $service->setStatus($f['owner'], $method, ['is_active' => false, 'revision' => $method->histories()->max('id'), 'reason' => 'Tutup']);
    $this->actingAs($f['owner'])->get(route('admin.revenue-report.index', ['method' => $method->ulid]))->assertOk()->assertInertia(fn (Assert $p) => $p->where('summary.net', 100000)->where('breakdown.0.name', 'Tunai baru')->where('breakdown.0.is_active', false)->where('rows.data.0.method_name', 'Tunai'));
    $this->get(route('admin.revenue-report.index', ['method' => PaymentMethod::where('code', 'qris')->sole()->ulid]))->assertOk()->assertInertia(fn (Assert $p) => $p->where('summary.net', 0)->where('rows.total', 0));
});

test('historical refund without method has its own filter and is never assigned a guessed method', function () {
    $this->travelTo(Carbon::parse('2026-12-16 03:00:00', 'UTC'));
    $f = kesyaLegacyRentalFixture(fn () => revenueFixture(), fn ($f) => kesyaHistoricalCancellation($f, false));
    $this->actingAs($f['owner'])->get(route('admin.revenue-report.index', ['method' => 'unknown']))->assertOk()->assertInertia(fn (Assert $p) => $p->where('summary.imported', 1)->where('summary.net', -100000)->where('breakdown.0.method', 'unknown')->where('rows.data.0.method_name', 'Metode tidak tercatat'));
});

test('report and CSV export require superadmin and validate filters', function () {
    $owner = User::factory()->create(['is_superadmin' => true]); $cashier = User::factory()->create();
    $this->get(route('admin.revenue-report.index'))->assertRedirect(route('login'));
    $this->actingAs($cashier)->get(route('admin.revenue-report.index'))->assertForbidden();
    $this->get(route('admin.revenue-report.export'))->assertForbidden();
    $this->actingAs($owner)->getJson(route('admin.revenue-report.index', ['from' => '2026-12-31', 'to' => '2026-12-01']))->assertUnprocessable()->assertJsonValidationErrors('to');
    $this->getJson(route('admin.revenue-report.export', ['from' => '2025-01-01', 'to' => '2026-12-31']))->assertUnprocessable()->assertJsonValidationErrors('to');
    $this->getJson(route('admin.revenue-report.index', ['method' => 'nonexistent']))->assertUnprocessable()->assertJsonValidationErrors('method');
});

test('CSV contains all filtered ledger rows with signed amounts and formula-safe text without mutating history', function () {
    $this->travelTo(Carbon::parse('2026-12-16 03:00:00', 'UTC'));
    $f = revenueFixture(false, '=1+1'); kesyaHistoricalCancellation($f);
    $before = RentalPayment::orderBy('id')->get()->toArray();
    $response = $this->actingAs($f['owner'])->get(route('admin.revenue-report.export', ['from' => '2026-12-16', 'to' => '2026-12-16']));
    $response->assertOk()->assertDownload('laporan-pendapatan-2026-12-16-2026-12-16.csv');
    $csv = $response->streamedContent();
    expect($csv)->toContain("'".'=1+1')->toContain(',100000,')->toContain(',-100000,')->toContain($f['rental']->ulid);
    expect(RevenueReportExportService::safeText('  @SUM(1)'))->toBe("'  @SUM(1)")->and(RevenueReportExportService::safeText('BCA'))->toBe('BCA');
    expect(RentalPayment::orderBy('id')->get()->toArray())->toBe($before);
});
