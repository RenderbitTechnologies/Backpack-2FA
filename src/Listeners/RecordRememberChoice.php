<?php

namespace Renderbit\Backpack2fa\Listeners;

use Illuminate\Auth\Events\Login;

class RecordRememberChoice
{
    public const KEY = 'auth.two_factor_remember';

    /**
     * EnsureTwoFactorVerified ends the login and its "remember me" cookie until
     * a code is accepted. Keep the choice, so the cookie can be set again then.
     */
    public function handle(Login $event): void
    {
        if ($event->guard === backpack_guard_name()) {
            session()->put(self::KEY, (bool) $event->remember);
        }
    }
}
