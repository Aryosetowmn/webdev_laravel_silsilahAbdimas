<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Shared family login credential
    |--------------------------------------------------------------------------
    |
    | This project still uses the legacy shared-password login flow. Keep the
    | credential only in the local/server environment and never add a fallback
    | value here, otherwise a fresh deployment would have a known password.
    |
    */
    'login_password' => env('FAMILY_LOGIN_PASSWORD'),
];
