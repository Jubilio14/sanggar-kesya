<?php

namespace App\Support;

class RentalSettingData
{
    public const MAX_RATE = 1000000000;

    public static function rules(): array
    {
        return [
            'late_fee_enabled' => ['required', 'boolean'],
            'late_fee_mode' => ['required', 'in:transaction,item'],
            'late_fee_rate' => ['required', 'integer', 'min:0', 'max:'.self::MAX_RATE],
            'revision' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    public static function normalize(array $data): array
    {
        if (is_string($data['reason'] ?? null)) {
            $data['reason'] = trim($data['reason']);
        }
        return $data;
    }
}
