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

    /*
    |--------------------------------------------------------------------------
    | Private development seed
    |--------------------------------------------------------------------------
    |
    | The importer code is tracked, but the real family payload must stay in
    | private-data/ and outside Git. This switch is intentionally opt-in.
    |
    */
    'private_seed' => [
        'enabled' => env('FAMILY_PRIVATE_SEED_ENABLED', false),
        'path' => env('FAMILY_PRIVATE_SEED_PATH', 'private-data/family-tree.json'),
    ],
];
