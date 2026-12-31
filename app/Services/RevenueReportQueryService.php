<?php

namespace App\Services;

use App\Support\PageSize;
use App\Models\PaymentMethod;
use App\Models\RentalPayment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class RevenueReportQueryService
{
    public const KIND_LABELS = [
        'initial' => 'Lunas', 'deposit' => 'DP', 'settlement' => 'Pelunasan', 'additional' => 'Pembayaran tambahan',
        'refund' => 'Refund koreksi', 'cancellation_refund' => 'Refund pembatalan (lama)',
        'late_fee' => 'Pembayaran denda',
    ];

    public function movements(array $filters): Builder
    {
        // The DB stores UTC timestamps; report dates are inclusive calendar days in WIB.
        $from = CarbonImmutable::parse($filters['from'], 'Asia/Jakarta')->startOfDay()->utc();
        $until = CarbonImmutable::parse($filters['to'], 'Asia/Jakarta')->addDay()->startOfDay()->utc();
        $query = RentalPayment::query()->where('created_at', '>=', $from)->where('created_at', '<', $until);
        if ($filters['method'] === 'unknown') $query->whereNull('payment_method_id');
        elseif ($filters['method'] !== 'all') {
            $query->whereIn('payment_method_id', PaymentMethod::query()->select('id')->where('ulid', $filters['method']));
        }
        return $query;
    }

    public function report(array $filters): array
    {
        return DB::transaction(function () use ($filters) {
            $base = $this->movements($filters);
            $summary = (clone $base)->toBase()->selectRaw("COUNT(*) AS movements, COUNT(DISTINCT rental_id) AS rentals,
                COALESCE(SUM(CASE WHEN kind = 'initial' THEN amount ELSE 0 END), 0) AS initial,
                COALESCE(SUM(CASE WHEN kind = 'deposit' THEN amount ELSE 0 END), 0) AS deposit,
                COALESCE(SUM(CASE WHEN kind = 'settlement' THEN amount ELSE 0 END), 0) AS settlement,
                COALESCE(SUM(CASE WHEN kind = 'additional' THEN amount ELSE 0 END), 0) AS additional,
                COALESCE(SUM(CASE WHEN kind = 'late_fee' THEN amount ELSE 0 END), 0) AS late_fee,
                COALESCE(SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END), 0) AS received,
                COALESCE(SUM(CASE WHEN amount < 0 THEN -amount ELSE 0 END), 0) AS refunded,
                COALESCE(SUM(amount), 0) AS net,
                COALESCE(SUM(CASE WHEN imported THEN 1 ELSE 0 END), 0) AS imported")->first();
            // Aggregate the same filtered ledger as the cards, not the paginated rows.
            // Ledger timestamps are UTC; add the WIB offset before grouping by calendar day.
            $day = $base->getModel()->getConnection()->getDriverName() === 'sqlite'
                ? "DATE(created_at, '+7 hours')"
                : 'DATE(DATE_ADD(created_at, INTERVAL 7 HOUR))';
            $daily = (clone $base)->toBase()
                ->selectRaw("$day AS report_date, SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END) AS received,
                    SUM(CASE WHEN amount < 0 THEN -amount ELSE 0 END) AS refunded, SUM(amount) AS net")
                ->groupByRaw($day)->orderBy('report_date')->get()
                ->map(fn ($row) => [
                    'date' => $row->report_date, 'received' => (int) $row->received,
                    'refunded' => (int) $row->refunded, 'net' => (int) $row->net,
                ]);
            $methods = PaymentMethod::query()->orderBy('sort_order')->orderBy('name')->orderBy('id')->get(['id', 'ulid', 'name', 'is_active']);
            $byId = $methods->keyBy('id');
            $breakdown = (clone $base)->toBase()->selectRaw('payment_method_id, COUNT(*) AS movements,
                SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END) AS received,
                SUM(CASE WHEN amount < 0 THEN -amount ELSE 0 END) AS refunded, SUM(amount) AS net')
                ->groupBy('payment_method_id')->orderByDesc('net')->orderBy('payment_method_id')->get()->map(function ($row) use ($byId) {
                    $method = $byId->get($row->payment_method_id);
                    return ['method' => $method?->ulid ?? 'unknown', 'name' => $method?->name ?? 'Metode tidak tercatat',
                        'is_active' => $method?->is_active, 'movements' => (int) $row->movements,
                        'received' => (int) $row->received, 'refunded' => (int) $row->refunded, 'net' => (int) $row->net];
                });
            $today = CarbonImmutable::now('Asia/Jakarta')->toDateString();
            return [
                'filters' => $filters,
                'export_url' => route('admin.revenue-report.export', $filters),
                'defaults' => ['from' => $today, 'to' => $today, 'method' => 'all'],
                'summary' => array_map('intval', (array) $summary), 'breakdown' => $breakdown, 'daily' => $daily,
                'methods' => $methods->map(fn (PaymentMethod $method) => $method->only(['ulid', 'name', 'is_active'])),
                'rows' => (clone $base)->with('rental:id,ulid,customer_snapshot')->orderByDesc('created_at')->orderByDesc('id')->paginate(PageSize::resolve())->withQueryString()->through($this->row(...)),
            ];
        });
    }

    public function row(RentalPayment $payment): array
    {
        return [
            'ulid' => $payment->ulid, 'rental_ulid' => $payment->rental->ulid, 'receipt_number' => $payment->rental->receiptNumber(),
            'customer' => $payment->rental->customer_snapshot['name'],
            'kind' => $payment->kind, 'kind_label' => self::KIND_LABELS[$payment->kind] ?? $payment->kind,
            'method_name' => $payment->payment_method_snapshot['name'] ?? 'Metode tidak tercatat',
            'amount' => $payment->amount, 'imported' => $payment->imported,
            'occurred_at' => $payment->created_at->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'),
        ];
    }
}
