<?php

namespace App\Support;

final class RentalManagementData
{
    public static function rules(bool $cancel): array
    {
        $base = [...RentalData::serverOwnedRules(), 'request_id' => ['missing'], 'customer_ulid' => ['missing'], 'pricing_mode' => ['missing'], 'revision' => ['required', 'integer', 'min:1'], 'reason' => ['nullable', 'string', 'max:500'], 'stock_confirmed' => ['required', 'accepted'], 'payment_method' => ['nullable', 'string', 'max:40']];
        if ($cancel) {
            // Reject stale clients that still ask the operator to return cash.
            return [...$base, 'payment_method' => ['missing'], 'no_refund_confirmed' => ['required', 'accepted']];
        }
        return [...$base, ...array_intersect_key(RentalData::rules(), array_flip(['pickup_date', 'due_date', 'items', 'items.*', 'items.*.product_ulid', 'items.*.quantity', 'items.*.notes', 'items.*.expected_unit_price', 'discount', 'discount_reason', 'notes'])),
            'items.*' => ['required', 'array:product_ulid,quantity,notes,item_ulid,expected_unit_price'],
            'items.*.item_ulid' => ['nullable', 'ulid', 'distinct:ignore_case'],
            'discount' => ['required', 'integer', 'between:0,1000000000000'],
            'expected_total' => ['nullable', 'integer', 'between:0,1000000000000'],
            'payment_confirmed' => ['sometimes', 'boolean'],
        ];
    }

    public static function normalize(array $input): array
    {
        $input = RentalData::normalize($input);
        return AuditReason::normalize($input);
    }
}
