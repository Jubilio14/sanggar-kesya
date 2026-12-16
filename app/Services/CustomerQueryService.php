<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerHistory;
use App\Models\Rental;
use App\Support\CustomerData;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class CustomerQueryService
{
    public function listing(string $search, string $status): LengthAwarePaginator
    {
        $query = $this->search($search);
        if ($status !== '') {
            $query->where('is_active', $status === 'active');
        }
        return $query->orderBy('name')->orderBy('id')->paginate(20)->withQueryString()
            ->through(fn (Customer $customer) => $this->present($customer));
    }

    public function posListing(string $search): array
    {
        return $this->search($search)->where('is_active', true)
            ->orderBy('name')->orderBy('id')->limit(25)->get()
            ->map(fn (Customer $customer) => $this->posPresent($customer))->all();
    }

    public function posPresent(Customer $customer): array
    {
        return $customer->only(['ulid', 'name', 'phone']);
    }

    private function search(string $search): \Illuminate\Database\Eloquent\Builder
    {
        $query = Customer::query();
        if ($search !== '') {
            $pattern = '%'.$this->escapeLike($search).'%';
            $phone = CustomerData::normalizePhone($search);
            $query->where(function ($q) use ($pattern, $phone) {
                $q->whereRaw("name LIKE ? ESCAPE '!'", [$pattern]);
                if (preg_match('/\A\+?[0-9]+\z/', $phone)) {
                    $q->orWhereRaw("phone LIKE ? ESCAPE '!'", ['%'.$this->escapeLike($phone).'%']);
                }
            });
        }
        return $query;
    }

    public function present(Customer $customer): array
    {
        return $customer->only(['ulid', 'name', 'phone', 'address', 'notes', 'is_active']);
    }

    public function history(Customer $customer): LengthAwarePaginator
    {
        return $customer->histories()->latest('id')->paginate(20, ['*'], 'history_page')->withQueryString()->through(fn (CustomerHistory $entry) => [
            'id' => $entry->id,
            'action' => $entry->action,
            'before' => $entry->before,
            'after' => $entry->after,
            'reason' => $entry->reason,
            'actor' => array_intersect_key($entry->actor_snapshot, array_flip(['name', 'username'])),
            'created_at' => $entry->created_at?->toIso8601String(),
        ]);
    }

    public function rentals(Customer $customer): LengthAwarePaginator
    {
        return $customer->rentals()->latest('id')->paginate(20, ['*'], 'rental_page')
            ->withQueryString()->through(fn (Rental $rental) => [
                ...$rental->only(['ulid', 'customer_snapshot', 'status', 'total_amount']),
                'pickup_date' => $rental->pickup_date->toDateString(),
                'due_date' => $rental->due_date->toDateString(),
                'created_at' => $rental->created_at?->toIso8601String(),
            ]);
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }
}
