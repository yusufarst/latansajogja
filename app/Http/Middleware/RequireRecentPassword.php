<?php

namespace App\Http\Middleware;

use App\Backup\Refusal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Password confirmation within the last N seconds (alias `password.recent:300`): stricter than the session-wide window of
 * `password.confirm`, for the key, download, upload and restore actions of S-76 (permissions.json `stricter_windows`, 5
 * minutes). Without a fresh confirmation the answer is 423 PASSWORD_CONFIRMATION in the contract's JSON shape; the page asks
 * for the password in place (Fortify's `POST /user/confirm-password`, which sets the same session key) and repeats the request.
 */
final class RequireRecentPassword
{
    public function handle(Request $request, Closure $next, int|string $seconds = 300): Response
    {
        $confirmedAt = (int) $request->session()->get('auth.password_confirmed_at', 0);
        if ($confirmedAt <= 0 || time() - $confirmedAt > (int) $seconds) {
            throw new Refusal('PASSWORD_CONFIRMATION');
        }

        return $next($request);
    }
}
