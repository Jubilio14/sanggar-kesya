<?php

use App\Models\User;
use App\Services\CatalogService;
use App\Services\CustomerService;
use App\Services\RentalManagementService;
use App\Services\RentalReturnService;
use App\Services\RentalService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function monitoringFixture(): array
{
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create();
    \App\Models\RentalSetting::query()->update(['daily_rate' => 10000]); // Test fixture only.
    $customer = app(CustomerService::class)->save($owner, ['name' => 'Putri Monitoring', 'phone' => '081234567890']);
    $product = app(CatalogService::class)->saveProduct($owner, ['name' => 'Kebaya Monitoring', 'is_active' => true]);
    return compact('owner', 'cashier', 'customer', 'product');
}

function monitoringRental(array $f, string $pickup, string $due, int $quantity = 1): \App\Models\Rental
{
    return app(RentalService::class)->create($f['cashier'], [
        'request_id' => (string) Str::uuid(), 'customer_ulid' => $f['customer']->ulid,
        'pickup_date' => $pickup, 'due_date' => $due,
        'items' => [['product_ulid' => $f['product']->ulid, 'quantity' => $quantity]],
        'payment_method' => 'cash',
    ]);
}

test('monitoring counts only active allocations and groups due dates using Jakarta calendar', function () {
    $this->travelTo(Carbon::parse('2026-12-16 17:30:00', 'UTC'));
    $f = monitoringFixture();
    $overdue = monitoringRental($f, '2026-12-14', '2026-12-16', 2);
    monitoringRental($f, '2026-12-16', '2026-12-17', 3);
    monitoringRental($f, '2026-12-16', '2026-12-18', 1);
    $future = monitoringRental($f, '2026-12-19', '2026-12-21', 4);
    $complete = monitoringRental($f, '2026-12-15', '2026-12-16');
    app(RentalReturnService::class)->complete($f['cashier'], $complete, [
        'revision' => $complete->histories()->max('id'), 'items' => [['product_ulid' => $f['product']->ulid, 'quantity' => 1]], 'stock_confirmed' => true, 'returned_by_name' => 'Pengembali',
    ]);
    $cancelled = monitoringRental($f, '2026-12-15', '2026-12-17');
    app(RentalManagementService::class)->cancel($f['owner'], $cancelled, [
        'revision' => $cancelled->histories()->max('id'), 'reason' => 'Batal', 'no_refund_confirmed' => true, 'stock_confirmed' => true,
    ]);
    $this->actingAs($f['cashier'])->get(route('pos.monitoring.index'))->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('pos/rentals/Monitoring')->where('as_of_date', '2026-12-17')->where('stats.active', 4)->where('stats.customers', 1)
        ->where('stats.units', 10)->where('stats.overdue', 1)->where('stats.today', 1)->where('stats.tomorrow', 1)->where('stats.upcoming', 1)
        ->where('rows.total', 4)->where('rows.data.0.ulid', $overdue->ulid)->where('rows.data.0.late_days', 1)
        ->where('rows.data.3.ulid', $future->ulid)->where('rows.data.3.pickup_pending', true));
    expect($f['product']->refresh()->rented_quantity)->toBe(0);
});

test('monitoring filters by each due period without changing the overall totals', function () {
    $this->travelTo(Carbon::parse('2026-12-16 10:00:00', 'Asia/Jakarta'));
    $f = monitoringFixture();
    foreach (['overdue' => '2026-12-15', 'today' => '2026-12-16', 'tomorrow' => '2026-12-17', 'upcoming' => '2026-12-18'] as $period => $due) {
        monitoringRental($f, '2026-12-14', $due);
    }
    $this->actingAs($f['owner']);
    foreach (['overdue', 'today', 'tomorrow', 'upcoming'] as $period) {
        $this->get(route('pos.monitoring.index', compact('period')))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('rows.total', 1)->where('rows.data.0.period', $period)->where('stats.active', 4));
    }
});

test('monitoring searches historical customer and item snapshots and escapes wildcard searches', function () {
    $f = monitoringFixture();
    $rental = monitoringRental($f, '2026-12-16', '2026-12-18', 2);
    app(CustomerService::class)->save($f['owner'], ['name' => 'Nama baru', 'phone' => '085555555555'], $f['customer']);
    $this->actingAs($f['cashier']);
    foreach (['putri', '0812345', 'kebaya', $rental->ulid, $rental->receiptNumber(), strtolower($rental->receiptNumber())] as $search) {
        $this->get(route('pos.monitoring.index', compact('search')))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('rows.total', 1)->where('rows.data.0.ulid', $rental->ulid)->where('rows.data.0.receipt_number', $rental->receiptNumber())->where('rows.data.0.items.0.quantity', 2));
    }
    $this->get(route('pos.monitoring.index', ['search' => '%']))->assertOk()->assertInertia(fn (Assert $p) => $p->where('rows.total', 0));
});

test('monitoring pagination is stable and read only', function () {
    $f = monitoringFixture();
    for ($i = 0; $i < 26; $i++) monitoringRental($f, '2026-12-16', '2026-12-18');
    $before = \App\Models\RentalHistory::count();
    $this->actingAs($f['cashier'])->get(route('pos.monitoring.index', ['page' => 2, 'search' => 'Putri']))->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('rows.total', 26)->where('rows.current_page', 2)->has('rows.data', 1)->where('stats.units', 26));
    expect(\App\Models\RentalHistory::count())->toBe($before)->and($f['product']->refresh()->rented_quantity)->toBe(0);
});

test('monitoring requires active authentication and validates filter inputs', function () {
    $this->get(route('pos.monitoring.index'))->assertRedirect(route('login'));
    $user = User::factory()->create(['is_active' => false]);
    $this->actingAs($user)->get(route('pos.monitoring.index'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->getJson(route('pos.monitoring.index', ['period' => 'completed']))->assertUnprocessable()->assertJsonValidationErrors('period');
    $this->getJson(route('pos.monitoring.index', ['search' => str_repeat('a', 101)]))->assertUnprocessable()->assertJsonValidationErrors('search');
    $this->get(route('pos.monitoring.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->where('stats.active', 0)->where('stats.units', 0)->where('rows.total', 0));
});
