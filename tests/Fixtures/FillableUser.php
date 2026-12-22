<?php

namespace Renderbit\Backpack2fa\Tests\Fixtures;

/** Like the User model of a new Laravel app, which Backpack's account form relies on. */
class FillableUser extends User
{
    protected $table = 'users';

    protected $fillable = ['name', 'email', 'password'];
}
