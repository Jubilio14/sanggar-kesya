<?php

namespace App\Services;

use App\Models\ReceiptTemplate;
use App\Models\Rental;
use App\Support\ReceiptTemplateData;
use Illuminate\Support\Facades\DB;

class ReceiptQueryService
{
    public function settings(): array
    {
        $template = ReceiptTemplate::query()->findOrFail(1);
        return ['settings' => $template->snapshot(), 'variables' => ReceiptTemplateData::VARIABLES, 'requiredVariables' => ReceiptTemplateData::REQUIRED, 'defaults' => ReceiptTemplateData::defaults(), 'sample' => $this->sample(), 'histories' => $template->histories()->latest('id')->paginate(10)->through(fn ($h) => $h->only(['id', 'action', 'actor_snapshot', 'before', 'after', 'reason', 'created_at']))];
    }

    public function receipt(Rental $rental, ?int $width = null): array
    {
        return DB::transaction(function () use ($rental, $width) {
            $rental = Rental::query()->sharedLock()->findOrFail($rental->id);
            $rental->load('items');
            $template = ReceiptTemplate::query()->findOrFail(1)->snapshot();
            $money = fn ($amount) => 'Rp'.number_format((int) $amount, 0, ',', '.');
            $values = [
                'reference' => $rental->ulid,
                'status' => match ($rental->status) { 'cancelled' => 'DIBATALKAN', 'completed' => 'SELESAI', default => 'AKTIF' },
                'customer_name' => $rental->customer_snapshot['name'], 'customer_phone' => $rental->customer_snapshot['phone'],
                'pickup_date' => $rental->pickup_date->format('d/m/Y'), 'due_date' => $rental->due_date->format('d/m/Y'),
                'days' => $rental->billable_days.' hari',
                'items' => $rental->items->map(fn ($item) => $item->product_snapshot['name'].' × '.$item->quantity."\n".$money($item->unit_price).($rental->pricing_mode === 'daily' ? '/hari × '.$rental->billable_days.' hari' : '/sewa').' = '.$money($item->line_total))->implode("\n"),
                'subtotal' => $money($rental->subtotal), 'discount' => $money($rental->discount), 'total' => $money($rental->total_amount),
                'payment_method' => $rental->payment_method_snapshot['name'] ?? 'Tidak diperlukan',
                'late_fee' => $money($rental->payments()->where('kind', 'late_fee')->sum('amount')),
                'refunded' => $money(-$rental->payments()->where('amount', '<', 0)->sum('amount')),
                'net' => $money($rental->payments()->sum('amount')),
                'returned_at' => $rental->returned_at ? 'Dikembalikan: '.$rental->returned_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB' : '',
            ];
            return ['text' => ReceiptTemplateData::render($template['body'], [...$template, ...$values]), 'width' => $width ?? $template['paper_width'], 'fontSize' => $template['font_size'], 'alignment' => $template['alignment'], 'revision' => $template['revision'], 'reference' => $rental->ulid, 'cancelled' => $rental->status === 'cancelled'];
        });
    }

    private function sample(): array
    {
        return ['reference' => '01CONTOHNOTA', 'status' => 'AKTIF', 'customer_name' => 'Pelanggan Contoh', 'customer_phone' => '081234567890', 'pickup_date' => '16/12/2026', 'due_date' => '18/12/2026', 'days' => '2 hari', 'items' => "Kebaya × 2\nRp50.000/hari × 2 hari = Rp200.000", 'subtotal' => 'Rp200.000', 'discount' => 'Rp20.000', 'total' => 'Rp180.000', 'payment_method' => 'Tunai', 'late_fee' => 'Rp0', 'refunded' => 'Rp0', 'net' => 'Rp180.000', 'returned_at' => ''];
    }
}
