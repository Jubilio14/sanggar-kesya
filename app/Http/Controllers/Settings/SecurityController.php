<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use App\Services\UserAccountService;
use App\Support\SessionLifecycle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class SecurityController extends Controller
{
    /**
     * Show the user's security settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Security', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'strictPasswordPolicy' => app()->isProduction(),
            'passwordChanged' => (bool) $request->session()->pull('settings.password_changed', false),
        ]);
    }

    /**
     * Update the user's password.
     */
    public function update(PasswordUpdateRequest $request, UserAccountService $accounts): HttpResponse
    {
        try {
            $user = $accounts->changePassword($request->user(), $request->validated('current_password'), $request->validated('password'), $request->session()->getId());
        } catch (ValidationException $exception) {
            // The account service revalidates credentials under a database lock.
            // Its errors must also reach the password form, not the previous page.
            throw $exception->redirectTo(route('security.edit'));
        }

        Auth::guard('web')->setUser($user);
        $request->session()->regenerate(true);
        SessionLifecycle::start($request->session(), $user);
        Inertia::clearHistory();

        // A full navigation refreshes the session marker. Retain a one-time visible
        // confirmation even when the original Inertia form is unmounted.
        $request->session()->flash('settings.password_changed', true);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Password berhasil diubah.']);

        return $request->header('X-Inertia') ? Inertia::location(route('security.edit')) : to_route('security.edit');
    }
}
