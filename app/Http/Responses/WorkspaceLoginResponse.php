<?php

namespace App\Http\Responses;

use App\Support\SessionLifecycle;
use App\Services\SessionActivityService;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LoginResponse;

class WorkspaceLoginResponse implements LoginResponse
{
    public function toResponse($request)
    {
        SessionLifecycle::start($request->session(), $request->user());
        app(SessionActivityService::class)->record($request->user(), 'login');
        Inertia::clearHistory();

        if ($request->wantsJson()) {
            return response()->json(['two_factor' => false]);
        }

        // Start each browser login in its assigned workspace, not a stale intended URL.
        $request->session()->forget('url.intended');

        $target = route($request->user()->defaultWorkspaceRoute());

        return $request->header('X-Inertia') ? Inertia::location($target) : redirect($target);
    }
}
