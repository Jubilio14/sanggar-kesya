<?php

use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureSuperadmin;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ProtectWebResponses;
use App\Http\Middleware\RequireCsrfToken;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['superadmin' => EnsureSuperadmin::class]);
        $middleware->append(ProtectWebResponses::class);
        $middleware->prependToPriorityList(ThrottleRequests::class, EnsureActiveUser::class);
        $middleware->prependToPriorityList(ThrottleRequests::class, EnsureSuperadmin::class);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(replace: [PreventRequestForgery::class => RequireCsrfToken::class], append: [
            EnsureActiveUser::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Also protect errors rendered outside the route middleware pipeline.
        $exceptions->respond(fn (Response $response) => ProtectWebResponses::protect($response));
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
