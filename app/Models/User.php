<?php

namespace App\Models;

use Illuminate\Contracts\Session\Session;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property string|null $avatar
 * @property array<int, string> $roles
 * @property bool $active
 * @property int $session_version
 * @property string|null $two_factor_secret
 * @property Carbon|null $two_factor_confirmed_at
 * @property Carbon|null $email_code_confirmed_at
 */
final class User extends Authenticatable
{
    use TwoFactorAuthenticatable;

    public const ROLES = ['editor', 'publisher', 'identity'];

    public const AVATARS = [
        'capivara' => 'Capivara',
        'raposa' => 'Raposa',
        'pinguim' => 'Pinguim',
        'sapo' => 'Sapo',
        'robo' => 'Robô',
        'gato' => 'Gato',
        'axolote' => 'Axolote',
        'astronauta' => 'Astronauta',
        'jardineira' => 'Jardineira',
        'samambaia' => 'Samambaia',
        'gatuno' => 'Gatuno',
        'montanhista' => 'Montanhista',
        'partitura' => 'Partitura',
    ];

    protected $fillable = ['name', 'email', 'password', 'avatar', 'roles', 'active', 'session_version'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed', 'roles' => 'array', 'active' => 'boolean',
            'session_version' => 'integer', 'two_factor_confirmed_at' => 'datetime', 'email_code_confirmed_at' => 'datetime',
        ];
    }

    public function usesEmailCode(): bool
    {
        return $this->email_code_confirmed_at !== null && ! $this->hasEnabledTwoFactorAuthentication();
    }

    public function requiresEmailCodeAtLogin(): bool
    {
        return config('cine.email_code_login_required') && $this->usesEmailCode();
    }

    public function requiresSecondFactorAtLogin(): bool
    {
        return $this->hasEnabledTwoFactorAuthentication() || $this->requiresEmailCodeAtLogin();
    }

    public function hasConfirmedSecondFactor(): bool
    {
        return $this->hasEnabledTwoFactorAuthentication() || $this->email_code_confirmed_at !== null;
    }

    public function hasVerifiedSecondFactorSession(Session $session): bool
    {
        return $this->hasConfirmedSecondFactor()
            && $session->get('identity.version') === $this->session_version
            && $session->get('identity.mfa') === [$this->id, $this->session_version];
    }
}
