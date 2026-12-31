<?php

namespace App\Services;

use Symfony\Component\HttpFoundation\StreamedResponse;

class RevenueReportExportService
{
    public function __construct(private RevenueReportQueryService $queries) {}

    public function csv(array $filters): StreamedResponse
    {
        $base = $this->queries->movements($filters);
        $lastId = (int) (clone $base)->max('id');
        $filename = 'laporan-pendapatan-'.$filters['from'].'-'.$filters['to'].'.csv';
        return response()->streamDownload(function () use ($base, $lastId) {
            $output = fopen('php://output', 'w');
            try {
                fwrite($output, "\xEF\xBB\xBF");
                fputcsv($output, ['Waktu (WIB)', 'ID pembayaran', 'Referensi transaksi', 'Customer', 'Jenis', 'Metode (snapshot)', 'Jumlah (IDR)', 'Impor historis', 'No. nota'], ',', '"', '');
                foreach ($base->where('id', '<=', $lastId)->with('rental:id,ulid,customer_snapshot')->lazyById(500) as $payment) {
                    $row = $this->queries->row($payment);
                    fputcsv($output, [
                        $row['occurred_at'], $row['ulid'], $row['rental_ulid'], self::safeText($row['customer']),
                        self::safeText($row['kind_label']), self::safeText($row['method_name']), $row['amount'], $row['imported'] ? 'Ya' : 'Tidak', $row['receipt_number'],
                    ], ',', '"', '');
                }
            } finally {
                fclose($output);
            }
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public static function safeText(string $text): string
    {
        // Prevent spreadsheet formula interpretation, including leading whitespace/control characters.
        return preg_match('/^(?:[\p{Z}\p{C}]*[=+\-@＝＋－＠]|[\p{C}])/u', $text) !== 0 ? "'".$text : $text;
    }
}
