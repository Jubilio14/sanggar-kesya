<?php

namespace App\Support;

class RentalData
{
    public static function serverOwnedRules(): array
    {
        return array_fill_keys([
            'id', 'ulid', 'receipt_number', 'rental_id', 'customer_id', 'customer_snapshot',
            'created_by', 'actor_id', 'actor_snapshot', 'request_hash',
            'payment_method_id', 'payment_method_snapshot', 'payment_delta',
            'refund_amount', 'retained_amount', 'refund_confirmed', 'no_refund_confirmed', 'paid_at', 'returned_at', 'status', 'subtotal',
            'total_amount', 'cash_change', 'paid_amount', 'balance_due', 'payment_status', 'billable_days', 'late_fee_snapshot', 'late_fee_settlement',
            'late_fee_rate', 'late_fee_enabled', 'late_fee_mode', 'daily_rate',
            'before', 'after', 'action', 'created_at', 'updated_at',
        ], ['missing']);
    }

    public static function rules(): array
    {
        return [
            'request_id' => ['required', 'uuid'],
            'customer_ulid' => ['required', 'ulid'],
            'pickup_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9999-12-31'],
            'due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:pickup_date', 'before_or_equal:9999-12-31'],
            // Accept the legacy mode only so previously committed requests can be replayed.
            'pricing_mode' => ['sometimes', 'required', 'in:fixed,daily'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*' => ['required', 'array:product_ulid,quantity,notes,expected_unit_price'],
            'items.*.product_ulid' => ['required', 'ulid'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
            'items.*.quantity' => ['required', 'integer', 'between:1,1000000'],
            'items.*.expected_unit_price' => ['sometimes', 'required', 'integer', 'between:0,1000000000'],
            'discount' => ['nullable', 'integer', 'between:0,1000000000000'],
            'discount_reason' => ['nullable', 'string', 'max:500'],
            'payment_method' => ['nullable', 'string', 'max:40'],
            'payment_mode' => ['sometimes', 'required', 'in:full,dp,unpaid'],
            'dp_amount' => ['nullable', 'integer', 'between:0,1000000000000'],
            'cash_tendered' => ['nullable', 'integer', 'between:1,1000000000000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'expected_subtotal' => ['sometimes', 'required', 'integer', 'between:0,1000000000000'],
            'expected_policy_revision' => ['sometimes', 'required', 'integer', 'min:1'],
            ...self::serverOwnedRules(),
        ];
    }

    public static function normalize(array $data): array
    {
        foreach (['request_id', 'customer_ulid', 'payment_method', 'discount_reason', 'notes'] as $key) {
            if (is_string($data[$key] ?? null)) {
                $data[$key] = trim($data[$key]);
                if ($data[$key] === '') {
                    $data[$key] = null;
                } elseif (in_array($key, ['request_id', 'payment_method'], true)) {
                    $data[$key] = strtolower($data[$key]);
                } elseif ($key === 'customer_ulid') {
                    $data[$key] = strtoupper($data[$key]);
                }
            }
        }
        if (is_array($data['items'] ?? null)) {
            foreach ($data['items'] as &$item) {
                if (! is_array($item)) continue;
                foreach (['product_ulid', 'item_ulid'] as $key) {
                    if (is_string($item[$key] ?? null)) $item[$key] = strtoupper(trim($item[$key]));
                }
                if (is_string($item['notes'] ?? null)) {
                    $item['notes'] = trim($item['notes']);
                    if ($item['notes'] === '') $item['notes'] = null;
                }
            }
            unset($item);
        }
        return $data;
    }

    public static function canonical(array $validated): array
    {
        $items = array_values(array_map(function ($item) {
            // Omit empty notes so hashes of pre-V2 idempotent requests still match.
            $line = ['product_ulid' => $item['product_ulid'], 'quantity' => (int) $item['quantity']];
            if (isset($item['notes'])) $line['notes'] = $item['notes'];
            return $line;
        }, $validated['items']));
        usort($items, fn ($a, $b) => [$a['product_ulid'], $a['notes'] ?? '', $a['quantity']] <=> [$b['product_ulid'], $b['notes'] ?? '', $b['quantity']]);
        return [
            'customer_ulid' => $validated['customer_ulid'],
            'pickup_date' => $validated['pickup_date'], 'due_date' => $validated['due_date'],
            'pricing_mode' => $validated['pricing_mode'] ?? 'daily', 'items' => $items,
            'discount' => (int) ($validated['discount'] ?? 0),
            'discount_reason' => $validated['discount_reason'] ?? null,
            'payment_method' => $validated['payment_method'] ?? null,
            'notes' => $validated['notes'] ?? null,
            ...(isset($validated['cash_tendered']) ? ['cash_tendered' => (int) $validated['cash_tendered']] : []),
            ...(($validated['payment_mode'] ?? 'full') === 'full' ? [] : [
                'payment_mode' => $validated['payment_mode'],
                'dp_amount' => (int) ($validated['dp_amount'] ?? 0),
            ]),
        ];
    }
}
