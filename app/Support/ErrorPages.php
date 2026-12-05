<?php

namespace App\Support;

use App\Http\Middleware\RequestId;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Indonesian error pages for 403, 404, 419, 429, 500 and 503 with the request ID as the only detail, the reference
 * code (COMMON-STANDARD §3.3, docs/05-FLOWS.md §6). They are plain Blade pages, so they render even when the
 * front-end bundle fails. On Inertia form submissions a 419 or 429 goes back to the form, keeping the input.
 */
final class ErrorPages
{
    private const STATUSES = [403, 404, 419, 429, 500, 503];

    /** Routes whose throttling message belongs beside a field (docs/05-FLOWS.md §5.1). */
    private const FIELD_THROTTLE = ['login.store' => 'email', 'two-factor.login.store' => 'code'];

    public static function render(Response $response, Request $request): Response
    {
        $status = $response->getStatusCode();

        if (! in_array($status, self::STATUSES, true) || config('app.debug')) {
            return $response;
        }
        // JSON callers keep their JSON answer and its error code (BUSY, NUMBERING_LOCKED, …): only pages get HTML.
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return $response;
        }

        $seconds = max(1, (int) ($response->headers->get('Retry-After') ?? 60));

        if ($request->header('X-Inertia') && ! $request->isMethod('GET')) {
            if ($status === 419) {
                $redirect = $request->user() !== null ? back(303) : redirect()->guest(route('login'));

                return $redirect->with('toast', ['type' => 'error', 'message' => __('errors.419.message')]);
            }
            if ($status === 429) {
                $field = self::FIELD_THROTTLE[$request->route()?->getName() ?? ''] ?? null;
                $redirect = back(303)->withInput($request->except(['password', 'current_password', 'password_confirmation', 'code', 'recovery_code']));

                return $field !== null
                    ? $redirect->withErrors([$field => __('auth.throttle', ['seconds' => $seconds])])
                    : $redirect->with('toast', ['type' => 'error', 'code' => 'THROTTLED', 'message' => self::throttled($seconds)]);
            }
        }

        $html = view('errors.page', [
            'status' => $status,
            'title' => __("errors.{$status}.title"),
            'message' => $status === 429 ? self::throttled($seconds) : __("errors.{$status}.message"),
            'reference' => RequestId::current() ?? '-',
            'signedIn' => $request->user() !== null,
        ])->render();

        $page = new Response($html, $status, ['Content-Type' => 'text/html; charset=UTF-8']);
        foreach (['Retry-After', 'X-RateLimit-Limit', 'X-RateLimit-Remaining', RequestId::HEADER] as $header) {
            if ($response->headers->has($header)) {
                $page->headers->set($header, $response->headers->get($header));
            }
        }

        return $page;
    }

    /** THROTTLED: "Terlalu banyak permintaan. Coba lagi dalam {n} detik." */
    public static function throttled(int $seconds): string
    {
        return str_replace('{n}', (string) $seconds, __('actions.errors.THROTTLED'));
    }
}
