<?php

namespace Renderbit\Backpack2fa\Tests\Fixtures;

use Closure;

/** Stands in for the middleware that Backpack's installer puts in an app. */
class CheckIfAdmin
{
    public function handle($request, Closure $next)
    {
        return backpack_auth()->guest() ? redirect()->guest(backpack_url('login')) : $next($request);
    }
}
