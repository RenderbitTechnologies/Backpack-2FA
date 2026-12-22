<?php

namespace Renderbit\Backpack2fa\Http\Controllers;

use Illuminate\Http\Exceptions\HttpResponseException;
use Laravel\Fortify\Contracts\TwoFactorChallengeViewResponse;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticatedSessionController;
use Laravel\Fortify\Http\Requests\TwoFactorLoginRequest;

class BackpackTwoFactorController extends TwoFactorAuthenticatedSessionController
{
    public function __construct()
    {
        parent::__construct(backpack_auth());
    }

    public function create(TwoFactorLoginRequest $request): TwoFactorChallengeViewResponse
    {
        // Fortify redirects to its own "login" route, which the package turns off.
        if (!$request->hasChallengedUser()) {
            throw new HttpResponseException(redirect(backpack_url('login')));
        }

        return parent::create($request);
    }
}
