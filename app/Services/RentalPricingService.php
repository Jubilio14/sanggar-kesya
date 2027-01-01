<?php

namespace App\Services;

use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class RentalPricingService
{
    public const MAX_SUBTOTAL = 1000000000000;

    public function calculate(array $data, Collection $products, ?int $dailyRate, ?Collection $oldItems = null): array
    {
        $duration = (int) (new DateTimeImmutable($data['pickup_date']))->diff(new DateTimeImmutable($data['due_date']))->format('%a');
        if ($duration > 366) {
            throw ValidationException::withMessages(['due_date' => 'Durasi sewa maksimal 366 hari.']);
        }
        $days = max(1, $duration);
        $subtotal = 0;
        $lines = [];
        foreach ($data['items'] as $item) {
            $product = $products->get($item['product_ulid']);
            $old = isset($item['item_ulid']) ? $oldItems?->get($item['item_ulid']) : null;
            if (isset($item['item_ulid']) && (! $old || $old->product_id !== $product->id)) {
                throw ValidationException::withMessages(['items' => 'Baris barang tidak sesuai transaksi.']);
            }
            if (! $old && ! $product->is_active) {
                throw ValidationException::withMessages(['items' => 'Jenis barang sudah nonaktif.']);
            }
            $rate = $item['unit_price_override'] ?? $old?->unit_price ?? $product->daily_rate_override ?? $dailyRate;
            if ($rate === null) {
                throw ValidationException::withMessages(['daily_rate' => 'Harga barang belum tersedia. Atur harga transaksi terlebih dahulu.']);
            }
            if (isset($item['expected_unit_price']) && (int) $item['expected_unit_price'] !== (int) $rate) {
                throw ValidationException::withMessages(['expected_subtotal' => 'Tarif barang berubah. Muat ulang katalog dan periksa harga sebelum menyimpan.']);
            }
            $lineTotal = $rate * $item['quantity'] * (($data['pricing_mode'] ?? 'unit') === 'daily' ? $days : 1);
            if ($lineTotal > self::MAX_SUBTOTAL - $subtotal) {
                throw ValidationException::withMessages(['items' => 'Subtotal maksimal Rp1.000.000.000.000.']);
            }
            $subtotal += $lineTotal;
            $lines[] = [
                'product_id' => $product->id,
                'product_snapshot' => $old?->product_snapshot ?? $product->only(['ulid', 'name']),
                'quantity' => $item['quantity'], 'unit_price' => $rate, 'line_total' => $lineTotal,
                'notes' => array_key_exists('notes', $item) ? $item['notes'] : $old?->notes,
                ...($old ? ['ulid' => $old->ulid] : []),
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
