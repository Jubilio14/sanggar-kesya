<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class RentalProductService
{
    /** Lock master data for a consistent name and active-state check. Never allocate stock. */
    public function lockProducts(array $items): Collection
    {
        $products = Product::query()->whereIn('ulid', array_column($items, 'product_ulid'))
            ->orderBy('id')->sharedLock()->get()->keyBy('ulid');
        foreach ($items as $item) {
            if (! $products->has($item['product_ulid'])) {
                throw ValidationException::withMessages(['items' => 'Jenis barang tidak ditemukan.']);
            }
        }
        return $products;
    }
}
