<?php

namespace App\Support;

class RentalSettingData
{
    public const MAX_RATE = 1000000000;
    public const MIN_DAILY_RATE = 1000;
    public const DAILY_RATE_STEP = 1000;

    public static function dailyRateRules(): array
    {
        return [
            'daily_rate' => ['required', 'integer', 'min:'.self::MIN_DAILY_RATE, 'max:'.self::MAX_RATE, 'multiple_of:'.self::DAILY_RATE_STEP],
            'revision' => ['required', 'integer', 'min:1'],
            'late_fee_enabled' => ['missing'],
            'late_fee_mode' => ['missing'],
            'late_fee_rate' => ['missing'],
            'reason' => ['missing'],
        ];
    }

    public static function rules(): array
    {
        return [
            'daily_rate' => ['sometimes', 'required', 'integer', 'min:'.self::MIN_DAILY_RATE, 'max:'.self::MAX_RATE, 'multiple_of:'.self::DAILY_RATE_STEP],
            'late_fee_enabled' => ['required', 'boolean'],
            'late_fee_mode' => ['required', 'in:transaction,item'],
            'late_fee_rate' => ['required', 'integer', 'min:0', 'max:'.self::MAX_RATE],
            'revision' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    public static function normalize(array $data): array
    {
        return AuditReason::normalize($data);
    }
}
