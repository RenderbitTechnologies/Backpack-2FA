<?php

namespace Renderbit\Backpack2fa\Listeners;

use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;

class ConfirmTwoFactorSetup
{
    /**
     * An accepted code proves that 2FA is in use, so it can no longer be cancelled.
     */
    public function handle(ValidTwoFactorAuthenticationCodeProvided $event): void
    {
        if (!$event->user->two_factor_confirmed_at) {
            $event->user->forceFill(['two_factor_confirmed_at' => now()])->save();
        }
    }
}
