<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class RentalItem extends Model
{
    protected $fillable = ['product_id', 'product_snapshot', 'quantity', 'unit_price', 'line_total', 'notes'];

    protected static function booted(): void
    {
        static::creating(function (self $item): void {
            $item->ulid ??= (string) Str::ulid();
        });
    }

    protected function casts(): array
    {
        return ['product_snapshot' => 'array', 'quantity' => 'integer', 'unit_price' => 'integer', 'line_total' => 'integer'];
    }

    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
