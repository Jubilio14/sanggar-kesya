<?php

namespace App\Http\Middleware;

use App\Support\SessionLifecycle;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            $request->session()->forget(SessionLifecycle::KEY);

            return $next($request);
        }

        $state = $request->session()->get(SessionLifecycle::KEY);
        if (! $user->is_active || ! SessionLifecycle::valid($state, $user)) {
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            Inertia::clearHistory();

            return $request->expectsJson()
                ? response()->json(['message' => 'Session expired.'], 401)
                : ($request->header('X-Inertia') ? Inertia::location(route('login')) : redirect()->route('login'));
        }

        // An old tab must never submit its UI state under a newer account's session.
        // The marker is not a credential; ordinary direct HTTP access still uses auth/CSRF.
        $context = $request->header('X-Kesya-Session-Context');
        if ($context !== null && ! hash_equals($state['context'], $context)) {
            return $request->header('X-Inertia')
                ? Inertia::location(route('home'))
                : response()->json(['message' => 'Session changed.'], 409)->header('X-Kesya-Session-Changed', '1');
        }

        if (! $request->routeIs('session.status')) {
            $request->session()->put(SessionLifecycle::KEY.'.last_activity', now()->timestamp);
        }

        return $next($request);
    }
}
