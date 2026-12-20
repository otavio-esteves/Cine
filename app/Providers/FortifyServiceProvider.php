<?php

namespace App\Providers;

use App\Editorial\Audit;
use App\Identity\DatabaseAuthenticator;
use App\Identity\RedirectToSecondFactor;
use App\Models\User;
use App\Policies\EditorialPolicy;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\RedirectsIfTwoFactorAuthenticatable;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;
use Laravel\Fortify\Fortify;

final class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(RedirectsIfTwoFactorAuthenticatable::class, RedirectToSecondFactor::class);
        $this->app->bind(TwoFactorAuthenticationProvider::class, DatabaseAuthenticator::class);
    }

    public function boot(): void
    {
        Fortify::loginView(fn () => view('auth.login'));
        Fortify::twoFactorChallengeView(fn () => view('auth.challenge'));
        Fortify::confirmPasswordView(fn () => view('auth.confirm'));
        Fortify::authenticateUsing(function (Request $request): ?User {
            $email = Str::lower((string) $request->input('email'));
            $user = User::query()->where('email', $email)->where('active', true)->first();

            return $user && Hash::check((string) $request->input('password'), $user->password) ? $user : null;
        });
        Gate::define('editorial', [EditorialPolicy::class, 'permits']);
        Gate::define('editorial.cover-preview', [EditorialPolicy::class, 'previewCover']);
        RateLimiter::for('login', function (Request $request): array {
            $email = $request->input('email');
            $ip = (string) $request->ip();
            $limits = [Limit::perMinute(10)->by($ip)];
            if (is_string($email) && strlen($email) <= 254) {
                $limits[] = Limit::perMinute(5)->by(Str::lower($email).'|'.$ip);
            }

            return $limits;
        });
        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(5)->by((string) $request->session()->get('login.id', $request->ip())));
        RateLimiter::for('email-code', fn (Request $request) => Limit::perMinute(10)->by((string) $request->ip()));
        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User && request()->hasSession()) {
                request()->session()->put('identity.version', $event->user->session_version);
            }
        });
        Event::listen(ValidTwoFactorAuthenticationCodeProvided::class, function (ValidTwoFactorAuthenticationCodeProvided $event): void {
            request()->session()->put('identity.mfa', [$event->user->id, $event->user->session_version]);
        });
        foreach ([RecoveryCodeReplaced::class, RecoveryCodesGenerated::class, TwoFactorAuthenticationEnabled::class,
            TwoFactorAuthenticationConfirmed::class, TwoFactorAuthenticationDisabled::class] as $event) {
            Event::listen($event, function ($change): void {
                $user = $change->user;
                if ($user instanceof User) {
                    if ($change instanceof TwoFactorAuthenticationConfirmed || $change instanceof TwoFactorAuthenticationDisabled) {
                        $fields = ['remember_token' => Str::random(60)];
                        if ($change instanceof TwoFactorAuthenticationConfirmed) {
                            $fields['email_code_confirmed_at'] = null;
                        }
                        User::query()->whereKey($user->id)->increment('session_version', 1, $fields);
                    }
                    Audit::record($user->id, 'identity.'.class_basename($change), (string) $user->id);
                }
            });
        }
    }
}
