<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Rental extends Model
{
    protected $fillable = ['customer_id', 'customer_snapshot', 'created_by', 'request_id', 'request_hash', 'pickup_date', 'due_date', 'pricing_mode', 'billable_days', 'status', 'subtotal', 'discount', 'discount_reason', 'total_amount', 'paid_amount', 'payment_method_id', 'payment_method_snapshot', 'paid_at', 'notes', 'late_fee_snapshot', 'daily_rate', 'picked_up_by_name', 'returned_by_name'];

    protected $hidden = ['request_id', 'request_hash'];

    protected function casts(): array
    {
        return ['daily_rate' => 'integer', 'late_fee_snapshot' => 'array', 'customer_snapshot' => 'array', 'payment_method_snapshot' => 'array', 'pickup_date' => 'date:Y-m-d', 'due_date' => 'date:Y-m-d', 'billable_days' => 'integer', 'subtotal' => 'integer', 'discount' => 'integer', 'total_amount' => 'integer', 'paid_amount' => 'integer', 'paid_at' => 'datetime', 'returned_at' => 'datetime', 'late_fee_settlement' => 'array'];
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

    /** Stable, human-readable reference derived from the existing unique primary key. */
    public function receiptNumber(): string
    {
        return 'SK-'.str_pad((string) $this->getKey(), 6, '0', STR_PAD_LEFT);
    }

    /** Match a complete receipt number without truncating or overflowing its numeric ID. */
    public static function idFromReceiptNumber(string $search): ?int
    {
        if (! preg_match('/\A#?SK-([0-9]+)\z/i', trim($search), $parts)) return null;
        $digits = ltrim($parts[1], '0');
        $id = (int) $digits;
        return $id > 0 && (string) $id === $digits ? $id : null;
    }

    public function paymentState(): array
    {
        $paid = (int) $this->paid_amount;
        return [
            'paid_amount' => $paid,
            'balance_due' => $this->status === 'cancelled' ? 0 : max(0, $this->total_amount - $paid),
            'payment_status' => match (true) {
                $this->status === 'cancelled' => 'cancelled',
                $paid >= $this->total_amount => 'paid',
                $paid > 0 => 'partial',
                default => 'unpaid',
            },
        ];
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
