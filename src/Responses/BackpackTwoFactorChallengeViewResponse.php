<?php

namespace Renderbit\Backpack2fa\Responses;

use Laravel\Fortify\Contracts\TwoFactorChallengeViewResponse as TwoFactorChallengeViewResponseContract;

class BackpackTwoFactorChallengeViewResponse implements TwoFactorChallengeViewResponseContract
{
    public function toResponse($request)
    {
        return response()->view('backpack-2fa::auth.two-factor-challenge', [
            // Views published before 1.5 still read these.
            'qrCode' => null,
            'user_id' => null,
        ]);
    }
}
