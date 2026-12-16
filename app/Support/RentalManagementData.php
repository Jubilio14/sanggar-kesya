<?php

namespace App\Support;

final class RentalManagementData
{
    public static function rules(bool $cancel): array
    {
        $base = [...RentalData::serverOwnedRules(), 'request_id' => ['missing'], 'customer_ulid' => ['missing'], 'pricing_mode' => ['missing'], 'revision' => ['required', 'integer', 'min:1'], 'reason' => ['required', 'string', 'max:500'], 'stock_confirmed' => ['required', 'accepted'], 'payment_method' => ['nullable', 'string', 'max:40']];
        if ($cancel) {
            return [...$base, 'refund_confirmed' => ['required', 'boolean']];
        }
        return [...$base, ...array_intersect_key(RentalData::rules(), array_flip(['pickup_date', 'due_date', 'items', 'items.*', 'items.*.product_ulid', 'items.*.quantity', 'discount', 'discount_reason', 'notes'])),
            'discount' => ['required', 'integer', 'between:0,1000000000000'],
            'expected_total' => ['nullable', 'integer', 'between:0,1000000000000'],
            'payment_confirmed' => ['sometimes', 'boolean'],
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
