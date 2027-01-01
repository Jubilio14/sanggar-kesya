<?php

namespace App\Services;

use App\Support\PageSize;
use App\Models\ReceiptTemplate;
use App\Models\Rental;
use App\Support\ReceiptPresentation;
use App\Support\ReceiptTemplateData;
use Illuminate\Support\Facades\DB;

class ReceiptQueryService
{
    public function settings(): array
    {
        $template = ReceiptTemplate::query()->findOrFail(1);
        $sample = $this->sample();
        return ['settings' => $template->snapshot(), 'variables' => ReceiptTemplateData::VARIABLES, 'requiredVariables' => ReceiptTemplateData::REQUIRED, 'defaults' => ReceiptTemplateData::defaults(), ...$sample, 'histories' => $template->histories()->latest('id')->paginate(PageSize::resolve(10))->withQueryString()->through(fn ($h) => $h->only(['id', 'action', 'actor_snapshot', 'before', 'after', 'reason', 'created_at']))];
    }

    public function receipt(Rental $rental, ?int $width = null): array
    {
        return DB::transaction(function () use ($rental, $width) {
            $rental = Rental::query()->sharedLock()->findOrFail($rental->id);
            $rental->load(['items' => fn ($query) => $query->orderBy('id')]);
            $template = ReceiptTemplate::query()->findOrFail(1)->snapshot();
            $money = fn ($amount) => ReceiptPresentation::money((int) $amount);
            $lateFee = (int) $rental->payments()->where('kind', 'late_fee')->sum('amount');
            $refund = -(int) $rental->payments()->where('amount', '<', 0)->sum('amount');
            $state = $rental->paymentState();
            $status = match ($state['payment_status']) { 'paid' => 'LUNAS', 'partial' => 'DP', 'unpaid' => 'BELUM LUNAS', default => 'DIBATALKAN' };
            $deposit = (int) $rental->payments()->where('kind', 'deposit')->sum('amount');
            $settlement = $rental->payments()->where('kind', 'settlement')->first();
            $cashRows = $rental->payments()->whereNotNull('cash_tendered')->orderBy('id')->get()->flatMap(function ($payment) use ($money) {
                $suffix = match ($payment->kind) { 'deposit' => ' (DP)', 'settlement' => ' (pelunasan)', default => '' };
                return [
                    ['label' => 'Uang diberikan'.$suffix, 'value' => $money($payment->cash_tendered)],
                    ['label' => 'Kembalian'.$suffix, 'value' => $money($payment->cashChange())],
                ];
            })->all();
            $items = $rental->items->map(fn ($item) => [
                'name' => $item->product_snapshot['name'], 'notes' => $item->notes,
                'calculation' => $item->quantity.' × '.$money($item->unit_price).($rental->pricing_mode === 'daily' ? '/hari × '.$rental->billable_days.' hari' : '/sewa'),
                'amount' => $money($item->line_total),
            ])->values()->all();
            $values = [
                'reference' => $rental->receiptNumber(),
                'created_at' => $rental->created_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
                'status' => $status, 'payment_status' => $status,
                'paid_amount' => $money($state['paid_amount']), 'balance_due' => $money($state['balance_due']),
                'dp_amount' => $money($deposit), 'settlement_amount' => $money($settlement?->amount ?? 0),
                'settlement_method' => $settlement?->payment_method_snapshot['name'] ?? '',
                'cash_details' => implode("\n", array_map(fn ($row) => $row['label'].': '.$row['value'], $cashRows)),
                'customer_name' => $rental->customer_snapshot['name'], 'customer_phone' => $rental->customer_snapshot['phone'] ?? '',
                'institution_name' => $rental->customer_snapshot['institution_name'] ?? '',
                'institution_group_name' => $rental->customer_snapshot['institution_group_name'] ?? '',
                'picked_up_by_name' => $rental->picked_up_by_name ?? '', 'returned_by_name' => $rental->returned_by_name ?? '',
                'pickup_date' => $rental->pickup_date->format('d/m/Y'), 'due_date' => $rental->due_date->format('d/m/Y'),
                'days' => $rental->billable_days.' hari',
                'items' => $rental->items->map(fn ($item) => $item->product_snapshot['name'].' × '.$item->quantity.($item->notes ? "\nCatatan: ".$item->notes : '')."\n".$item->quantity.' × '.$money($item->unit_price).($rental->pricing_mode === 'daily' ? '/hari × '.$rental->billable_days.' hari' : '/sewa').' = '.$money($item->line_total))->implode("\n"),
                'subtotal' => $money($rental->subtotal), 'discount' => $money($rental->discount), 'total' => $money($rental->total_amount),
                'payment_method' => $rental->payment_method_snapshot['name'] ?? ($state['balance_due'] > 0 ? 'Belum ada' : 'Tidak diperlukan'),
                'late_fee' => $money($lateFee), 'refunded' => $money($refund), 'net' => $money($rental->payments()->sum('amount')),
                'returned_at' => $rental->returned_at ? 'Dikembalikan: '.$rental->returned_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB' : '',
            ];
            $visual = ReceiptPresentation::build($values, $items, (int) $rental->items->sum('quantity'), $rental->discount, $lateFee, $refund, $cashRows);
            $isVisual = $template['layout_mode'] === 'visual';
            return [
                'text' => $isVisual ? ReceiptPresentation::text($template, $visual) : ReceiptTemplateData::render(ReceiptTemplateData::withIdentityDetails(ReceiptTemplateData::withPaymentDetails($template['body']), $values), [...$template, ...$values]),
                'visual' => $isVisual ? $visual : null, 'template' => $template,
                ...ReceiptTemplateData::printStyle($template, $width), 'revision' => $template['revision'], 'reference' => $rental->ulid, 'receipt_number' => $rental->receiptNumber(), 'cancelled' => $rental->status === 'cancelled',
            ];
        });
    }

