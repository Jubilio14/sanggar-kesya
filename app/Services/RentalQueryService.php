<?php

namespace App\Services;

use App\Support\PageSize;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Rental;
use App\Models\RentalItem;

class RentalQueryService
{
    public function products(string $search, ?array $productUlids = null, bool $paginate = false): array
    {
        $query = Product::query()->where('is_active', true);
        if ($productUlids !== null) {
            $query->whereIn('ulid', $productUlids);
        } elseif ($search !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
            $query->whereRaw("name LIKE ? ESCAPE '!'", ['%'.$escaped.'%']);
        }
        $query->orderBy('name')->orderBy('id');
        $present = fn (Product $p) => [...$p->only(['ulid', 'name', 'daily_rate_override']), 'image_url' => $p->imageUrl()];
        if ($paginate && $productUlids === null) {
            return PageSize::pos($query->paginate(PageSize::resolve(25, 'per_page', PageSize::POS_OPTIONS))->through($present));
        }
        return $query->limit($productUlids === null ? 25 : 100)->get()->map($present)->all();
    }

    public function paymentMethods(): array
    {
        return PaymentMethod::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->orderBy('id')->get(['code', 'name'])->toArray();
    }

    public static function present(Rental $rental): array
    {
        $initialCash = $rental->payments()->whereIn('kind', ['initial', 'deposit'])->whereNotNull('cash_tendered')->oldest('id')->first();
        return [
            'initial_cash_tendered' => $initialCash?->cash_tendered, 'initial_cash_change' => $initialCash?->cashChange(),
            'receipt_number' => $rental->receiptNumber(), ...$rental->paymentState(), ...$rental->only(['ulid', 'customer_snapshot', 'pricing_mode', 'billable_days', 'status', 'subtotal', 'discount', 'discount_reason', 'total_amount', 'payment_method_snapshot', 'notes', 'daily_rate', 'picked_up_by_name', 'returned_by_name']),
            'late_fee_snapshot' => $rental->late_fee_snapshot,
            'late_fee_settlement' => $rental->late_fee_settlement,
            'pickup_date' => $rental->pickup_date->toDateString(), 'due_date' => $rental->due_date->toDateString(),
            'paid_at' => $rental->paid_at?->toIso8601String(),
            'returned_at' => $rental->returned_at?->toIso8601String(),
            'items' => $rental->items->map(fn (RentalItem $item) => $item->only(['ulid', 'product_snapshot', 'quantity', 'unit_price', 'line_total', 'notes']))->all(),
        ];
    }
}
