<?php

namespace Renderbit\Backpack2fa\Listeners;

use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;

class ConfirmTwoFactorSetup
{
    /**
     * Accounts set up before 1.5 may have no confirmation date. An accepted
     * code proves that their 2FA is in use.
     */
    public function handle(ValidTwoFactorAuthenticationCodeProvided $event): void
    {
        if (!$event->user->two_factor_confirmed_at) {
            $event->user->forceFill(['two_factor_confirmed_at' => now()])->save();
        }
    }
}