    private function sample(): array
    {
        $sample = [
            'reference' => 'SK-000001', 'created_at' => '30/12/2026 14:30 WIB', 'status' => 'DP', 'payment_status' => 'DP', 'paid_amount' => 'Rp40.000', 'balance_due' => 'Rp70.000', 'dp_amount' => 'Rp40.000', 'settlement_amount' => 'Rp0', 'settlement_method' => '',
            'cash_details' => "Uang diberikan (DP): Rp50.000\nKembalian (DP): Rp10.000", 'customer_name' => 'Pelanggan Contoh', 'customer_phone' => '081234567890', 'institution_name' => 'SMA 2', 'institution_group_name' => 'Kelas 10B', 'picked_up_by_name' => 'Pengambil Contoh', 'returned_by_name' => '',
            'pickup_date' => '30/12/2026', 'due_date' => '01/01/2027', 'days' => '2 hari',
            'items' => "Kebaya Premium × 2\nCatatan: Maroon, ukuran L\n2 × Rp40.000/sewa = Rp80.000\nJarid × 2\n2 × Rp20.000/sewa = Rp40.000",
            'subtotal' => 'Rp120.000', 'discount' => 'Rp10.000', 'total' => 'Rp110.000',
            'payment_method' => 'Tunai', 'late_fee' => 'Rp0', 'refunded' => 'Rp0', 'net' => 'Rp40.000', 'returned_at' => '',
        ];
        $sampleVisual = ReceiptPresentation::build($sample, [
            ['name' => 'Kebaya Premium', 'notes' => 'Maroon, ukuran L', 'calculation' => '2 × Rp40.000/sewa', 'amount' => 'Rp80.000'],
            ['name' => 'Jarid', 'notes' => null, 'calculation' => '2 × Rp20.000/sewa', 'amount' => 'Rp40.000'],
        ], 4, 10000, 0, 0, [
            ['label' => 'Uang diberikan (DP)', 'value' => 'Rp50.000'],
            ['label' => 'Kembalian (DP)', 'value' => 'Rp10.000'],
        ]);
        return compact('sample', 'sampleVisual');
    }
}
