<?php

namespace Renderbit\Backpack2fa;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** Checks the password of a user who is logged in, and limits wrong ones. */
class CurrentPassword
{
    /**
     * Counts per user, for all forms together. Otherwise one form could be used
     * to guess the password for another.
     *
     * @throws ValidationException when the user has no attempts left
     */
    public static function check($user, mixed $password, string $field): bool
    {
        $key = "backpack-2fa:password:{$user->getAuthIdentifier()}";

        // Count first, so requests sent at the same time cannot pass the limit.
        $attempts = RateLimiter::hit($key, config('backpack-2fa.lock_minutes') * 60);

        if ($attempts > config('backpack-2fa.max_attempts')) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            throw ValidationException::withMessages([
                $field => "Too many attempts. Please try again in {$minutes} ".str('minute')->plural($minutes).'.',
            ])->status(429);
        }

        if (!is_string($password)
            || !backpack_auth()->getProvider()->validateCredentials($user, ['password' => $password])) {
            return false;
        }

        RateLimiter::clear($key);

        return true;
    }
}
