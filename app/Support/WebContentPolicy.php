<?php

namespace App\Support;

class WebContentPolicy
{
    public const BASELINE = "frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'";

    public static function full(string $nonce): string
    {
        return self::BASELINE."; default-src 'self'; script-src 'self' 'nonce-{$nonce}'; script-src-attr 'none'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; worker-src 'self'; manifest-src 'self'; media-src 'self'; frame-src 'none'";
    }
}
