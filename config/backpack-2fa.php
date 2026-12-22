<?php

return [
    // Whether users must set up 2FA before they can use the admin panel.
    // false: nobody has to. true: everybody has to.
    // To decide per user, give the name of a class with an __invoke($user)
    // method that returns true or false, such as
    // \App\Support\RequiresTwoFactor::class. A closure does not work here,
    // because "php artisan config:cache" cannot store one.
    'required' => false,

    // After this many wrong codes, the user cannot try again until the lock
    // ends. The count is kept in the default cache store, which all servers
    // must share.
    'max_attempts' => 5,
    'lock_minutes' => 15,
];
