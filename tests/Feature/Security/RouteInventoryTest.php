<?php

use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

/*
| T-SEC-01 (route inventory part): route:list equals the `pages` registry plus the action routes plus the
| Fortify routes of enabled features plus /up and /version. Contract routes of later slices are listed in
| tests/contract-pending.json until their slice implements them.
*/

/** Expands one contract route string into normalised "METHOD /uri" entries. */
function expandContractRoute(string $spec): array
{
    $out = [];
    foreach (preg_split('/\s+\|\s+/', trim($spec)) as $alternative) {
        if (! preg_match('/^([A-Z|]+)\s+(\S+)/', $alternative, $m)) {
            // "/stock/records[/{record}]" after a " | " inherits the method of the first part.
            if (str_starts_with($alternative, '/') && $out !== []) {
                $method = explode(' ', $out[0])[0];
                $m = [0, $method, $alternative];
            } else {
                continue;
            }
        }
        $path = preg_replace('/\?.*$/', '', $m[2]);
        $methods = explode('|', $m[1]);
        // "POST|PATCH /a[/{b}]": the first method creates on /a, the second acts on /a/{b}.
        if (count($methods) === 2 && substr_count($path, '[') === 1) {
            $out[] = $methods[0].' '.normaliseUri(preg_replace('/\[[^\]]*\]/', '', $path));
            $out[] = $methods[1].' '.normaliseUri(preg_replace('/\[([^\]]*)\]/', '$1', $path));

            continue;
        }
        $paths = [$path];
        // Optional segments: "/a[/{b}]" → "/a" and "/a/{b}".
        while (($p = array_search(true, array_map(fn ($x) => str_contains($x, '['), $paths), true)) !== false) {
            $path = $paths[$p];
            unset($paths[$p]);
            $paths[] = preg_replace('/\[[^\]]*\]/', '', $path, 1);
            $paths[] = preg_replace('/\[([^\]]*)\]/', '$1', $path, 1);
            $paths = array_values($paths);
        }
        foreach ($methods as $method) {
            foreach ($paths as $path) {
                $out[] = $method.' '.normaliseUri($path);
            }
        }
    }

    return $out;
}

function normaliseUri(string $uri): string
{
    $uri = '/'.ltrim($uri, '/');

    return preg_replace('/\{[^}]+\}/', '{}', $uri);
}

/** @return array<string, string> "METHOD /uri" => permission */
function contractRoutes(): array
{
    $actions = contract('actions');
    $routes = [];
    foreach ($actions['pages'] as $page) {
        foreach ($page['routes'] as $spec) {
            foreach (expandContractRoute(preg_replace('/\s*\(.*\)$/', '', str_replace(', GET /', ' | GET /', $spec))) as $r) {
                $routes[$r] = $page['permission'];
            }
        }
    }
    foreach ($actions['actions'] as $action) {
        if (($action['method'] ?? '—') === '—' || ($action['route'] ?? '—') === '—') {
            continue;
        }
        foreach (expandContractRoute($action['method'].' '.$action['route']) as $r) {
            $routes[$r] = $action['permission'];
        }
    }
    foreach ($actions['fortify_routes']['routes'] as $spec) {
        foreach (expandContractRoute($spec) as $r) {
            $routes[$r] = 'authenticated';
        }
    }

    return $routes;
}

/** @return array<string, LaravelRoute> */
function appRoutes(): array
{
    $routes = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        foreach ($route->methods() as $method) {
            if ($method === 'HEAD') {
                continue;
            }
            $routes[$method.' '.normaliseUri($route->uri())] = $route;
        }
    }

    return $routes;
}

function pendingRoutes(): array
{
    $pending = json_decode((string) file_get_contents(base_path('tests/contract-pending.json')), true);

    return array_keys($pending['routes'] ?? []);
}

test('every registered route is listed in the contract', function () {
    $contract = contractRoutes();
    $unlisted = array_diff(array_keys(appRoutes()), array_keys($contract));

    expect(array_values($unlisted))->toBe([]);
})->group('T-SEC-01');

test('every contract route is registered or pending for a later slice', function () {
    $missing = array_diff(array_keys(contractRoutes()), array_keys(appRoutes()), pendingRoutes());

    expect(array_values($missing))->toBe([]);
})->group('T-SEC-01');

test('pending routes are not registered yet', function () {
    $done = array_intersect(pendingRoutes(), array_keys(appRoutes()));

    expect(array_values($done))->toBe([], 'Remove implemented routes from tests/contract-pending.json');
})->group('T-SEC-01');

test('every non-public route requires authentication or is guest-only', function () {
    $contract = contractRoutes();
    $problems = [];
    foreach (appRoutes() as $key => $route) {
        $permission = $contract[$key] ?? null;
        $middleware = collect($route->gatherMiddleware())->map(fn ($m) => is_string($m) ? $m : get_class($m));
        $hasAuth = $middleware->contains(fn ($m) => $m === 'auth' || str_starts_with($m, 'auth:') || str_starts_with($m, 'Illuminate\\Auth\\Middleware\\Authenticate'));
        $hasGuest = $middleware->contains(fn ($m) => $m === 'guest' || str_starts_with($m, 'guest:') || str_starts_with($m, 'Illuminate\\Auth\\Middleware\\RedirectIfAuthenticated'));

        if ($permission === 'public') {
            continue;
        }
        if ($permission === 'guest' && ! $hasGuest) {
            $problems[] = "{$key} is not guest-only";
        }
        if ($permission !== 'guest' && ! $hasAuth) {
            $problems[] = "{$key} has no authentication";
        }
    }

    expect($problems)->toBe([]);
})->group('T-SEC-01');

test('registration, password reset, e-mail verification and account deletion are absent', function () {
    $uris = collect(Route::getRoutes()->getRoutes())->map(fn ($r) => $r->uri())->all();

    foreach (['register', 'forgot-password', 'reset-password', 'reset-password/{token}', 'email/verify', 'email/verification-notification', 'user/profile-information', 'user/password'] as $absent) {
        expect($uris)->not->toContain($absent);
    }

    $this->get('/register')->assertNotFound();
    $this->get('/forgot-password')->assertNotFound();
    expect(collect(appRoutes())->keys()->contains('DELETE /settings/profile'))->toBeFalse();
})->group('T-SEC-01');

test('generated route helpers contain none of the removed features', function () {
    $dirs = array_filter([resource_path('js/routes'), resource_path('js/actions')], 'is_dir');
    $files = collect($dirs)->flatMap(fn ($d) => File::allFiles($d));

    foreach ($files as $file) {
        $src = $file->getContents();
        foreach (['/register', '/forgot-password', '/reset-password', '/email/verify', 'appearance'] as $needle) {
            expect(str_contains($src, "'{$needle}"))->toBeFalse("{$file->getRelativePathname()} contains {$needle}");
        }
    }
})->group('T-SEC-01');

test('no debug tool is installed', function () {
    $lock = json_decode((string) file_get_contents(base_path('composer.lock')), true);
    $packages = collect([...$lock['packages'], ...$lock['packages-dev']])->pluck('name');

    foreach (['barryvdh/laravel-debugbar', 'laravel/telescope', 'spatie/laravel-ray', 'itsgoingd/clockwork', 'laravel/horizon'] as $tool) {
        expect($packages->contains($tool))->toBeFalse("{$tool} must not be installed");
    }
    expect(config('inertia.devtools.enabled'))->toBeFalse();
    expect(collect(Route::getRoutes()->getRoutes())->contains(fn ($r) => str_starts_with($r->uri(), '_')))->toBeFalse();
})->group('T-SEC-01');
