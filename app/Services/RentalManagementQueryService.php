<?php

namespace App\Services;

use App\Models\Rental;
use App\Models\RentalHistory;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class RentalManagementQueryService
{
    public function __construct(private RentalPaymentQueryService $payments, private LateFeeService $fees) {}

    public function listing(string $search, string $status): LengthAwarePaginator
    {
        $query = Rental::query();
        if ($status !== '') $query->where('status', $status);
        if ($search !== '') {
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
            $query->where(fn ($q) => $q->whereRaw("ulid LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("LOWER(JSON_UNQUOTE(JSON_EXTRACT(customer_snapshot, '$.name'))) LIKE LOWER(?) ESCAPE '!'", [$pattern])
                ->orWhereRaw("JSON_UNQUOTE(JSON_EXTRACT(customer_snapshot, '$.phone')) LIKE ? ESCAPE '!'", [$pattern]));
        }
        return $query->latest('id')->paginate(25)->withQueryString()->through(fn (Rental $rental) => $this->summary($rental));
    }

    public function detail(Rental $rental): array
    {
        // A single consistent read of the rental and its revision; writes lock the same row.
        return \Illuminate\Support\Facades\DB::transaction(function () use ($rental) {
            $rental = Rental::query()->sharedLock()->findOrFail($rental->id);
            $rental->load('items');
            $today = now('Asia/Jakarta')->toDateString();
            $quote = $rental->status === 'active' ? $this->fees->quote($rental, $today) : null;
            return [...$this->payments->detail($rental), 'rental' => [...RentalQueryService::present($rental), ...$this->summary($rental), 'revision' => (int) $rental->histories()->max('id')],
                'return_block_reason' => \App\Support\RentalReturnData::blockedReason($rental, $today) ?? ($quote['error'] ?? null),
                'late_fee_quote' => $quote,
                'histories' => $rental->histories()->latest('id')->paginate(20)->withQueryString()->through(fn (RentalHistory $h) => [
                    'id' => $h->id, 'action' => $h->action, 'actor' => $h->actor_snapshot, 'before' => $h->before, 'after' => $h->after,
                    'reason' => $h->reason, 'created_at' => $h->created_at?->toIso8601String(),
                ])];
        });
    }

    private function summary(Rental $rental): array
    {
        return [...$rental->only(['ulid', 'customer_snapshot', 'status', 'total_amount']), 'pickup_date' => $rental->pickup_date->toDateString(), 'due_date' => $rental->due_date->toDateString(), 'created_at' => $rental->created_at?->toIso8601String()];
    }
}
