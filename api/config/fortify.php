<?php

use Laravel\Fortify\Features;

return [
    'guard' => 'web',
    'middleware' => ['web', 'account.active', 'throttle:auth-requests'],
    'passwords' => 'users',
    'username' => 'email',
    'email' => 'email',
    'views' => false,
    'home' => '/',
    'prefix' => 'api/v1/auth',
    'domain' => null,
    'lowercase_usernames' => true,
    'limiters' => ['login' => 'login', 'two-factor' => 'two-factor', 'confirm-password' => '6,1'],
    'features' => [
        Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true]),
    ],
];
