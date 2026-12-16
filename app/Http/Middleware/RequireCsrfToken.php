<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Retain Laravel token/cookie handling; never substitute origin metadata for the token. */
class RequireCsrfToken extends PreventRequestForgery
{
    public function handle($request, Closure $next)
    {
        if (! $this->isReading($request)) {
            $origin = $request->headers->get('Origin');
            $site = $request->headers->get('Sec-Fetch-Site');
            if (in_array($site, ['cross-site', 'same-site'], true)
                || ($origin !== null && $origin !== $request->getSchemeAndHttpHost())) {
                throw new HttpException(403, 'Origin request tidak diizinkan.');
            }
        }

        return parent::handle($request, $next);
    }

    protected function hasValidOrigin($request): bool
    {
        return false;
    }
}
