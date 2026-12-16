<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Rental extends Model
{
    protected $fillable = ['customer_id', 'customer_snapshot', 'created_by', 'request_id', 'request_hash', 'pickup_date', 'due_date', 'pricing_mode', 'billable_days', 'status', 'subtotal', 'discount', 'discount_reason', 'total_amount', 'payment_method_id', 'payment_method_snapshot', 'paid_at', 'notes', 'late_fee_snapshot'];

    protected $hidden = ['request_id', 'request_hash'];

    protected function casts(): array
    {
        return ['late_fee_snapshot' => 'array', 'customer_snapshot' => 'array', 'payment_method_snapshot' => 'array', 'pickup_date' => 'date:Y-m-d', 'due_date' => 'date:Y-m-d', 'billable_days' => 'integer', 'subtotal' => 'integer', 'discount' => 'integer', 'total_amount' => 'integer', 'paid_at' => 'datetime', 'returned_at' => 'datetime', 'late_fee_settlement' => 'array'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $rental): void {
            $rental->ulid ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(RentalItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(RentalPayment::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(RentalHistory::class);
    }
}
