<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the user's company IDs once per request (docs/02-ARCHITECTURE.md §5): company-owned models bind only
 * inside that set (SC-04). An admin without any active company grant sees only Profil & keamanan (permissions.json).
 */
class CompanyScope
{
    /** Route names an admin without companies can still use. */
    public const WITHOUT_COMPANY = [
        'logout',
        'profile.*',
        'password.*',
        'two-factor.*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            return $next($request);
        }

        $user->forgetScope();
        $companyIds = $user->companyIds();

        if (! $user->isOwner() && $companyIds === [] && ! $request->routeIs(...self::WITHOUT_COMPANY)) {
            if ($request->isMethod('GET') && ! ($request->expectsJson() && ! $request->header('X-Inertia'))) {
                return redirect()->route('profile.edit');
            }
            abort(403);
        }

        return $next($request);
    }
}
