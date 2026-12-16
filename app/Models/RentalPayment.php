<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use LogicException;

class RentalPayment extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['rental_history_id', 'actor_id', 'actor_snapshot', 'payment_method_id', 'payment_method_snapshot', 'kind', 'amount', 'reason'];

    protected function casts(): array
    {
        return ['actor_snapshot' => 'array', 'payment_method_snapshot' => 'array', 'amount' => 'integer', 'imported' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $payment): void {
            $payment->ulid ??= (string) Str::ulid();
        });
        static::updating(fn () => throw new LogicException('Rental payment ledger is append-only.'));
        static::deleting(fn () => throw new LogicException('Rental payment ledger is append-only.'));
    }

    public function rental(): BelongsTo { return $this->belongsTo(Rental::class); }
    public function history(): BelongsTo { return $this->belongsTo(RentalHistory::class, 'rental_history_id'); }
}
