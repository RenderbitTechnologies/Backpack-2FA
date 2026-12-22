<?php

namespace Renderbit\Backpack2fa\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Renderbit\Backpack2fa\CurrentPassword;

/** Backpack's account forms check the current password, but do not limit wrong ones. */
class LimitAccountPasswordAttempts
{
    /** The field with the current password, by route name. */
    private const FIELDS = [
        'backpack.account.info.store' => 'current_password',
        'backpack.account.password' => 'old_password',
    ];

    public function handle(Request $request, Closure $next)
    {
        $field = self::FIELDS[$request->route()?->getName()] ?? null;
        $user = backpack_user();

        // Backpack refuses an empty password, and needs none to change a name.
        if ($field && $user && $request->filled($field)) {
            // Only counts. Backpack itself refuses a wrong password.
            CurrentPassword::check($user, $request->input($field), $field);
        }

        return $next($request);
    }
}
