<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * `ops:smoke`: the authenticated post-deployment smoke (G-07, G-08; docs/07-DEPLOYMENT.md §5, docs/06 T-OPS-04) while
 * Coolify HTTP Basic Auth restricts the apps before the owner's acceptance (COMMON-STANDARD §0.2 item 3).
 *
 * It runs as the Coolify scheduled task `smoke` of `latansajogja-ops`, through the proxy (`SMOKE_CONNECT_TO`, normally
 * `coolify-proxy:443`) with the real host, SNI and certificate. The Basic Auth credentials are worker variables only
 * the owner sets in Coolify: `SMOKE_BASIC_AUTH` for this app and `SMOKE_SIBLING_BASIC_AUTH` for Kasir Latansa's `/up`.
 * They are never in GitHub, a file or an argument, and never printed: each is checked to be `username:password` before
 * any request is made (a bare password would otherwise fail every request), and a request carries only its own app's
 * credential.
 *
 * Read-only: GET requests only, nothing is written. Every request has a bounded time-out. HTTP 401 never passes a check,
 * with or without a credential. Exit 0 when every check passes, 1 when one fails, 2 when the configuration is invalid
 * (then nothing was requested). After go-live, with Basic Auth removed, it runs without credentials and the public
 * smoke of smoke.yml checks the same from outside.
 */
#[Signature('ops:smoke')]
#[Description('Authenticated post-deployment smoke of this app and Kasir Latansa through the proxy (read-only)')]
class OpsSmoke extends Command
{
    public const CONFIG_INVALID = 2;

    /** Seconds between two polls while waiting for the released version. */
    private const POLL = 10;

    private bool $failed = false;

    /** @var list<string> */
    private array $secrets = [];

