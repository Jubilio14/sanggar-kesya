<?php

namespace App\Support;

use App\Models\Rental;
use App\Models\RentalItem;

/** Historical data must not depend on the public response presentation. */
final class RentalAuditSnapshot
{
    public static function capture(Rental $rental): array
    {
        return [
            ...$rental->only(['ulid', 'customer_snapshot', 'pricing_mode', 'billable_days', 'status', 'subtotal', 'discount', 'discount_reason', 'total_amount', 'payment_method_snapshot', 'notes', 'daily_rate', 'picked_up_by_name', 'returned_by_name']),
            ...$rental->paymentState(),
            'late_fee_snapshot' => $rental->late_fee_snapshot,
            'late_fee_settlement' => $rental->late_fee_settlement,
            'pickup_date' => $rental->pickup_date->toDateString(),
            'due_date' => $rental->due_date->toDateString(),
            'paid_at' => $rental->paid_at?->toIso8601String(),
            'returned_at' => $rental->returned_at?->toIso8601String(),
            'items' => $rental->items->sortBy(fn (RentalItem $item) => $item->ulid)->values()->map(fn (RentalItem $item) => $item->only(['ulid', 'product_snapshot', 'quantity', 'unit_price', 'line_total', 'notes']))->all(),
        ];
    }
}
