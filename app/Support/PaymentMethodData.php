<?php

namespace App\Support;

use App\Models\PaymentMethod;
use Illuminate\Validation\Rule;

class PaymentMethodData
{
    public const MAX_POSITION = 9999;

    public static function rules(?PaymentMethod $method = null, bool $status = false): array
    {
        $base = [
            'reason' => ['nullable', 'string', 'max:500'],
            'code' => ['prohibited'], 'ulid' => ['prohibited'],
            'revision' => $method ? ['required', 'integer', 'min:1'] : ['prohibited'],
        ];
        if ($status) return [...$base, 'is_active' => ['required', 'boolean'], 'name' => ['prohibited'], 'sort_order' => ['prohibited']];
        $unique = Rule::unique('payment_methods', 'name');
        if ($method) $unique->ignore($method->id);
        return [...$base, 'name' => ['required', 'string', 'max:120', $unique],
            'sort_order' => [...($method ? ['required'] : ['sometimes', 'required']), 'integer', 'between:1,'.self::MAX_POSITION], 'is_active' => ['prohibited']];
    }

    public static function normalize(array $data): array
    {
        foreach (['name', 'reason'] as $key) {
            if (is_string($data[$key] ?? null)) $data[$key] = trim($data[$key]);
        }
        return AuditReason::normalize($data);
    }
}
