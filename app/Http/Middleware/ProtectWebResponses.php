<?php

namespace App\Http\Middleware;

use Closure;
use App\Support\WebContentPolicy;
use Illuminate\Support\Facades\Vite;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Dynamic application responses must not be reused by browser or shared caches. */
class ProtectWebResponses
{
    public function handle(Request $request, Closure $next): Response
    {
        // Generate before Blade renders @vite and the authorized inline bootstrap.
        $nonce = Vite::useCspNonce();
        return self::protect($next($request), $nonce);
    }

    public static function protect(Response $response, ?string $nonce = null): Response
    {
        // The exception renderer can call this outside the normal middleware pipeline.
        $nonce ??= Vite::cspNonce() ?? Vite::useCspNonce();
        if (app()->environment('local') && Vite::isRunningHot()) {
            // HMR requires a separate origin and runtime-injected styles. Keep the baseline enforced.
            $response->headers->set('Content-Security-Policy', WebContentPolicy::BASELINE);
            $response->headers->set('Content-Security-Policy-Report-Only', WebContentPolicy::full($nonce));
        } else {
            $response->headers->set('Content-Security-Policy', WebContentPolicy::full($nonce));
        }

        $response->headers->set('Cache-Control', 'private, no-store, max-age=0, must-revalidate');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', 'Thu, 01 Jan 1970 00:00:00 GMT');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->headers->remove('X-Powered-By');

        return $response;
    }
}