    public function handle(): int
    {
        if (config('ops.container') !== true) {
            $this->error('Refused: ops:smoke runs only in the ops container (OPS_CONTAINER=true).');

            return self::FAILURE;
        }

        $config = $this->configuration();
        if (is_string($config)) {
            $this->error('Configuration: '.$config.' Nothing was requested.');

            return self::CONFIG_INVALID;
        }

        $this->appChecks($config);
        $this->siblingCheck($config);

        $this->line($this->failed ? 'smoke: FAILED' : 'smoke: passed');

        return $this->failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Reads and validates every setting before the first request; the message never contains a credential.
     *
     * @return array{app: array{origin: string, host: string, auth: array{0: string, 1: string}|null}, sibling: array{url: string, host: string, auth: array{0: string, 1: string}|null}, connect_to: string|null, timeout: int, wait: int, version: string, cookie: string}|string
     */
    private function configuration(): array|string
    {
        $smoke = (array) config('ops.smoke');

        $app = self::httpsUrl((string) ($smoke['app_url'] ?? ''));
        if ($app === null || $app['path'] !== '') {
            return 'SMOKE_APP_URL (or APP_URL) must be an https origin such as https://app.example.com.';
        }
        $sibling = self::httpsUrl((string) ($smoke['sibling_url'] ?? ''));
        if ($sibling === null) {
            return 'SMOKE_SIBLING_URL must be an https URL such as https://kasir.example.com/up.';
        }

        $appAuth = self::credential($smoke['basic_auth'] ?? null);
        if ($appAuth === false) {
            return 'SMOKE_BASIC_AUTH must be username:password (a non-empty user name without ":" and a non-empty password); the value is not shown.';
        }
        $siblingAuth = self::credential($smoke['sibling_basic_auth'] ?? null);
        if ($siblingAuth === false) {
            return 'SMOKE_SIBLING_BASIC_AUTH must be username:password (a non-empty user name without ":" and a non-empty password); the value is not shown.';
        }

        $connectTo = trim((string) ($smoke['connect_to'] ?? ''));
        if ($connectTo !== '' && preg_match('/^[A-Za-z0-9.-]+:[0-9]{1,5}$/', $connectTo) !== 1) {
            return 'SMOKE_CONNECT_TO must be host:port, for example coolify-proxy:443.';
        }
        $timeout = filter_var($smoke['timeout'] ?? 10, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 30]]);
        if ($timeout === false) {
            return 'SMOKE_TIMEOUT must be a whole number of seconds from 1 to 30.';
        }
        $wait = filter_var($smoke['wait'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 900]]);
        if ($wait === false) {
            return 'SMOKE_WAIT must be a whole number of seconds from 0 to 900.';
        }

        $whole = array_filter([$appAuth === null ? null : implode(':', $appAuth), $siblingAuth === null ? null : implode(':', $siblingAuth)]);
        $this->secrets = array_values(array_filter([...$whole, ...array_map('base64_encode', $whole), ...($appAuth ?? []), ...($siblingAuth ?? [])],
            fn ($v) => strlen($v) >= 3));

        return [
            'app' => ['origin' => $app['origin'], 'host' => $app['host'], 'auth' => $appAuth],
            'sibling' => ['url' => $sibling['origin'].$sibling['path'], 'host' => $sibling['host'], 'auth' => $siblingAuth],
            'connect_to' => $connectTo === '' ? null : $connectTo,
            'timeout' => $timeout,
            'wait' => $wait,
            'version' => (string) config('app.version'),
            'cookie' => (string) config('session.cookie'),
        ];
    }

    /** @return array{origin: string, host: string, path: string}|null */
    private static function httpsUrl(string $url): ?array
    {
        $url = rtrim(trim($url), '/');
        $parts = parse_url($url);
        if ($parts === false || ($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment']) || isset($parts['port'])
            || preg_match('/^[A-Za-z0-9.-]+$/', $parts['host']) !== 1) {
            return null;
        }

        return ['origin' => 'https://'.strtolower($parts['host']), 'host' => strtolower($parts['host']), 'path' => $parts['path'] ?? ''];
    }

    /**
     * Null when unset (the app is not restricted), false when malformed, else [user, password]. A user name is at least
     * one character without ":" and the password at least one character; neither may hold a control character.
     *
     * @return array{0: string, 1: string}|false|null
     */
    private static function credential(mixed $value): array|false|null
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_string($value) || strlen($value) > 512 || preg_match('/^([^:\x00-\x1F\x7F]+):([^\x00-\x1F\x7F]+)$/', $value, $m) !== 1) {
            return false;
        }

        return [$m[1], $m[2]];
    }

    /** @param  array{app: array{origin: string, host: string, auth: array{0: string, 1: string}|null}, connect_to: string|null, timeout: int, wait: int, version: string, cookie: string}  $config */
    private function appChecks(array $config): void
    {
        $app = $config['app'];
        $get = fn (string $path): ?Response => $this->get($app['origin'].$path, $app['host'], $app['auth'], $config);

        if ($config['version'] === '' || $config['version'] === 'dev') {
            $this->failCheck('/version is the released SHA', 'this image carries no APP_VERSION');
        } else {
            $deadline = time() + $config['wait'];
            while (true) {
                $response = $get('/version');
                $version = $response?->status() === 200 ? $response->json('version') : null;
                $got = is_string($version) ? $version : '';
                if ($got === $config['version'] || time() >= $deadline) {
                    break;
                }
                $this->line('waiting: /version answered '.($response === null ? 'nothing' : $response->status()));
                sleep(self::POLL);
            }
            $this->check('/version is the released SHA', $response, 200, $got === $config['version'], "got '{$got}'");
            $this->check('/version carries the SHA only', $response, 200,
                preg_match('/^\{"version":"[0-9a-f]{40}"\}$/', (string) $response?->body()) === 1);
        }

        $this->check('/up 200', $get('/up'), 200, true);

        $login = $get('/login');
        $this->check('sign-in page renders', $login, 200, str_contains((string) $login?->body(), 'id="app"'));
        // The app sends HSTS only for a request it sees as HTTPS, i.e. through a trusted proxy (TRUSTED_PROXIES).
        $this->check('HSTS header', $login, 200, preg_match('/^max-age=\d+/i', (string) $login?->header('Strict-Transport-Security')) === 1);
        $cookie = '';
        foreach ($login === null ? [] : (array) ($login->headers()['Set-Cookie'] ?? []) as $line) {
            if (str_starts_with($line, $config['cookie'].'=')) {
                $cookie = $line;
            }
        }
        $has = fn (string $flag): bool => $cookie !== '' && preg_match('/;\s*'.$flag.'/i', $cookie) === 1;
        $this->check("session cookie {$config['cookie']}", $login, 200, $cookie !== '');
        $this->check('cookie Secure', $login, 200, $has('secure(;|$)'));
        $this->check('cookie HttpOnly', $login, 200, $has('httponly(;|$)'));
        $this->check('cookie SameSite=Lax', $login, 200, $has('samesite=lax'));
        $this->check('cookie host-only (no Domain)', $login, 200, $cookie !== '' && ! $has('domain='));

        // An absolute redirect built by the app keeps https and the public host only behind a trusted proxy.
        $root = $get('/');
        $location = (string) $root?->header('Location');
        $this->check('app redirects stay on https://'.$app['host'], $root, [301, 302, 303, 307, 308],
            str_starts_with($location, 'https://'.$app['host'].'/'), "got '{$location}'");

        $missing = $get('/this-page-does-not-exist-smoke');
        $this->check('no debug output on errors', $missing, 404,
            $missing !== null && $missing->body() !== '' && preg_match('/whoops|stack trace|vendor\/laravel/i', $missing->body()) !== 1);
    }

    /** @param  array{sibling: array{url: string, host: string, auth: array{0: string, 1: string}|null}, connect_to: string|null, timeout: int}  $config */
    private function siblingCheck(array $config): void
    {
        $sibling = $config['sibling'];
        $this->check('Kasir Latansa /up 200 (G-08)', $this->get($sibling['url'], $sibling['host'], $sibling['auth'], $config), 200, true);
    }

    /**
     * One GET with its own app's credential and a bounded time-out, through the proxy when SMOKE_CONNECT_TO is set.
     * Null when no answer came; the reason is printed without credentials.
     *
     * @param  array{0: string, 1: string}|null  $auth
     * @param  array{connect_to: string|null, timeout: int}  $config
     */
    private function get(string $url, string $host, ?array $auth, array $config): ?Response
    {
        $request = Http::withoutRedirecting()->timeout($config['timeout'])->connectTimeout(min(5, $config['timeout']))
            ->withHeaders(['Accept' => 'text/html,application/json'])->withUserAgent('latansajogja-ops-smoke');
        if ($auth !== null) {
            $request = $request->withBasicAuth($auth[0], $auth[1]);
        }
        if ($config['connect_to'] !== null) {
            $request = $request->withOptions(['curl' => [CURLOPT_CONNECT_TO => ["{$host}:443:{$config['connect_to']}"]]]);
        }

        return $this->send($request, $url);
    }

    private function send(PendingRequest $request, string $url): ?Response
    {
        try {
            return $request->get($url);
        } catch (Throwable $e) {
            $this->line('no answer from '.parse_url($url, PHP_URL_HOST).parse_url($url, PHP_URL_PATH).': '.$this->redact(class_basename($e).': '.$e->getMessage()));

            return null;
        }
    }

    /**
     * A check passes only with one of the expected statuses and the condition; a 401 never passes, whatever is expected.
     *
     * @param  int|list<int>  $expected
     */
    private function check(string $label, ?Response $response, int|array $expected, bool $condition, string $detail = ''): void
    {
        $status = $response?->status();
        $detail = $detail === '' ? 'got '.($status ?? 'no answer') : $detail.', status '.($status ?? 'no answer');
        if ($status === 401) {
            $this->failCheck($label, 'HTTP 401: Basic Auth refused the request (credential missing, wrong or for another app)');

            return;
        }
        if ($status === null || ! in_array($status, (array) $expected, true) || ! $condition) {
            $this->failCheck($label, $detail);

            return;
        }
        $this->line("PASS {$label} ({$detail})");
    }

    private function failCheck(string $label, string $detail): void
    {
        $this->failed = true;
        $this->line("FAIL {$label} ({$this->redact($detail)})");
    }

    /** Defence in depth: no credential part ever reaches the output. */
    private function redact(string $text): string
    {
        foreach ($this->secrets as $secret) {
            $text = str_replace([$secret, rawurlencode($secret)], '[redacted]', $text);
        }

        return $text;
    }
}
