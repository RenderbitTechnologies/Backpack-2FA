<?php

return [
    // You can override the user model if not using the default
    'user_model' => \App\Models\User::class,

    // After this many wrong codes, the user cannot try again until the lock
    // ends. The count is kept in the default cache store, which all servers
    // must share.
    'max_attempts' => 5,
    'lock_minutes' => 15,
];
