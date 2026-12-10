<?php

namespace App\Http\Middleware;

use App\Backup\Recoveries;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Maintenance while a recovery holds the application (docs/10 §9 step 6). The state is a file on the backups volume, so it
 * can be read when the database is being replaced; nothing here touches the database. Allowed: the health endpoints, sign-in,
 * sign-out, password confirmation and the owner's reads of S-76 (the page and its partial reloads); everything else answers
 * 503 MAINTENANCE. The scheduler is stopped by the same file (routes/console.php), so no job starts either.
 */
final class RecoveryMaintenance
{
    private const OPEN_PATHS = ['up', 'version', 'login', 'logout', 'two-factor-challenge', 'user/confirm-password', 'user/confirmed-password-status', 'confirm-password', 'account/password/new'];

    public function handle(Request $request, Closure $next): Response
    {
        if (Recoveries::maintenance() === null || $this->allowed($request)) {
            return $next($request);
        }
        $message = (string) __('actions.errors.MAINTENANCE');
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return new JsonResponse(['error' => ['code' => 'MAINTENANCE', 'message' => $message]], 503, ['Retry-After' => '60', 'Cache-Control' => 'no-store']);
        }

        return new Response(
            view('errors.page', ['status' => 503, 'title' => 'Sedang dipulihkan', 'message' => $message, 'reference' => RequestId::current() ?? '-', 'signedIn' => false])->render(),
            503,
            ['Content-Type' => 'text/html; charset=UTF-8', 'Retry-After' => '60', 'Cache-Control' => 'no-store'],
        );
    }

    private function allowed(Request $request): bool
    {
        $path = trim($request->path(), '/');
        if (in_array($path, self::OPEN_PATHS, true)) {
            return true;
        }

        return $request->isMethodSafe() && ($path === 'settings/backups' || str_starts_with($path, 'build/'));
    }
}
