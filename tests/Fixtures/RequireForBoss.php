<?php

namespace Renderbit\Backpack2fa\Tests\Fixtures;

/** Stands in for a class that an app names in the "required" setting. */
class RequireForBoss
{
    public function __invoke($user): bool
    {
        return $user->email === 'boss@example.com';
    }
}
