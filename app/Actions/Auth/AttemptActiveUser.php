<?php

namespace App\Actions\Auth;

use Laravel\Fortify\Actions\AttemptToAuthenticate;
use Laravel\Fortify\Fortify;

class AttemptActiveUser extends AttemptToAuthenticate
{
    public function handle($request, $next)
    {
        if ($this->guard->attempt([
            ...$request->only(Fortify::username(), 'password'),
            'is_active' => true,
        ], $request->boolean('remember'))) {
            return $next($request);
        }

        $this->throwFailedAuthenticationException($request);
    }
}
