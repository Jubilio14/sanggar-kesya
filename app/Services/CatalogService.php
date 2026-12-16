<?php

namespace App\Services;

use App\Models\Product;
use App\Models\User;
use App\Support\ActorAuthorization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CatalogService
{
    public function saveProduct(User $actor, array $data, ?Product $target = null): Product
    {
        return DB::transaction(function () use ($actor, $data, $target) {
            $actor = $this->authorize($actor);
            if (is_string($data['name'] ?? null)) { $data['name'] = trim($data['name']); }
            $data = Validator::make($data, [
                'name' => ['required', 'string', 'max:160'],
                'rental_price' => ['required', 'integer', 'between:0,1000000000'],
                'is_active' => ['required', 'boolean'],
                'total_quantity' => $target ? ['prohibited'] : ['required', 'integer', 'between:0,1000000'],
                'rented_quantity' => ['prohibited'],
                'available_quantity' => ['prohibited'],
            ])->validate();
            $product = $target ? Product::query()->lockForUpdate()->findOrFail($target->id) : new Product(['total_quantity' => 0]);
            Validator::make($data, ['name' => [Rule::unique('products', 'name')->ignore($product->id)]])->validate();
            if (! $data['is_active'] && $product->exists && $product->rented_quantity > 0) {
                throw ValidationException::withMessages(['is_active' => 'Barang masih disewa dan belum dapat dinonaktifkan.']);
            }
            $before = $product->exists ? $this->snapshot($product) : null;
            unset($data['rented_quantity'], $data['available_quantity']);
            if ($target) {
                unset($data['total_quantity']);
            }
            $product->fill($data)->save();
            $product->refresh();
            $this->record($product, $actor, $before === null ? 'created' : 'updated', $before);
            return $product;
        }, 3);
    }

    public function adjustStock(User $actor, Product $target, int $delta, string $reason): Product
    {
        return DB::transaction(function () use ($actor, $target, $delta, $reason) {
            $actor = $this->authorize($actor);
            $reason = trim($reason);
            Validator::make(compact('delta', 'reason'), [
                'delta' => ['required', 'integer', 'between:-1000000,1000000', 'not_in:0'],
                'reason' => ['required', 'string', 'max:500'],
            ])->validate();
            $product = Product::query()->lockForUpdate()->findOrFail($target->id);
            $total = $product->total_quantity + $delta;
            if ($total < $product->rented_quantity || $total > 1000000) {
                throw ValidationException::withMessages(['delta' => 'Total stok tidak boleh kurang dari jumlah disewa atau melebihi 1.000.000.']);
            }
            $before = $this->snapshot($product);
            $product->update(['total_quantity' => $total]);
            $this->record($product, $actor, 'stock_adjusted', $before, $reason);
            return $product;
        }, 3);
    }

    private function authorize(User $actor): User
    {
        $current = ActorAuthorization::lock($actor);
        if (! $current->is_active || ! $current->is_superadmin) {
            throw new AuthorizationException;
        }

        return $current;
    }

    private function snapshot(Product $model): array
    {
        return $model->only(['ulid', 'name', 'rental_price', 'total_quantity', 'rented_quantity', 'is_active']);
    }

    private function record(Product $model, User $actor, string $action, ?array $before, ?string $reason = null): void
    {
        $after = $this->snapshot($model);
        if ($before !== $after) {
            $model->histories()->create(['actor_id' => $actor->id, 'actor_snapshot' => $actor->only(['ulid', 'name', 'username']), 'action' => $action, 'before' => $before, 'after' => $after, 'reason' => $reason]);
        }
    }
}
