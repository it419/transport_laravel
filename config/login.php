<?php

return [
    /*
    | Access password in front of /login/password (CI3's adminlogin/password gate). Only a bcrypt hash is kept,
    | in .env, never the password itself. Set or change it with: php artisan login:access-password
    | Without a hash the page stays locked.
    */
    'password_access_hash' => env('PASSWORD_LOGIN_ACCESS_HASH'),

    // How long the gate stays open in a browser session once passed.
    'password_access_minutes' => 15,
];
