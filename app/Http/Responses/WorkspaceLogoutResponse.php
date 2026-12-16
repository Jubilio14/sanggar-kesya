<?php

namespace App\Http\Responses;

use Inertia\Inertia;
use Laravel\Fortify\Http\Responses\LogoutResponse;

class WorkspaceLogoutResponse extends LogoutResponse
{
    public function toResponse($request)
    {
        // Fortify has already invalidated the session and regenerated the CSRF token.
        Inertia::clearHistory();

        return parent::toResponse($request);
    }
}
