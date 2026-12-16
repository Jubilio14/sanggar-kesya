<?php

namespace App\Support;

final class RentalManagementData
{
    public static function rules(bool $cancel): array
    {
        $base = ['revision' => ['required', 'integer', 'min:1'], 'reason' => ['required', 'string', 'max:500'], 'stock_confirmed' => ['required', 'accepted']];
        if ($cancel) {
            return [...$base, 'refund_confirmed' => ['required', 'boolean']];
        }
        return [...$base, ...array_intersect_key(RentalData::rules(), array_flip(['pickup_date', 'due_date', 'items', 'items.*', 'items.*.product_ulid', 'items.*.quantity', 'discount', 'discount_reason', 'notes'])),
            'discount' => ['required', 'integer', 'between:0,1000000000000'],
        ];
    }

    public static function normalize(array $input): array
    {
        $input = RentalData::normalize($input);
        if (is_string($input['reason'] ?? null)) {
            $input['reason'] = trim($input['reason']);
        }
        return $input;
    }
}
