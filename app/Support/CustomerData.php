<?php

namespace App\Support;

class CustomerData
{
    public static function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/[\s().-]+/', '', trim($phone)) ?? '';

        return str_starts_with($phone, '+62') ? '0'.substr($phone, 3) : $phone;
    }

    public static function normalize(array $data): array
    {
        foreach (['name', 'phone', 'address', 'notes', 'reason'] as $key) {
            if (is_string($data[$key] ?? null)) {
                $data[$key] = trim($data[$key]);
                if ($key === 'phone') {
                    $data[$key] = self::normalizePhone($data[$key]);
                }
                if (in_array($key, ['address', 'notes'], true) && $data[$key] === '') {
                    $data[$key] = null;
                }
            }
        }
        return $data;
    }

    public static function identityRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'phone' => ['required', 'string', 'regex:/\A\+?[0-9]{7,15}\z/'],
            'address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['prohibited'],
            'ulid' => ['prohibited'],
        ];
    }

    public static function statusRules(): array
    {
        return [
            'is_active' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    public static function messages(): array
    {
        return [
            'name.required' => 'Nama pelanggan wajib diisi.',
            'phone.required' => 'Nomor HP wajib diisi.',
            'phone.regex' => 'Nomor HP harus berisi 7–15 digit, dengan awalan + opsional.',
            'reason.required' => 'Alasan perubahan status wajib diisi.',
        ];
    }
}
