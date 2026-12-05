<?php

use App\Http\Middleware\CompanyScope;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureOwnerTwoFactor;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequestId;
use App\Http\Middleware\SecurityHeaders;
use App\Support\ErrorPages;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Order (COMMON-STANDARD §3.6, docs/02-ARCHITECTURE.md §5): RequestId → SecurityHeaders → session
        // and authentication → app checks → HandleInertiaRequests.
        $middleware->prepend([RequestId::class, SecurityHeaders::class]);

        $middleware->encryptCookies(except: ['sidebar_state']);

        $middleware->trustProxies(at: env('TRUSTED_PROXIES') ?: null);

        $middleware->web(append: [
            EnsureActiveUser::class,
            EnsurePasswordChanged::class,
            EnsureOwnerTwoFactor::class,
            CompanyScope::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/dashboard');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReportDuplicates();
        $exceptions->context(fn () => ['request_id' => RequestId::current()]);
        $exceptions->respond(fn ($response, $e, $request) => ErrorPages::render($response, $request));
    })->create();
