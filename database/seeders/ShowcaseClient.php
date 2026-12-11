<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs the application's own routes in this process, as a signed-in user (the same pipeline as a browser request: middleware,
 * policies, validation, locks, idempotency and the activity log), for {@see ShowcaseSeeder}. Nothing here reaches a network.
 *
 * - The session is the `array` driver for the length of the run, so no session rows are written.
 * - `Sec-Fetch-Site: same-origin` is what a browser sends; the framework's request-forgery check accepts it without a token.
 * - The request limiters are switched off for this process only: a seeder is not a user hammering the server.
 * - A response of 400 or above is a failure and raises a RuntimeException that carries what the app answered, so a seeded
 *   flow that the domain code refuses never passes silently.
 */
final class ShowcaseClient
{
    private ?User $actor = null;

    private string $previousSessionDriver;

    /** Number of requests sent, for the final report. */
    public int $requests = 0;

    public function __construct()
    {
        $this->previousSessionDriver = (string) config('session.driver');
        config(['session.driver' => 'array']);
        app('session')->forgetDrivers();

        foreach (['search', 'lookup', 'finalize', 'downloads', 'bundles', 'writes', 'password', 'backups', 'backup-chunks', 'backup-downloads'] as $name) {
            RateLimiter::for($name, fn () => Limit::none());
        }
    }

    public function restore(): void
    {
        config(['session.driver' => $this->previousSessionDriver]);
        app('session')->forgetDrivers();
    }

    public function as(User $user): self
    {
        $this->actor = $user;
        $user->forgetScope();
        Auth::guard('web')->setUser($user);
        Auth::shouldUse('web');

        return $this;
    }

    /** @param  array<string, mixed>  $data */
    public function post(string $uri, array $data = [], array $files = []): Response
    {
        return $this->send('POST', $uri, $data, $files);
    }

    /** @param  array<string, mixed>  $data */
    public function put(string $uri, array $data = []): Response
    {
        return $this->send('PUT', $uri, $data);
    }

    /** @param  array<string, mixed>  $data */
    public function patch(string $uri, array $data = [], array $files = []): Response
    {
        return $this->send('PATCH', $uri, $data, $files);
    }

    /** A page or query, answered with its body. */
    public function get(string $uri): Response
    {
        return $this->send('GET', $uri, []);
    }

    /** @param  array<string, mixed>  $data */
    public function json(string $method, string $uri, array $data = []): array
    {
        $response = $this->send($method, $uri, $data);

        return json_decode((string) $response->getContent(), true) ?? [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, UploadedFile>  $files
     */
    private function send(string $method, string $uri, array $data, array $files = []): Response
    {
        if ($this->actor === null) {
            throw new RuntimeException('ShowcaseClient: no signed-in user.');
        }
        $server = [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_SEC_FETCH_SITE' => 'same-origin',
            'HTTP_HOST' => parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost',
        ];
        if ($files !== []) {
            // Files travel as multipart form data: the parameters are plain fields.
            $request = Request::create($uri, $method, $data, [], $files, $server);
        } elseif ($method === 'GET') {
            $request = Request::create($uri, 'GET', [], [], [], $server);
        } else {
            $request = Request::create($uri, $method, [], [], [], $server + ['CONTENT_TYPE' => 'application/json'], json_encode($data, JSON_THROW_ON_ERROR));
        }

        $kernel = app(Kernel::class);
        $this->requests++;
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);
        // The next request starts from the same user, with the scope read again (a grant may have changed).
        $this->actor->forgetScope();

        if ($response->getStatusCode() >= 400) {
            throw new RuntimeException(sprintf(
                '%s %s answered %d: %s',
                $method, $uri, $response->getStatusCode(), mb_substr((string) $response->getContent(), 0, 700),
            ));
        }

        return $response;
    }
}
