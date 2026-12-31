<?php

namespace App\Services;

use App\Models\Product;
use App\Models\User;
use App\Support\ActorAuthorization;
use App\Support\CatalogData;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class CatalogService
{
    public function saveProduct(User $actor, array $data, ?Product $target = null): Product
    {
        $stored = null;
        try {
            return DB::transaction(function () use ($actor, $data, $target, &$stored) {
                $actor = $this->authorize($actor);
                if (is_string($data['name'] ?? null)) { $data['name'] = trim($data['name']); }
                $data = Validator::make($data, CatalogData::rules())->validate();
                $product = $target ? Product::query()->lockForUpdate()->findOrFail($target->id) : new Product(['total_quantity' => 0, 'rental_price' => 0]);
                Validator::make($data, ['name' => [Rule::unique('products', 'name')->ignore($product->id)]])->validate();
                $before = $product->exists ? $this->snapshot($product) : null;
                $oldPath = $product->image_path;
                if (isset($data['image']) && ! empty($data['remove_image'])) {
                    throw ValidationException::withMessages(['image' => 'Pilih ganti foto atau hapus foto, bukan keduanya.']);
                }
                if (isset($data['image'])) {
                    // Use a generated filename on the private disk. Reuse the upload if the DB transaction retries.
                    $stored ??= $data['image']->store('catalog-images', 'local');
                    if (! $stored) {
                        throw ValidationException::withMessages(['image' => 'Foto tidak dapat disimpan. Coba lagi.']);
                    }
                    $product->image_path = $stored;
                } elseif (! empty($data['remove_image'])) {
                    $product->image_path = null;
                }
                $product->fill(array_intersect_key($data, array_flip(['name', 'is_active', 'daily_rate_override'])))->save();
                $product->refresh();
                $this->record($product, $actor, $before === null ? 'created' : 'updated', $before);
                if ($oldPath && $oldPath !== $product->image_path) {
                    DB::afterCommit(static function () use ($oldPath) {
                        try { Storage::disk('local')->delete($oldPath); } catch (Throwable $e) { report($e); }
                    });
                }
                return $product;
            }, 3);
        } catch (Throwable $e) {
            // Only discard an uploaded file that isn't referenced by a committed product.
            if ($stored) {
                try {
                    if (! Product::query()->where('image_path', $stored)->exists()) {
                        Storage::disk('local')->delete($stored);
                    }
                } catch (Throwable $cleanup) { report($cleanup); }
            }
            throw $e;
        }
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
        return [...$model->only(['ulid', 'name', 'is_active', 'daily_rate_override']), 'image_version' => $model->imageVersion()];
    }

    private function record(Product $model, User $actor, string $action, ?array $before, ?string $reason = null): void
    {
        $after = $this->snapshot($model);
        if ($before !== $after) {
            $model->histories()->create(['actor_id' => $actor->id, 'actor_snapshot' => $actor->only(['ulid', 'name', 'username']), 'action' => $action, 'before' => $before, 'after' => $after, 'reason' => $reason]);
        }
    }
}
