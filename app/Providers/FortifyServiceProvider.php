<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Fortify;

/**
 * Fortify from the starter kit, trimmed to sign-in, two-factor authentication and password confirmation
 * (COMMON-STANDARD §4; docs/02-ARCHITECTURE.md §14). Registration, password reset, e-mail verification and
 * account deletion are absent.
 */
class FortifyServiceProvider extends ServiceProvider
{
    /** The rate limiter runs before the login form request validates scalar input. */
    private static function loginEmail(Request $request): string
    {
        $value = $request->input(Fortify::username());

        return is_string($value) ? Str::lower(trim($value)) : '';
    }

    public function boot(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));

        // A-AUTH-01: a wrong password and an unknown e-mail give the same message; the inactive-account message
        // only follows a correct password, so it never reveals whether an e-mail exists (T-AUTH-01).
        Fortify::authenticateUsing(function (Request $request): ?User {
            $user = User::query()
                ->whereRaw('lower(email) = ?', [self::loginEmail($request)])
                ->first();
            if (! $user || ! Hash::check((string) $request->input('password'), $user->password)) {
                return null;
            }
            if (! $user->is_active) {
                throw ValidationException::withMessages([Fortify::username() => __('auth.inactive')]);
            }

            return $user;
        });

        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(5)->by((string) $request->session()->get('login.id')));

        RateLimiter::for('login', function (Request $request) {
            $key = self::loginEmail($request).'|'.$request->ip();

            return Limit::perMinute(5)->by(hash('sha256', $key));
        });
    }
}
