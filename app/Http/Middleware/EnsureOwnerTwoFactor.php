<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Q-15 default: the owner must have confirmed 2FA. Until then every route except sign-out and the routes that set
 * 2FA up leads to the two-step verification tab (T-AUTH-02).
 */
class EnsureOwnerTwoFactor
{
    /** Route names that stay reachable: sign-out, password confirmation and the 2FA setup steps. */
    public const ALLOWED = [
        'logout',
        'two-factor.edit',
        'two-factor.enable',
        'two-factor.confirm',
        'two-factor.qr-code',
        'two-factor.secret-key',
        'two-factor.recovery-codes',
        'two-factor.regenerate-recovery-codes',
        'password.confirm',
        'password.confirm.store',
        'password.confirmation',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // A required password change comes first (EnsurePasswordChanged).
        if ($user !== null && $user->isOwner() && ! $user->must_change_password && ! $user->hasConfirmedTwoFactor()
            && ! $request->routeIs(...self::ALLOWED)) {
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                abort(403, __('auth.two_factor_required'));
            }
            Inertia::flash('toast', ['type' => 'info', 'message' => __('auth.two_factor_required')]);

            return redirect()->route('two-factor.edit');
        }

        return $next($request);
    }
}
