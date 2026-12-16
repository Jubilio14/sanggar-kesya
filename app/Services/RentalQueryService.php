<?php

namespace App\Services;

use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Rental;
use App\Models\RentalItem;

class RentalQueryService
{
    public function products(string $search): array
    {
        $query = Product::query()->where('is_active', true)->whereColumn('total_quantity', '>', 'rented_quantity');
        if ($search !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
            $query->whereRaw("name LIKE ? ESCAPE '!'", ['%'.$escaped.'%']);
        }
        return $query->orderBy('name')->orderBy('id')->limit(25)->get()->map(fn (Product $p) => [
            ...$p->only(['ulid', 'name', 'rental_price']), 'available_quantity' => $p->available_quantity,
        ])->all();
    }

    public function paymentMethods(): array
    {
        return PaymentMethod::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->orderBy('id')->get(['code', 'name'])->toArray();
    }

    public static function present(Rental $rental): array
    {
        return [
            ...$rental->only(['ulid', 'customer_snapshot', 'pricing_mode', 'billable_days', 'status', 'subtotal', 'discount', 'discount_reason', 'total_amount', 'payment_method_snapshot', 'notes']),
            'late_fee_snapshot' => $rental->late_fee_snapshot,
            'late_fee_settlement' => $rental->late_fee_settlement,
            'pickup_date' => $rental->pickup_date->toDateString(), 'due_date' => $rental->due_date->toDateString(),
            'paid_at' => $rental->paid_at?->toIso8601String(),
            'returned_at' => $rental->returned_at?->toIso8601String(),
            'items' => $rental->items->map(fn (RentalItem $item) => $item->only(['product_snapshot', 'quantity', 'unit_price', 'line_total']))->all(),
        ];
    }
}
