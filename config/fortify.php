<?php

use App\Http\Middleware\ActiveAccount;
use Laravel\Fortify\Features;

return [
    'guard' => 'web',
    'passwords' => 'users',
    'username' => 'email',
    'email' => 'email',
    'lowercase_usernames' => true,
    'home' => '/admin',
    'prefix' => '',
    'domain' => null,
    'middleware' => ['web', ActiveAccount::class],
    'auth_middleware' => 'auth',
    'limiters' => ['login' => 'login', 'two-factor' => 'two-factor'],
    'views' => true,
    'features' => [Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true])],
];
