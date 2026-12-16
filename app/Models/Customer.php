<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Customer extends Model
{
    protected $fillable = ['name', 'phone', 'address', 'notes'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $customer): void {
            $customer->ulid ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function rentals(): HasMany
    {
        return $this->hasMany(Rental::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(CustomerHistory::class);
    }
}
