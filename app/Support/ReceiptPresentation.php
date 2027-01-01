<?php

namespace App\Support;

/** Canonical customer-facing receipt content, used by live preview and printed receipts. */
final class ReceiptPresentation
{
    public static function money(int $amount): string
    {
        return 'Rp'.number_format($amount, 0, ',', '.');
    }

    public static function build(array $values, array $items, int $quantity, int $discount, int $lateFee, int $refund, array $cashRows = []): array
    {
        $details = [
            ['label' => 'No. nota', 'value' => $values['reference']],
            ['label' => 'Tanggal transaksi', 'value' => $values['created_at']],
            ['label' => 'Pelanggan', 'value' => $values['customer_name']],
        ];
        foreach (['institution_name' => 'Instansi', 'institution_group_name' => 'Unit / bagian', 'picked_up_by_name' => 'Pengambil', 'returned_by_name' => 'Pengembali'] as $key => $label) {
            if (! empty($values[$key])) $details[] = ['label' => $label, 'value' => $values[$key]];
        }
        if ($values['customer_phone']) $details[] = ['label' => 'No. HP', 'value' => $values['customer_phone']];
        $details = [...$details,
            ['label' => 'Tgl. ambil', 'value' => $values['pickup_date']],
            ['label' => 'Tgl. kembali', 'value' => $values['due_date']],
            ['label' => 'Durasi', 'value' => $values['days']],
        ];
        if ($values['returned_at']) $details[] = ['label' => 'Pengembalian', 'value' => str_replace('Dikembalikan: ', '', $values['returned_at'])];
        $summary = [
            ['label' => 'Total barang', 'value' => $quantity.' unit'],
            ['label' => 'Subtotal', 'value' => $values['subtotal']],
        ];
        if ($discount > 0) $summary[] = ['label' => 'Diskon', 'value' => '-'.$values['discount']];
        $summary[] = ['label' => 'Total sewa', 'value' => $values['total'], 'emphasis' => true];
        $summary[] = ['label' => 'Status pembayaran', 'value' => $values['payment_status'], 'emphasis' => true];
        if ($values['dp_amount'] !== 'Rp0') $summary[] = ['label' => 'DP', 'value' => $values['dp_amount']];
        if ($values['payment_method'] !== 'Tidak diperlukan' && $values['payment_method'] !== 'Belum ada' && ($values['dp_amount'] !== 'Rp0' || $values['settlement_amount'] === 'Rp0')) {
            $summary[] = ['label' => $values['dp_amount'] !== 'Rp0' ? 'Metode DP' : 'Metode bayar', 'value' => $values['payment_method']];
        }
        if ($values['settlement_amount'] !== 'Rp0') {
            $summary[] = ['label' => 'Pelunasan', 'value' => $values['settlement_amount']];
            $summary[] = ['label' => 'Metode pelunasan', 'value' => $values['settlement_method']];
        }
        if ($values['payment_status'] !== 'DIBATALKAN') {
            $summary[] = ['label' => 'Sisa pembayaran', 'value' => $values['balance_due'], 'emphasis' => $values['balance_due'] !== 'Rp0'];
        }
        if ($lateFee > 0) $summary[] = ['label' => 'Denda dibayar', 'value' => $values['late_fee']];
        if ($refund > 0) $summary[] = ['label' => 'Refund', 'value' => '-'.$values['refunded']];
        // Tender/change is shown only when actually recorded, never inferred from ledger amount.
        $summary = [...$summary, ...$cashRows];
        $summary[] = ['label' => 'Total diterima', 'value' => $values['net'], 'emphasis' => true];
        return compact('details', 'items', 'summary');
    }

    public static function text(array $template, array $visual): string
    {
        $lines = array_values(array_filter([$template['store_name'], $template['store_address'], $template['store_phone']], fn ($line) => $line !== ''));
        $lines[] = 'NOTA PENYEWAAN';
        $lines[] = '------------------------';
        foreach ($visual['details'] as $row) $lines[] = $row['label'].': '.$row['value'];
        $lines[] = '------------------------';
        foreach ($visual['items'] as $index => $item) {
            $lines[] = ($index + 1).'. '.$item['name'];
            if ($item['notes']) $lines[] = 'Catatan: '.$item['notes'];
            $lines[] = $item['calculation'];
            $lines[] = $item['amount'];
        }
        $lines[] = '------------------------';
        foreach ($visual['summary'] as $row) $lines[] = $row['label'].': '.$row['value'];
        if ($template['footer'] !== '') $lines[] = $template['footer'];
        return implode("\n", $lines);
    }
}
