<?php

return [

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'l5-web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'l5-users'),
    ],

    'guards' => [
        'l5-web' => [
            'driver' => 'session',
            'provider' => 'l5-users',
        ],
    ],

    'providers' => [
        'l5-users' => [
            'driver' => 'eloquent',
            'model' => App\Models\L5User::class,
        ],
    ],

    'passwords' => [
        'l5-users' => [
            'provider' => 'l5-users',
            'table' => 'l5_password_reset_tokens',
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

];
