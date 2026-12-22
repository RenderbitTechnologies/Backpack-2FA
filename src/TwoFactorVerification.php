<?php

namespace Renderbit\Backpack2fa;

use Illuminate\Http\Request;

/** Remembers in the session which user entered a code, and for which secret. */
class TwoFactorVerification
{
    private const KEY = 'auth.two_factor_verified';

    public static function store(Request $request, $user): void
    {
        $request->session()->put(self::KEY, self::mark($user));
    }

    public static function covers(Request $request, $user): bool
    {
        return $request->session()->get(self::KEY) === self::mark($user);
    }

    public static function forget(Request $request): void
    {
        $request->session()->forget(self::KEY);
    }

    private static function mark($user): array
    {
        return [
            'user_id' => (string) $user->getAuthIdentifier(),
            'secret' => hash('sha256', (string) $user->two_factor_secret),
        ];
    }
}
