<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Customer extends Model
{
    protected $fillable = ['name', 'phone', 'address', 'notes', 'institution_id', 'institution_group_id'];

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

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function institutionGroup(): BelongsTo
    {
        return $this->belongsTo(InstitutionGroup::class);
    }

    public function affiliation(): array
    {
        return [
            'institution_ulid' => $this->institution?->ulid,
            'institution_name' => $this->institution?->name,
            'institution_group_ulid' => $this->institutionGroup?->ulid,
            'institution_group_name' => $this->institutionGroup?->name,
        ];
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
