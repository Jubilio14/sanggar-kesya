<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/** Build the pre-ledger state in tests without bypassing immutable database rows. */
function kesyaLegacyRentalFixture(callable $create, callable $cancel): array
{
    $payments = Mockery::mock(\App\Services\RentalPaymentService::class)->makePartial();
    $payments->shouldReceive('record')->once()->andReturnNull();
    $payments->shouldReceive('assertSettled')->once()->andReturnNull();
    app()->instance(\App\Services\RentalPaymentService::class, $payments);
    try {
        $fixture = $create();
        $cancel($fixture);
    } finally {
        app()->forgetInstance(\App\Services\RentalPaymentService::class);
    }

    $migration = require database_path('migrations/2026_12_16_000007_create_rental_payments.php');
    $import = new ReflectionMethod($migration, 'legacyEntries');
    $import->invoke($migration, false);
    $import->invoke($migration, true);

    return $fixture;
}

/** Test-only fixture for a cancellation made under the historical refund policy.
 * Never invoke the new production cancellation path to manufacture legacy records.
 */
function kesyaHistoricalCancellation(array $fixture, bool $withLedger = true, string $methodCode = 'transfer'): void
{
    $rental = $fixture['rental']->refresh()->load('items');
    $owner = $fixture['owner'];
    \Illuminate\Support\Facades\DB::transaction(function () use ($rental, $owner, $withLedger, $methodCode) {
        $before = \App\Support\RentalAuditSnapshot::capture($rental);
        $rental->forceFill(['status' => 'cancelled', 'paid_amount' => 0])->save();
        $history = $rental->histories()->create([
            'actor_id' => $owner->id, 'actor_snapshot' => $owner->only(['ulid', 'name', 'username']),
            'action' => 'cancelled', 'before' => $before,
            'after' => [...\App\Support\RentalAuditSnapshot::capture($rental),
                'stock_confirmed' => true, 'refund_confirmed' => true, 'refund_amount' => $rental->total_amount],
            'reason' => 'Pembatalan historis',
        ]);
        if ($withLedger && $rental->total_amount > 0) {
            $method = \App\Models\PaymentMethod::where('code', $methodCode)->sole();
            $rental->payments()->create([
                'rental_history_id' => $history->id, 'actor_id' => $history->actor_id, 'actor_snapshot' => $history->actor_snapshot,
                'payment_method_id' => $method->id, 'payment_method_snapshot' => $method->only(['ulid', 'code', 'name']),
                'kind' => 'cancellation_refund', 'amount' => -$rental->total_amount, 'reason' => 'Refund historis',
            ]);
        }
    });
}
