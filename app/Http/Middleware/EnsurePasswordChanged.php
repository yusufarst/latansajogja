<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** S-03: while a password change is required, every route except sign-out leads to the change form (T-AUTH-03). */
class EnsurePasswordChanged
{
    /** Route names that stay reachable. */
    public const ALLOWED = ['password.forced.edit', 'password.forced.update', 'logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $user->must_change_password && ! $request->routeIs(...self::ALLOWED)) {
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                abort(403, __('auth.password_change_required'));
            }

            return redirect()->route('password.forced.edit');
        }

        return $next($request);
    }
}
