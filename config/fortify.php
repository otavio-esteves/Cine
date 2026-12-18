<?php

use App\Http\Middleware\ActiveAccount;
use App\Http\Middleware\PendingAuthenticator;
use Laravel\Fortify\Features;

return [
    'guard' => 'web',
    'passwords' => 'users',
    'username' => 'email',
    'email' => 'email',
    'lowercase_usernames' => true,
    'home' => '/conta',
    'prefix' => '',
    'domain' => null,
    'middleware' => ['web', ActiveAccount::class, PendingAuthenticator::class],
    'auth_middleware' => 'auth',
    'limiters' => ['login' => 'login', 'two-factor' => 'two-factor'],
    'views' => true,
    'features' => [Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true])],
];
