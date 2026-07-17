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
    | Family profile avatars
    |--------------------------------------------------------------------------
    |
    | Avatars are public profile assets, but the files remain outside Git.
    | Only the authenticated self-profile endpoint may mutate these files.
    |
    */
    'avatar' => [
        'disk' => 'public',
        'directory' => 'avatars',
        'max_kilobytes' => 5 * 1024,
        'allowed_extensions' => ['jpg', 'jpeg', 'png', 'webp'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Development seed mode
    |--------------------------------------------------------------------------
    |
    | Keep the framework default at "none" so an environment that does not
    | explicitly configure seeding never imports development or private data.
    | A fresh local clone may opt into the tracked synthetic dataset through
    | .env.example, while real family data remains outside Git.
    |
    */
    'seed_mode' => env('FAMILY_SEED_MODE', 'none'),

    'private_seed' => [
        'path' => env('FAMILY_PRIVATE_SEED_PATH', 'private-data/family-tree.json'),
    ],
];
