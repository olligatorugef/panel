<?php

return [

    'disable_password_login' => env('AUTH_DISABLE_PASSWORD_LOGIN', false),

    'lockout' => [
        'time' => 2,
        'attempts' => 3,
    ],

    'guards' => [
        'api' => [
            'driver' => 'token',
            'provider' => 'users',
        ],

        // OAuth access tokens of MCP clients (Laravel Passport). Kept apart from the
        // Sanctum API keys, which stay on their own guard.
        'mcp' => [
            'driver' => 'passport',
            'provider' => 'users',
        ],
    ],

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => 'password_resets',
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

];
