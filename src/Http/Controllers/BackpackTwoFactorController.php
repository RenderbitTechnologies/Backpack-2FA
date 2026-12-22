<?php

namespace Renderbit\Backpack2fa\Http\Controllers;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\FailedTwoFactorLoginResponse;
use Laravel\Fortify\Contracts\TwoFactorChallengeViewResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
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

        $this->ensureTwoFactorIsOn($request);

        return parent::create($request);
    }

    public function store(TwoFactorLoginRequest $request)
    {
        $userId = $request->session()->get('login.id');

        if (!$userId) {
            return parent::store($request);
        }

        $this->ensureTwoFactorIsOn($request);

        // Many apps show the code as "123 456".
        $request->merge(['code' => preg_replace('/\s+/', '', $request->string('code')->toString())]);

        // Nothing to check, so this is not an attempt.
        if (!$request->filled('code') && !$request->filled('recovery_code')) {
            throw ValidationException::withMessages([
                'code' => __('Enter an authentication code or a recovery code.'),
            ])->redirectTo(route('two-factor.login'));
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

        $user = $request->challengedUser();

        // Older Fortify versions fail to decrypt recovery codes that are missing.
        if (!$user->two_factor_recovery_codes && $request->filled('recovery_code')) {
            if (!$request->filled('code')) {
                event(new TwoFactorAuthenticationFailed($user));

                return app(FailedTwoFactorLoginResponse::class)->toResponse($request);
            }

            $request->merge(['recovery_code' => null]);
        }

        $response = parent::store($request);

        // Fortify returns this response only for an accepted code. Being logged in
        // is no proof: a second password login keeps the pending "login.id".
        if ($response instanceof TwoFactorLoginResponse) {
            RateLimiter::clear($key);
        }

        return $response;
    }

    /**
     * 2FA can be turned off while a session waits for a code. There is no secret
     * to check a code against then, so the user has to log in again.
     */
    private function ensureTwoFactorIsOn(TwoFactorLoginRequest $request): void
    {
        if (!$request->challengedUser()->two_factor_secret) {
            $request->session()->forget(['login.id', 'login.remember']);

            throw new HttpResponseException(redirect(backpack_url('login')));
        }
    }
}
