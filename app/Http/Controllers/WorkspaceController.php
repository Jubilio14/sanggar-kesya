<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceController extends Controller
{
    public function entry(Request $request): RedirectResponse
    {
        return to_route($request->user()?->defaultWorkspaceRoute() ?? 'login');
    }

    public function admin(): Response
    {
        return Inertia::render('admin/Dashboard');
    }

    public function pos(): Response
    {
        return Inertia::render('pos/Dashboard', ['today' => now('Asia/Jakarta')->toDateString()]);
    }
}
