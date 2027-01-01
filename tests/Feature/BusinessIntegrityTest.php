<?php

use App\Models\Rental;
use App\Models\RentalPayment;
use App\Models\User;
use App\Services\BusinessIntegrityQueryService;
use App\Services\CatalogService;
use App\Services\CustomerService;
use App\Services\RentalManagementService;
use App\Services\RentalService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

function integrityFixture(int $stock = 5): array
{
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create();
    \App\Models\RentalSetting::query()->update(['daily_rate' => 50000]); // Test fixture only.
    $customer = app(CustomerService::class)->save($owner, ['name' => 'Integrity customer', 'phone' => '081234567890']);
    $product = app(CatalogService::class)->saveProduct($owner, ['name' => 'Integrity product', 'is_active' => true]);
    $product->forceFill(['total_quantity' => $stock])->save(); // Legacy stock only.
    $payload = ['request_id' => (string) Str::uuid(), 'customer_ulid' => $customer->ulid,
        'pickup_date' => '2026-12-16', 'due_date' => '2026-12-18',
        'items' => [['product_ulid' => $product->ulid, 'quantity' => 2]], 'payment_method' => 'cash'];
    $rental = app(RentalService::class)->create($cashier, $payload);
    return compact('owner', 'cashier', 'customer', 'product', 'payload', 'rental');
}

function assertIntegritySqlRejected(callable $operation, int $driverCode): void
{
    try {
        $operation();
        throw new RuntimeException('Database unexpectedly accepted the operation.');
    } catch (QueryException $exception) {
        expect((int) $exception->errorInfo[1])->toBe($driverCode);
    }
}

test('all business history and ledger tables have immutable update and delete triggers', function () {
    $tables = ['user_histories', 'category_histories', 'product_histories', 'customer_histories', 'rental_histories',
        'payment_method_histories', 'rental_setting_histories', 'receipt_template_histories', 'rental_payments', 'institution_histories', 'session_activity_logs'];
    $triggers = DB::table('information_schema.TRIGGERS')->where('TRIGGER_SCHEMA', DB::getDatabaseName())
        ->whereIn('EVENT_OBJECT_TABLE', $tables)->where('ACTION_TIMING', 'BEFORE')->get();
    foreach ($tables as $table) {
        foreach (['UPDATE', 'DELETE'] as $event) {
            expect($triggers->contains(fn ($t) => $t->EVENT_OBJECT_TABLE === $table && $t->EVENT_MANIPULATION === $event
                && $t->TRIGGER_NAME === $table.'_deny_'.strtolower($event)))->toBeTrue();
        }
    }
});

