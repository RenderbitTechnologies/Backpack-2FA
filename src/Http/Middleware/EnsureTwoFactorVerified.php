<?php

namespace Renderbit\Backpack2fa\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Renderbit\Backpack2fa\TwoFactorRequirement;
use Renderbit\Backpack2fa\TwoFactorVerification;

class EnsureTwoFactorVerified
{
    public function handle(Request $request, Closure $next)
    {
        $guard = backpack_auth();
        $user = $guard->user();

        if (!$user) {
            return redirect(backpack_url('login'));
        }

        if (TwoFactorRequirement::blocks($request, $user)) {
            return TwoFactorRequirement::response($request);
        }

        if (!$user->two_factor_secret || TwoFactorVerification::covers($request, $user)) {
            return $next($request);
        }

        // Only the password was checked, or the user came in through a password
        // reset or a "remember me" cookie. Turn the session into a pending
        // login, because the challenge needs a "login.id" to open.
        $request->session()->put([
            'login.id' => $user->getAuthIdentifier(),
            'login.remember' => $guard->viaRemember(),
        ]);
        $guard->logoutCurrentDevice();

        return redirect()->route('two-factor.login');
    }
}
