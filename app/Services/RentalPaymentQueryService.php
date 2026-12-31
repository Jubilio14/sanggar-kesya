<?php

namespace App\Services;

use App\Support\PageSize;
use App\Models\Rental;
use App\Models\RentalPayment;

class RentalPaymentQueryService
{
    public function __construct(private RentalQueryService $queries) {}

    public function detail(Rental $rental): array
    {
        $received = (int) $rental->payments()->where('amount', '>', 0)->sum('amount');
        $refunded = -(int) $rental->payments()->where('amount', '<', 0)->sum('amount');
        return [
            'payment_summary' => ['received' => $received, 'refunded' => $refunded, 'net' => $received - $refunded, 'late_fee_received' => (int) $rental->payments()->where('kind', 'late_fee')->sum('amount')],
            'payments' => $rental->payments()->latest('id')->paginate(PageSize::resolve(20, 'payments_per_page'), ['*'], 'payments_page')->withQueryString()->through(fn (RentalPayment $payment) => [
                ...$payment->only(['ulid', 'kind', 'amount', 'cash_tendered', 'reason', 'imported', 'actor_snapshot', 'payment_method_snapshot']),
                'cash_change' => $payment->cashChange(),
                'created_at' => $payment->created_at?->toIso8601String(),
            ]),
            'payment_methods' => $this->queries->paymentMethods(),
        ];
    }
}
