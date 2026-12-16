<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

/*
 * T-OPS-04 The authenticated post-deployment smoke on the ops worker (`ops:smoke`, docs/07 §5, G-07, G-08): while Basic
 * Auth restricts both apps before acceptance, the Coolify scheduled task checks this app and Kasir Latansa's /up through
 * the proxy, each with its own credential from the worker's Coolify variables. Synthetic hosts and credentials only.
 */

const SMOKE_VERSION = '0123456789abcdef0123456789abcdef01234567';

beforeEach(function () {
    config([
        'ops.container' => true,
        'app.version' => SMOKE_VERSION,
        'session.cookie' => 'latansajogja_session',
        'ops.smoke' => [
            'app_url' => 'https://app.smoke.test', 'basic_auth' => 'owner:app-secret-123',
            'sibling_url' => 'https://kasir.smoke.test/up', 'sibling_basic_auth' => 'kasir:sibling-secret-456',
            'connect_to' => 'coolify-proxy:443', 'timeout' => 10, 'wait' => 0,
        ],
    ]);
});

/** A healthy app and sibling; $override answers instead for the URLs it names. */
function fakeHealthy(array $override = []): void
{
    Http::preventStrayRequests();
    Http::fake([
        'app.smoke.test/version' => Http::response('{"version":"'.SMOKE_VERSION.'"}', 200, ['Content-Type' => 'application/json']),
        'app.smoke.test/up' => Http::response('', 200),
        'app.smoke.test/login' => Http::response('<div id="app" data-page="{}"></div>', 200, [
            'Strict-Transport-Security' => 'max-age=31536000',
            'Set-Cookie' => ['XSRF-TOKEN=x; path=/; secure; samesite=lax', 'latansajogja_session=y; path=/; secure; httponly; samesite=lax'],
        ]),
        'app.smoke.test/this-page-does-not-exist-smoke' => Http::response('<h1>Halaman tidak ditemukan</h1>', 404),
        'app.smoke.test/' => Http::response('', 302, ['Location' => 'https://app.smoke.test/login']),
        'kasir.smoke.test/up' => Http::response('', 200),
        ...$override,
    ]);
}

function runSmoke(): array
{
    $code = Artisan::call('ops:smoke');

    return [$code, Artisan::output()];
}

function authOf(Request $request): string
{
    return base64_decode(substr($request->header('Authorization')[0] ?? '', 6));
}

test('with both credentials every check passes, each request carries only its own app\'s credential, and none is printed', function () {
    fakeHealthy();
    [$code, $out] = runSmoke();

    expect($code)->toBe(0)->and($out)->toContain('smoke: passed')->not->toContain('FAIL');
    foreach (['/version is the released SHA', '/up 200', 'sign-in page renders', 'HSTS header', 'cookie Secure', 'cookie HttpOnly',
        'cookie SameSite=Lax', 'cookie host-only', 'app redirects stay on https://app.smoke.test', 'no debug output on errors',
        'Kasir Latansa /up 200 (G-08)'] as $check) {
        expect($out)->toContain("PASS {$check}");
    }
    Http::assertSentCount(6);
    Http::assertSent(fn (Request $r) => $r->method() === 'GET');
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'app.smoke.test') && authOf($r) !== 'owner:app-secret-123');
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'kasir.smoke.test') && authOf($r) !== 'kasir:sibling-secret-456');
    expect($out)->not->toContain('app-secret-123')->not->toContain('sibling-secret-456')->not->toContain(base64_encode('owner:app-secret-123'));
})->group('T-OPS-04');

test('a credential that is not username:password is refused before any request, without showing it', function (string $key, string $value) {
    fakeHealthy();
    config(["ops.smoke.{$key}" => $value]);
    [$code, $out] = runSmoke();

    $variable = $key === 'basic_auth' ? 'SMOKE_BASIC_AUTH' : 'SMOKE_SIBLING_BASIC_AUTH';
    expect($code)->toBe(2)->and($out)->toContain("{$variable} must be username:password")->toContain('Nothing was requested')
        ->and(str_contains($out, trim($value)))->toBeFalse();
    Http::assertNothingSent();
})->with([
    'a bare password' => ['basic_auth', 'onlythepassword'],
    'no user name' => ['basic_auth', ':thepassword'],
    'no password' => ['basic_auth', 'owner:'],
    'a line break' => ['basic_auth', "owner:pass\nword"],
    'a sibling bare password' => ['sibling_basic_auth', 'siblingpassword'],
])->group('T-OPS-04');

