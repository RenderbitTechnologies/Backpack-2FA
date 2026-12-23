<?php

namespace Renderbit\Backpack2fa\Actions;

use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Http\Responses\FailedTwoFactorLoginResponse as FortifyResponse;
use Renderbit\Backpack2fa\Text;

class FailedTwoFactorLoginResponse extends FortifyResponse
{
    /** Like Fortify's own response, but with the text of this package. */
    public function toResponse($request)
    {
        $errors = $request->filled('recovery_code')
            ? ['recovery_code' => Text::get('errors.invalid_recovery_code')]
            : ['code' => Text::get('errors.invalid_code')];

        // Fortify redirects an AJAX request that accepts any type.
        if ($request->expectsJson()) {
            throw ValidationException::withMessages($errors);
        }

        return redirect()->route('two-factor.login')->withErrors($errors);
    }
}
