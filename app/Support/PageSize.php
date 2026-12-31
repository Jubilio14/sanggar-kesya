<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class PageSize
{
    public const OPTIONS = [10, 20, 25, 50, 100];
    public const POS_OPTIONS = [10, 25, 50];

    public static function resolve(int $default = 25, string $key = 'per_page', array $allowed = self::OPTIONS): int
    {
        $value = request()->query()[$key] ?? null;
        if (! is_string($value) && ! is_int($value)) {
            return $default;
        }

        foreach ($allowed as $size) {
            if ((string) $value === (string) $size) {
                return $size;
            }
        }

        return $default;
    }

    public static function pos(LengthAwarePaginator $page): array
    {
        return [
            'items' => $page->items(),
            'total' => $page->total(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'from' => $page->firstItem(),
            'to' => $page->lastItem(),
        ];
    }
}
