<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class RentalSettingHistory extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['actor_id', 'actor_snapshot', 'action', 'before', 'after', 'reason'];

    protected function casts(): array
    {
        return ['actor_snapshot' => 'array', 'before' => 'array', 'after' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Rental setting history is append-only.'));
        static::deleting(fn () => throw new LogicException('Rental setting history is append-only.'));
    }

    public function rentalSetting(): BelongsTo
    {
        return $this->belongsTo(RentalSetting::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
