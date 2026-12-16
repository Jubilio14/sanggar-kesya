<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Product extends Model
{
    protected $fillable = ['name', 'rental_price', 'total_quantity', 'is_active'];

    protected function casts(): array
    {
        return ['rental_price' => 'integer', 'total_quantity' => 'integer', 'rented_quantity' => 'integer', 'is_active' => 'boolean'];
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

    public function getAvailableQuantityAttribute(): int
    {
        return $this->total_quantity - $this->rented_quantity;
    }
}
