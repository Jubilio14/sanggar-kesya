<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use App\Services\UserAccountService;
use App\Support\SessionLifecycle;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class SecurityController extends Controller
{
    /**
     * Show the user's security settings page.
     */
    public function edit(): Response
    {
        return Inertia::render('settings/Security', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    /**
     * Update the user's password.
     */
    public function update(PasswordUpdateRequest $request, UserAccountService $accounts): HttpResponse
    {
        $user = $accounts->changePassword($request->user(), $request->validated('current_password'), $request->validated('password'), $request->session()->getId());

        \Illuminate\Support\Facades\Auth::guard('web')->setUser($user);
        $request->session()->regenerate(true);
        SessionLifecycle::start($request->session(), $user);
        Inertia::clearHistory();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Password updated.')]);

        return $request->header('X-Inertia') ? Inertia::location(route('security.edit')) : back();
    }
}
