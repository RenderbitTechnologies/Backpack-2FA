<?php

namespace Renderbit\Backpack2fa;

use Illuminate\Http\Request;

/** Applies the "required" setting to users who have not set up 2FA. */
class TwoFactorRequirement
{
    /** What such a user can still open: the setup, its start page and logout. */
    private const ALLOWED_ROUTES = [
        'admin.twofactor.index',
        'admin.twofactor.enable',
        'two-factor.setup',
        'two-factor.setup.store',
        'two-factor.setup.confirm',
        'twofactor.cancel',
        'backpack.auth.logout',
    ];

    public static function appliesTo($user): bool
    {
        $required = config('backpack-2fa.required');
        // Null for anything that does not read as a boolean, so a class name.
        $boolean = filter_var($required, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        // A class that does not exist throws here. Do not catch it: that would
        // turn the requirement off without anyone noticing.
        return $boolean ?? (bool) app($required)($user);
    }

    public static function blocks(Request $request, $user): bool
    {
        return !$user->two_factor_secret
            && !$request->routeIs(...self::ALLOWED_ROUTES)
            && self::appliesTo($user);
    }

    public static function response(Request $request)
    {
        $url = route('two-factor.setup');

        return $request->expectsJson()
            ? response()->json(['message' => 'Your account must use 2FA. Set it up to continue.', 'setup_url' => $url], 403)
            : redirect($url);
    }
}
