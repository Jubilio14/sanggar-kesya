<?php

namespace App\Support;

final class AuditReason
{
    public static function normalize(array $data): array
    {
        if (is_string($data['reason'] ?? null)) {
            $reason = trim($data['reason']);
            $data['reason'] = $reason === '' ? null : $reason;
        }
        return $data;
    }
}
