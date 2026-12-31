<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** Read-only reconciliation. Run during a maintenance window for a stable snapshot. */
final class BusinessIntegrityQueryService
{
    public function discrepancies(): array
    {
        $items = DB::table('rental_items')->groupBy('rental_id')
            ->selectRaw('rental_id, SUM(line_total) AS subtotal');
        $payments = DB::table('rental_payments')->groupBy('rental_id')
            ->selectRaw("rental_id, SUM(CASE WHEN kind = 'late_fee' THEN 0 ELSE amount END) AS rental_net, SUM(CASE WHEN kind = 'late_fee' THEN amount ELSE 0 END) AS fee_net");

        $cancellations = DB::table('rental_histories')->where('action', 'cancelled')->groupBy('rental_id')
            ->selectRaw('rental_id, MAX(id) AS history_id');
        $noRefund = "COALESCE(JSON_TYPE(JSON_EXTRACT(h.`after`, '$.no_refund_confirmed')) = 'BOOLEAN' AND JSON_UNQUOTE(JSON_EXTRACT(h.`after`, '$.no_refund_confirmed')) = 'true', 0)";
        $retainedAmount = "CASE WHEN JSON_TYPE(JSON_EXTRACT(h.`after`, '$.retained_amount')) = 'INTEGER' THEN CAST(JSON_UNQUOTE(JSON_EXTRACT(h.`after`, '$.retained_amount')) AS SIGNED) ELSE -1 END";

        return [
            'rental_line_pricing' => DB::table('rental_items as i')->join('rentals as r', 'r.id', '=', 'i.rental_id')
                ->whereRaw("i.line_total <> i.quantity * i.unit_price * CASE WHEN r.pricing_mode = 'daily' THEN r.billable_days ELSE 1 END OR (r.daily_rate IS NOT NULL AND i.unit_price <> r.daily_rate)")->count(),
            'rental_item_totals' => DB::table('rentals as r')->leftJoinSub($items, 'i', 'i.rental_id', '=', 'r.id')
                ->where(fn ($q) => $q->whereNull('i.rental_id')->orWhereColumn('r.subtotal', '<>', 'i.subtotal'))->count(),
            'payment_balances' => DB::table('rentals as r')->leftJoinSub($payments, 'p', 'p.rental_id', '=', 'r.id')
                ->leftJoinSub($cancellations, 'c', 'c.rental_id', '=', 'r.id')
                ->leftJoin('rental_histories as h', 'h.id', '=', 'c.history_id')
                ->whereRaw("COALESCE(p.rental_net, 0) <> r.paid_amount OR r.paid_amount > r.total_amount OR (r.status = 'completed' AND r.paid_amount <> r.total_amount) OR (r.status = 'cancelled' AND NOT ($noRefund) AND r.paid_amount <> 0)
                    OR COALESCE(p.fee_net, 0) <> COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(r.late_fee_settlement, '$.paid')) AS SIGNED), 0)
                    OR (r.status = 'cancelled' AND (h.id IS NULL OR (($noRefund) AND ($retainedAmount) <> r.paid_amount)))")->count(),
            'payment_history_identity' => DB::table('rental_payments as p')->leftJoin('rental_histories as h', 'h.id', '=', 'p.rental_history_id')
                ->where(fn ($q) => $q->whereNull('h.id')->orWhereColumn('h.rental_id', '<>', 'p.rental_id')->orWhereColumn('h.actor_id', '<>', 'p.actor_id'))->count(),
            'rental_without_history' => DB::table('rentals as r')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('rental_histories as h')->whereColumn('h.rental_id', 'r.id')->where('h.action', 'created'))->count(),
        ];
    }
}