test('raw SQL and bulk queries cannot overwrite or delete existing audit records', function () {
    $f = integrityFixture();
    $categoryId = DB::table('categories')->insertGetId(['ulid' => (string) Str::ulid(), 'name' => 'Legacy category', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('category_histories')->insert(['category_id' => $categoryId, 'actor_id' => $f['owner']->id, 'action' => 'created', 'after' => json_encode(['name' => 'Legacy category'], JSON_THROW_ON_ERROR), 'created_at' => now()]);
    DB::table('user_histories')->insert(['user_id' => $f['cashier']->id, 'actor_id' => $f['owner']->id, 'action' => 'created', 'after' => json_encode(['username' => $f['cashier']->username], JSON_THROW_ON_ERROR), 'created_at' => now()]);
    foreach (['user_histories', 'category_histories', 'product_histories', 'customer_histories', 'rental_histories', 'rental_payments', 'payment_method_histories', 'rental_setting_histories', 'receipt_template_histories'] as $table) {
        $row = DB::table($table)->first();
        expect($row)->not->toBeNull();
        assertIntegritySqlRejected(fn () => DB::table($table)->where('id', $row->id)->update(['created_at' => now()->addDay()]), 1644);
        assertIntegritySqlRejected(fn () => DB::table($table)->where('id', $row->id)->delete(), 1644);
        expect(DB::table($table)->where('id', $row->id)->first())->toEqual($row);
    }
});

test('ledger foreign key requires both the same rental and the same actor as its audit event', function () {
    $f = integrityFixture();
    $free = app(RentalService::class)->create($f['cashier'], [...$f['payload'], 'request_id' => (string) Str::uuid(),
        'discount' => 100000, 'discount_reason' => 'Sponsor', 'payment_method' => null]);
    $entry = (array) DB::table('rental_payments')->where('rental_id', $f['rental']->id)->first();
    unset($entry['id']);
    $entry['ulid'] = (string) Str::ulid();
    $entry['rental_history_id'] = $free->histories()->sole()->id;
    assertIntegritySqlRejected(fn () => DB::table('rental_payments')->insert($entry), 1452);
    $entry['rental_id'] = $free->id;
    $entry['actor_id'] = $f['owner']->id;
    assertIntegritySqlRejected(fn () => DB::table('rental_payments')->insert($entry), 1452);
    expect(RentalPayment::count())->toBe(1);
});

test('database rejects impossible stock and rental lifecycle combinations', function () {
    $f = integrityFixture();
    assertIntegritySqlRejected(fn () => DB::table('products')->where('id', $f['product']->id)->update(['rented_quantity' => 6]), 3819);
    assertIntegritySqlRejected(fn () => DB::table('rentals')->where('id', $f['rental']->id)->update(['status' => 'completed']), 3819);
    assertIntegritySqlRejected(fn () => DB::table('rentals')->where('id', $f['rental']->id)->update(['status' => 'invented']), 3819);
    expect($f['rental']->refresh()->status)->toBe('active');
});

test('a second cashier can rent the same type without stock constraints and exact retries remain idempotent', function () {
    $f = integrityFixture(1);
    $service = app(RentalService::class);
    $second = User::factory()->create();
    expect($service->create($f['cashier'], $f['payload'])->id)->toBe($f['rental']->id);
    expect($service->create($second, [...$f['payload'], 'request_id' => (string) Str::uuid()])->id)->not->toBe($f['rental']->id);
    expect($f['product']->refresh()->rented_quantity)->toBe(0)->and(Rental::count())->toBe(2)
        ->and(RentalPayment::count())->toBe(2)->and($f['rental']->histories()->count())->toBe(1);
});

test('incorrect ledger amount after insertion rolls back checkout', function () {
    $f = integrityFixture();
    $historyCount = $f['product']->histories()->count();
    RentalPayment::creating(function (RentalPayment $payment): void { $payment->amount -= 1; });
    try {
        expect(fn () => app(RentalService::class)->create($f['cashier'], [...$f['payload'], 'request_id' => (string) Str::uuid()]))->toThrow(ValidationException::class);
    } finally {
        Event::forget('eloquent.creating: '.RentalPayment::class);
    }
    expect(Rental::count())->toBe(1)->and(RentalPayment::count())->toBe(1)
        ->and($f['product']->refresh()->rented_quantity)->toBe(0)->and($f['product']->histories()->count())->toBe($historyCount);
});

test('incorrect retained-payment audit amount rolls back cancellation and leaves original ledger intact', function () {
    $f = integrityFixture();
    \App\Models\RentalHistory::creating(function (\App\Models\RentalHistory $history): void {
        $history->after = [...$history->after, 'retained_amount' => 1];
    });
    try {
        expect(fn () => app(RentalManagementService::class)->cancel($f['owner'], $f['rental'], [
            'revision' => $f['rental']->histories()->max('id'), 'reason' => 'Cancel test', 'no_refund_confirmed' => true,
            'stock_confirmed' => true,
        ]))->toThrow(ValidationException::class);
    } finally {
        Event::forget('eloquent.creating: '.\App\Models\RentalHistory::class);
    }
    expect($f['rental']->refresh()->status)->toBe('active')->and($f['product']->refresh()->rented_quantity)->toBe(0)
        ->and($f['rental']->payments()->count())->toBe(1)->and($f['rental']->histories()->count())->toBe(1);
});

test('integrity command reports drift without attempting to repair any business data', function () {
    $f = integrityFixture();
    $audit = app(BusinessIntegrityQueryService::class);
    expect(array_sum($audit->discrepancies()))->toBe(0);
    $this->artisan('kesya:audit-integrity')->assertExitCode(0);
    DB::table('rental_items')->where('rental_id', $f['rental']->id)->update(['unit_price' => 50001]);
    DB::table('rentals')->where('id', $f['rental']->id)->update(['subtotal' => 110000, 'total_amount' => 110000, 'paid_amount' => 90000]);
    $issues = $audit->discrepancies();
    expect($issues['rental_line_pricing'])->toBe(1)->and($issues['rental_item_totals'])->toBe(1)->and($issues['payment_balances'])->toBe(1);
    $this->artisan('kesya:audit-integrity')->assertExitCode(1);
    expect($f['product']->refresh()->rented_quantity)->toBe(0)->and($f['rental']->refresh()->total_amount)->toBe(110000);
});
