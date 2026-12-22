<?php

namespace Renderbit\Backpack2fa\Actions;

use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Http\Responses\FailedTwoFactorLoginResponse as FortifyResponse;

class FailedTwoFactorLoginResponse extends FortifyResponse
{
    public function toResponse($request)
    {
        // Fortify redirects an AJAX request that accepts any type.
        if ($request->expectsJson()) {
            throw ValidationException::withMessages($request->filled('recovery_code')
                ? ['recovery_code' => __('The provided two factor recovery code was invalid.')]
                : ['code' => __('The provided two factor authentication code was invalid.')]);
        }

        return parent::toResponse($request);
    }
}