test('HTTP 401 never passes a check, with a credential or without one', function (?string $credential) {
    config(['ops.smoke.basic_auth' => $credential]);
    Http::preventStrayRequests();
    Http::fake(['app.smoke.test/*' => Http::response('', 401, ['WWW-Authenticate' => 'Basic realm="restricted"']),
        'app.smoke.test/' => Http::response('', 401, ['WWW-Authenticate' => 'Basic realm="restricted"']),
        'kasir.smoke.test/up' => Http::response('', 200)]);
    [$code, $out] = runSmoke();

    expect($code)->toBe(1)->and($out)->toContain('smoke: FAILED')->toContain('HTTP 401: Basic Auth refused the request')
        ->and(substr_count($out, 'PASS '))->toBe(1)->and($out)->toContain('PASS Kasir Latansa /up 200');
})->with(['rejected credential' => ['owner:wrong-password'], 'no credential' => [null]])->group('T-OPS-04');

test('a sibling answering 401 fails G-08 even when this app passes', function () {
    fakeHealthy(['kasir.smoke.test/up' => Http::response('', 401, ['WWW-Authenticate' => 'Basic realm="restricted"'])]);
    [$code, $out] = runSmoke();

    expect($code)->toBe(1)->and($out)->toContain('FAIL Kasir Latansa /up 200 (G-08) (HTTP 401');
})->group('T-OPS-04');

test('a wrong version, a debug page or a cookie without its flags fails', function () {
    fakeHealthy([
        'app.smoke.test/version' => Http::response('{"version":"'.str_repeat('f', 40).'"}', 200),
        'app.smoke.test/this-page-does-not-exist-smoke' => Http::response('Whoops! stack trace in vendor/laravel', 404),
        'app.smoke.test/login' => Http::response('<div id="app"></div>', 200, ['Set-Cookie' => 'latansajogja_session=y; path=/; domain=.smoke.test']),
    ]);
    [$code, $out] = runSmoke();

    expect($code)->toBe(1);
    foreach (['/version is the released SHA', 'no debug output on errors', 'HSTS header', 'cookie Secure', 'cookie HttpOnly',
        'cookie SameSite=Lax', 'cookie host-only (no Domain)'] as $check) {
        expect($out)->toContain("FAIL {$check}");
    }
})->group('T-OPS-04');

test('every request has a bounded time-out: a proxy that never answers fails fast instead of hanging', function () {
    // A listening socket that never accepts: the TLS handshake through SMOKE_CONNECT_TO waits until the time-out.
    $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    expect($server)->not->toBeFalse();
    $port = (int) substr(strrchr(stream_socket_get_name($server, false), ':'), 1);
    config(['ops.smoke.connect_to' => "127.0.0.1:{$port}", 'ops.smoke.timeout' => 1, 'app.version' => 'dev']);

    $started = microtime(true);
    [$code, $out] = runSmoke();
    $elapsed = microtime(true) - $started;
    fclose($server);

    // Seven requests of at most one second each, never the task's own limit.
    expect($code)->toBe(1)->and($elapsed)->toBeLessThan(20)->and($out)->toContain('no answer from app.smoke.test/up')
        ->toContain('FAIL /up 200 (got no answer)')->toContain('FAIL Kasir Latansa /up 200 (G-08) (got no answer)')
        ->not->toContain('app-secret-123');
})->group('T-OPS-04');

test('time-out, wait, proxy and URLs outside their bounds are refused before any request', function (string $key, mixed $value, string $message) {
    fakeHealthy();
    config(["ops.smoke.{$key}" => $value]);
    [$code, $out] = runSmoke();

    expect($code)->toBe(2)->and($out)->toContain($message);
    Http::assertNothingSent();
})->with([
    'no time-out' => ['timeout', 0, 'SMOKE_TIMEOUT must be'],
    'a time-out over 30 s' => ['timeout', 31, 'SMOKE_TIMEOUT must be'],
    'a time-out that is not a number' => ['timeout', 'ten', 'SMOKE_TIMEOUT must be'],
    'a wait over 15 minutes' => ['wait', 901, 'SMOKE_WAIT must be'],
    'a proxy without a port' => ['connect_to', 'coolify-proxy', 'SMOKE_CONNECT_TO must be'],
    'an http app URL' => ['app_url', 'http://app.smoke.test', 'SMOKE_APP_URL (or APP_URL) must be'],
    'credentials in the app URL' => ['app_url', 'https://owner:x@app.smoke.test', 'SMOKE_APP_URL (or APP_URL) must be'],
    'an http sibling URL' => ['sibling_url', 'http://kasir.smoke.test/up', 'SMOKE_SIBLING_URL must be'],
])->group('T-OPS-04');

test('ops:smoke runs only in the ops container', function () {
    fakeHealthy();
    config(['ops.container' => false]);

    expect(Artisan::call('ops:smoke'))->toBe(1)->and(Artisan::output())->toContain('runs only in the ops container');
    Http::assertNothingSent();
})->group('T-OPS-04');
