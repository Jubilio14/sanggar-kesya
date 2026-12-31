<?php

namespace App\Services;

use App\Support\PageSize;
use App\Models\Product;
use App\Models\ProductHistory;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class CatalogQueryService
{
    public function listing(string $search, string $status): LengthAwarePaginator
    {
        return Product::query()
            ->when($search !== '', fn ($q) => $q->whereRaw("name LIKE ? ESCAPE '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%']))
            ->when($status !== '', fn ($q) => $q->where('is_active', $status === 'active'))
            ->orderBy('name')->orderBy('id')->paginate(PageSize::resolve())->withQueryString()
            ->through(fn (Product $product) => $this->present($product));
    }

    public function history(Product $product): LengthAwarePaginator
    {
        return $product->histories()->with(['actor:id,name,username', 'rental:id,ulid'])
            ->latest('id')->paginate(PageSize::resolve(20))->withQueryString()->through(fn (ProductHistory $entry) => [
                'id' => $entry->id,
                'action' => $entry->action,
                'before' => $entry->before,
                'after' => $entry->after,
                'reason' => $entry->reason,
                'actor' => $entry->actor_snapshot === null
                    ? $entry->actor?->only(['name', 'username'])
                    : array_intersect_key($entry->actor_snapshot, array_flip(['name', 'username'])),
                'actor_is_historical' => $entry->actor_snapshot !== null,
                'rental_ulid' => $entry->rental?->ulid,
                'created_at' => $entry->created_at?->toIso8601String(),
            ]);
    }

    public function present(Product $product): array
    {
        return [...$product->only(['ulid', 'name', 'is_active', 'daily_rate_override']), 'image_url' => $product->imageUrl()];
    }
}
