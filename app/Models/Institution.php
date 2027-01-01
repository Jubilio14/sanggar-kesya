<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Institution extends Model
{
    protected $fillable = ['name', 'is_active'];
    protected $attributes = ['is_active' => true];
    protected function casts(): array { return ['is_active' => 'boolean']; }
    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->ulid ??= (string) Str::ulid());
    }
    public function getRouteKeyName(): string { return 'ulid'; }
    public function groups(): HasMany { return $this->hasMany(InstitutionGroup::class); }
}
