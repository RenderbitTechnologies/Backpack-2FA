<?php

namespace Renderbit\Backpack2fa\Http\Controllers;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorChallengeViewResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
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

    public function store(TwoFactorLoginRequest $request)
    {
        $userId = $request->session()->get('login.id');

        if (!$userId) {
            return parent::store($request);
        }

        // Counted per user: a new session or IP address must not reset it.
        $key = "backpack-2fa:challenge:{$userId}";

        // Count first, so requests sent at the same time cannot pass the limit.
        $attempts = RateLimiter::hit($key, config('backpack-2fa.lock_minutes') * 60);

        if ($attempts > config('backpack-2fa.max_attempts')) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            throw ValidationException::withMessages([
                'code' => "Too many attempts. Please try again in {$minutes} ".str('minute')->plural($minutes).'.',
            ])->status(429)->redirectTo(route('two-factor.login'));
        }

        $response = parent::store($request);

        // Fortify returns this response only for an accepted code. Being logged in
        // is no proof: a second password login keeps the pending "login.id".
        if ($response instanceof TwoFactorLoginResponse) {
            RateLimiter::clear($key);
        }

        return $response;
    }
}
