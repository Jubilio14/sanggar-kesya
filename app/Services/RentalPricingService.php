<?php

namespace App\Services;

use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class RentalPricingService
{
    public const MAX_SUBTOTAL = 1000000000000;

    public function calculate(array $data, Collection $products): array
    {
        $duration = (int) (new DateTimeImmutable($data['pickup_date']))->diff(new DateTimeImmutable($data['due_date']))->format('%a');
        if ($duration > 366) {
            throw ValidationException::withMessages(['due_date' => 'Durasi sewa maksimal 366 hari.']);
        }
        $days = $data['pricing_mode'] === 'daily' ? max(1, $duration) : 1;
        $subtotal = 0;
        $lines = [];
        foreach ($data['items'] as $item) {
            $product = $products->get($item['product_ulid']);
            $lineTotal = $product->rental_price * $item['quantity'] * $days;
            if ($lineTotal > self::MAX_SUBTOTAL - $subtotal) {
                throw ValidationException::withMessages(['items' => 'Subtotal maksimal Rp1.000.000.000.000.']);
            }
            $subtotal += $lineTotal;
            $lines[] = [
                'product_id' => $product->id,
                'product_snapshot' => $product->only(['ulid', 'name']),
                'quantity' => $item['quantity'], 'unit_price' => $product->rental_price, 'line_total' => $lineTotal,
            ];
        }
        if ($data['discount'] > $subtotal) {
            throw ValidationException::withMessages(['discount' => 'Diskon tidak boleh melebihi subtotal.']);
        }
        if ($data['discount'] > 0 && $data['discount_reason'] === null) {
            throw ValidationException::withMessages(['discount_reason' => 'Alasan diskon wajib diisi.']);
        }
        return ['billable_days' => $days, 'subtotal' => $subtotal, 'total_amount' => $subtotal - $data['discount'], 'lines' => $lines];
    }
}
