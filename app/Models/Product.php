<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Product extends Model
{
    protected $fillable = ['name', 'rental_price', 'total_quantity', 'is_active', 'daily_rate_override', 'image_path'];

    protected $hidden = ['image_path'];

    protected function casts(): array
    {
        return ['rental_price' => 'integer', 'daily_rate_override' => 'integer', 'total_quantity' => 'integer', 'rented_quantity' => 'integer', 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            $model->ulid ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function histories(): HasMany
    {
        return $this->hasMany(ProductHistory::class);
    }

    public function imageVersion(): ?string
    {
        return $this->image_path ? substr(hash('sha256', $this->image_path), 0, 16) : null;
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? route('pos.products.image', ['product' => $this->ulid, 'v' => $this->imageVersion()], false) : null;
    }

    public function getAvailableQuantityAttribute(): int
    {
        return $this->total_quantity - $this->rented_quantity;
    }
}
