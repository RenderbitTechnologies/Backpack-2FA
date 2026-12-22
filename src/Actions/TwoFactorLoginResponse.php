<?php

namespace Renderbit\Backpack2fa\Actions;

use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Renderbit\Backpack2fa\TwoFactorVerification;

class TwoFactorLoginResponse implements TwoFactorLoginResponseContract
{
    public function toResponse($request)
    {
        // Mark as verified
        TwoFactorVerification::store($request, backpack_user());
        return redirect()->intended(backpack_url('dashboard'));
    }
}
