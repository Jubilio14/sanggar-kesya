<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class RentalHistory extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['actor_id', 'actor_snapshot', 'action', 'before', 'after', 'reason'];

    protected function casts(): array
    {
        return ['actor_snapshot' => 'array', 'before' => 'array', 'after' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Rental history is append-only.'));
        static::deleting(fn () => throw new LogicException('Rental history is append-only.'));
    }

    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
