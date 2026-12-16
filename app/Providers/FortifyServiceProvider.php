<?php

namespace App\Providers;

use App\Actions\Auth\AttemptActiveUser;
use App\Http\Responses\WorkspaceLoginResponse;
use App\Http\Responses\WorkspaceLogoutResponse;
use Laravel\Fortify\Contracts\LogoutResponse;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Fortify\Actions\CanonicalizeUsername;
use Laravel\Fortify\Actions\EnsureLoginIsNotThrottled;
use Laravel\Fortify\Actions\PrepareAuthenticatedSession;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(LoginResponse::class, WorkspaceLoginResponse::class);
        $this->app->singleton(LogoutResponse::class, WorkspaceLogoutResponse::class);
    }

    public function boot(): void
    {
        Fortify::authenticateThrough(fn () => array_filter([
            config('fortify.limiters.login') ? null : EnsureLoginIsNotThrottled::class,
            config('fortify.lowercase_usernames') ? CanonicalizeUsername::class : null,
            AttemptActiveUser::class,
            PrepareAuthenticatedSession::class,
        ]));

        Fortify::loginView(function (Request $request) {
            // Also rotate history after expiry or an invalidated session, not only explicit logout.
            Inertia::clearHistory();

            return Inertia::render('auth/Login', [
                'status' => $request->session()->get('status'),
            ]);
        });

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));

        RateLimiter::for('login', function (Request $request) {
            $username = $request->input(Fortify::username());
            $username = is_string($username) ? Str::lower($username) : '';
            $throttleKey = Str::transliterate($username.'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });
    }
}
