<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Rental;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/** Internal stock operations for the rental transaction. */
class RentalStockService
{
    public function lockAvailable(array $items): Collection
    {
        $this->requireTransaction();
        $products = Product::query()->whereIn('ulid', array_column($items, 'product_ulid'))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('ulid');
        foreach ($items as $item) {
            $product = $products->get($item['product_ulid']);
            if (! $product || ! $product->is_active) {
                throw ValidationException::withMessages(['items' => 'Barang tidak ditemukan atau sudah nonaktif.']);
            }
            if ($product->available_quantity < $item['quantity']) {
                throw ValidationException::withMessages(['items' => "Stok {$product->name} tidak mencukupi."]);
            }
        }
        return $products;
    }

    public function allocate(Rental $rental, User $actor, array $lines, Collection $products): void
    {
        $this->requireTransaction();
        foreach ($lines as $line) {
            $product = $products->get($line['product_snapshot']['ulid']);
            if (! $product || ! $product->is_active || $line['quantity'] < 1 || $product->available_quantity < $line['quantity']) {
                throw ValidationException::withMessages(['items' => 'Stok barang tidak lagi mencukupi.']);
            }
            $before = $this->snapshot($product);
            $product->forceFill(['rented_quantity' => $product->rented_quantity + $line['quantity']])->save();
            $product->histories()->create([
                'rental_id' => $rental->id, 'actor_id' => $actor->id,
                'actor_snapshot' => $actor->only(['ulid', 'name', 'username']),
                'action' => 'rental_allocated', 'before' => $before, 'after' => $this->snapshot($product),
                'reason' => 'Alokasi stok transaksi #'.$rental->ulid,
            ]);
        }
    }

    private function snapshot(Product $product): array
    {
        return $product->only(['ulid', 'name', 'rental_price', 'total_quantity', 'rented_quantity', 'is_active']);
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Rental stock operation requires a database transaction.');
        }
    }
}
