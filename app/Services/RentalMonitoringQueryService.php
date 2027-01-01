<?php

namespace App\Services;

use App\Support\PageSize;
use App\Models\Rental;
use App\Models\RentalItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class RentalMonitoringQueryService
{
    public function dashboard(string $search, string $period): array
    {
        $date = now('Asia/Jakarta');
        $today = $date->toDateString();
        $tomorrow = $date->copy()->addDay()->toDateString();

        return DB::transaction(function () use ($search, $period, $today, $tomorrow) {
            $active = Rental::query()->where('status', 'active');
            $counts = (clone $active)->toBase()->selectRaw(
                'COUNT(*) AS active, COUNT(DISTINCT customer_id) AS customers, '
                .'COALESCE(SUM(due_date < ?), 0) AS overdue, '
                .'COALESCE(SUM(due_date = ?), 0) AS today, '
                .'COALESCE(SUM(due_date = ?), 0) AS tomorrow, '
                .'COALESCE(SUM(due_date > ?), 0) AS upcoming',
                [$today, $today, $tomorrow, $tomorrow]
            )->first();
            $stats = array_map('intval', (array) $counts);
            $stats['units'] = (int) RentalItem::query()->whereIn('rental_id', (clone $active)->select('id'))->sum('quantity');

            $query = (clone $active)->with(['items' => fn ($q) => $q->select('id', 'rental_id', 'product_snapshot', 'quantity', 'notes')->orderBy('id')]);
            $this->applyPeriod($query, $period, $today, $tomorrow);
            $this->applySearch($query, $search);
            $rows = $query->orderBy('due_date')->orderBy('id')->paginate(PageSize::resolve())->withQueryString()
                ->through(fn (Rental $rental) => $this->present($rental, $today, $tomorrow));

            return ['rows' => $rows, 'stats' => $stats, 'filters' => compact('search', 'period'), 'as_of_date' => $today];
        });
    }

    private function applyPeriod(Builder $query, string $period, string $today, string $tomorrow): void
    {
        match ($period) {
            'overdue' => $query->where('due_date', '<', $today),
            'today' => $query->where('due_date', $today),
            'tomorrow' => $query->where('due_date', $tomorrow),
            'upcoming' => $query->where('due_date', '>', $tomorrow),
            default => null,
        };
    }

    private function applySearch(Builder $query, string $search): void
    {
        if ($search === '') return;
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
        $query->where(fn (Builder $q) => $q->whereRaw("ulid LIKE ? ESCAPE '!'", [$pattern])
            ->when(Rental::idFromReceiptNumber($search), fn ($q, $id) => $q->orWhere('id', $id))
            ->orWhereRaw("LOWER(JSON_UNQUOTE(JSON_EXTRACT(customer_snapshot, '$.name'))) LIKE LOWER(?) ESCAPE '!'", [$pattern])
            ->orWhereRaw("JSON_UNQUOTE(JSON_EXTRACT(customer_snapshot, '$.phone')) LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("JSON_UNQUOTE(JSON_EXTRACT(customer_snapshot, '$.institution_name')) LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("JSON_UNQUOTE(JSON_EXTRACT(customer_snapshot, '$.institution_group_name')) LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("picked_up_by_name LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("returned_by_name LIKE ? ESCAPE '!'", [$pattern])
            ->orWhereHas('items', fn (Builder $items) => $items->whereRaw("LOWER(JSON_UNQUOTE(JSON_EXTRACT(product_snapshot, '$.name'))) LIKE LOWER(?) ESCAPE '!'", [$pattern])));
    }

    private function present(Rental $rental, string $today, string $tomorrow): array
    {
        $due = $rental->due_date->toDateString();
        $pickup = $rental->pickup_date->toDateString();
        $period = match (true) {
            $due < $today => 'overdue',
            $due === $today => 'today',
            $due === $tomorrow => 'tomorrow',
            default => 'upcoming',
        };
        $days = $period === 'overdue' ? (int) (new \DateTimeImmutable($due))->diff(new \DateTimeImmutable($today))->days : 0;

        return [
            'ulid' => $rental->ulid, 'receipt_number' => $rental->receiptNumber(), ...$rental->paymentState(), 'customer_snapshot' => $rental->customer_snapshot, 'picked_up_by_name' => $rental->picked_up_by_name, 'returned_by_name' => $rental->returned_by_name,
            'pickup_date' => $pickup, 'due_date' => $due, 'period' => $period,
            'late_days' => $days, 'pickup_pending' => $pickup > $today,
            'units' => (int) $rental->items->sum('quantity'),
            'items' => $rental->items->map(fn (RentalItem $item) => [
                'name' => $item->product_snapshot['name'], 'quantity' => $item->quantity, 'notes' => $item->notes,
            ])->all(),
        ];
    }
}
