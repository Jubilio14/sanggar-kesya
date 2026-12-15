<?php

namespace App\Http\Responses;

use Laravel\Fortify\Contracts\LoginResponse;

class WorkspaceLoginResponse implements LoginResponse
{
    public function toResponse($request)
    {
        if ($request->wantsJson()) {
            return response()->json(['two_factor' => false]);
        }

        // Start each browser login in its assigned workspace, not a stale intended URL.
        $request->session()->forget('url.intended');

        return to_route($request->user()->defaultWorkspaceRoute());
    }
}
