<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RentalSetting extends Model
{
    public const SINGLETON_ID = 1;

    protected $fillable = ['late_fee_enabled', 'late_fee_mode', 'late_fee_rate', 'revision', 'daily_rate'];

    protected function casts(): array
    {
        return ['late_fee_enabled' => 'boolean', 'late_fee_rate' => 'integer', 'revision' => 'integer', 'daily_rate' => 'integer'];
    }

    public function histories(): HasMany
    {
        return $this->hasMany(RentalSettingHistory::class);
    }

    public function snapshot(): array
    {
        return $this->only(['late_fee_enabled', 'late_fee_mode', 'late_fee_rate', 'revision', 'daily_rate']);
    }
}
