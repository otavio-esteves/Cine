<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property array<int, string> $roles
 * @property bool $active
 * @property int $session_version
 * @property string|null $two_factor_secret
 * @property Carbon|null $two_factor_confirmed_at
 */
final class User extends Authenticatable
{
    use TwoFactorAuthenticatable;

    public const ROLES = ['editor', 'reviewer', 'publisher', 'rights', 'identity'];

    protected $fillable = ['name', 'email', 'password', 'roles', 'active', 'session_version'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed', 'roles' => 'array', 'active' => 'boolean',
            'session_version' => 'integer', 'two_factor_confirmed_at' => 'datetime',
        ];
    }
}
