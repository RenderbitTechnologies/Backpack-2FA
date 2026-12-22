<?php

namespace Renderbit\Backpack2fa\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Renderbit\Backpack2fa\Listeners\RecordRememberChoice;
use Illuminate\Http\Request;
use Renderbit\Backpack2fa\Text;
use Renderbit\Backpack2fa\TwoFactorRequirement;
use Renderbit\Backpack2fa\TwoFactorVerification;

class EnsureTwoFactorVerified
{
    public function handle(Request $request, Closure $next)
    {
        $guard = backpack_auth();
        $user = $guard->user();

        if (!$user) {
            // Laravel turns this into a 401 for JSON, and a redirect for a page.
            throw new AuthenticationException(Text::get('errors.unauthenticated'), redirectTo: backpack_url('login'));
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
            'login.remember' => $request->session()->get(RecordRememberChoice::KEY, false),
        ]);
        $guard->logoutCurrentDevice();

        $challengeUrl = route('two-factor.login');

        // 423 is what Laravel's own "password.confirm" middleware returns.
        return $request->expectsJson()
            ? response()->json([
                'message' => Text::get('errors.code_required'),
                'challenge_url' => $challengeUrl,
            ], 423)
            : redirect()->guest($challengeUrl);
    }
}
