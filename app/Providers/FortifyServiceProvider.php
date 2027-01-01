<?php

namespace App\Providers;

use App\Actions\Auth\AttemptActiveUser;
use App\Models\User;
use App\Services\SessionActivityService;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use App\Support\RequestRateLimits;
use App\Http\Responses\WorkspaceLoginResponse;
use App\Http\Responses\WorkspaceLogoutResponse;
use Laravel\Fortify\Contracts\LogoutResponse;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;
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

        // Fortify clears the guard before LogoutResponse; capture only an explicit web logout.
        Event::listen(Logout::class, function (Logout $event): void {
            if ($event->guard === 'web' && $event->user instanceof User && request()->routeIs('logout')) {
                try {
                    app(SessionActivityService::class)->record($event->user, 'logout');
                } catch (\Throwable $error) {
                    // Do not prevent a user from ending a session during a logging failure.
                    report($error);
                }
            }
        });

        RequestRateLimits::register();
    }
}
