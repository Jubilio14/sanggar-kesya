<?php

namespace App\Support;

use App\Models\PaymentMethod;
use Illuminate\Validation\Rule;

class PaymentMethodData
{
    public static function rules(?PaymentMethod $method = null, bool $status = false): array
    {
        $base = [
            'reason' => ['required', 'string', 'max:500'],
            'code' => ['prohibited'], 'ulid' => ['prohibited'],
            'revision' => $method ? ['required', 'integer', 'min:1'] : ['prohibited'],
        ];
        if ($status) return [...$base, 'is_active' => ['required', 'boolean'], 'name' => ['prohibited'], 'sort_order' => ['prohibited']];
        $unique = Rule::unique('payment_methods', 'name');
        if ($method) $unique->ignore($method->id);
        return [...$base, 'name' => ['required', 'string', 'max:120', $unique],
            'sort_order' => ['required', 'integer', 'between:0,9999'], 'is_active' => ['prohibited']];
    }

    public static function normalize(array $data): array
    {
        foreach (['name', 'reason'] as $key) {
            if (is_string($data[$key] ?? null)) $data[$key] = trim($data[$key]);
        }
        return $data;
    }
}
