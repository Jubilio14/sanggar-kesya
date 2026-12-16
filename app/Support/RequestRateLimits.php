<?php

namespace App\Support;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;

/** Independent, shared-cache budgets, never keyed by client-supplied resource IDs. */
final class RequestRateLimits
{
    public const SCOPES = [
        'workspace' => [300, 1500],
        'session-check' => [120, 1200],
        'pos-search' => [120, 600],
        'pos-checkout' => [30, 150],
        'pos-customer-create' => [30, 150],
        'pos-return' => [30, 150],
        'pos-correction' => [20, 100],
        'report-export' => [10, 40],
        'account-admin' => [10, 50],
        'password-change' => [6, 30],
        'password-confirm' => [6, 30],
    ];

    public static function register(): void
    {
        RateLimiter::for('login', self::login(...));
        foreach (self::SCOPES as $name => [$account, $ip]) {
            RateLimiter::for($name, fn (Request $request) => self::workspace($request, $name, $account, $ip));
        }
    }

    public static function login(Request $request): array
    {
        $raw = $request->input(Fortify::username());
        // Bound key size; oversized or malformed usernames share a bucket.
        $username = is_string($raw) && strlen($raw) <= 255 ? Str::transliterate(Str::lower(trim($raw))) : '';
        $ip = (string) $request->ip();

        return [
            // Preserve the existing bucket for ordinary usernames.
            Limit::perMinute(5)->by($username.'|'.$ip),
            Limit::perMinutes(10, 20)->by('account:'.hash('sha256', $username)),
            Limit::perMinute(40)->by('ip:'.$ip),
        ];
    }

    public static function workspace(Request $request, string $scope, int $account, int $ip): array
    {
        $identity = $request->user()?->getAuthIdentifier();
        $key = $identity === null ? 'guest:'.$request->ip() : 'user:'.$identity;
        $limits = [
            Limit::perMinute($account)->by($key),
            Limit::perMinute($ip)->by('ip:'.$request->ip()),
        ];
        if ($scope === 'workspace' && ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            $limits[] = Limit::perMinute(60)->by('write:'.$key);
            $limits[] = Limit::perMinute(300)->by('write:ip:'.$request->ip());
        }

        return $limits;
    }
}
