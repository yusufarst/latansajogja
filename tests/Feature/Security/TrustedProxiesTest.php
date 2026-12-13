<?php

use App\Models\User;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Route;

/*
| T-SEC-05 trusted proxies (JOGJA-GAP-036): the client address that the rate limits and the logs use comes from a forwarded
| header only when the request reaches the app through a proxy of `TRUSTED_PROXIES`, a CIDR list of the proxy network,
| never `*` in production. Without it, a forged X-Forwarded-For is ignored, so rotating it neither changes the address nor
| escapes the sign-in limit.
*/

beforeEach(function () {
    Route::get('/_test/client-ip', fn () => request()->ip())->middleware('web');
});

afterEach(function () {
    TrustProxies::flushState();
});

test('T-SEC-05 without TRUSTED_PROXIES a forged X-Forwarded-For does not change the client address', function () {
    expect(config('app.env'))->toBe('testing')->and(env('TRUSTED_PROXIES') ?: null)->toBeNull();

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->withHeaders(['X-Forwarded-For' => '203.0.113.9'])
        ->get('/_test/client-ip')->assertOk()->assertSee('198.51.100.7')->assertDontSee('203.0.113.9');
})->group('T-SEC-05');

test('T-SEC-05 with a proxy network only a request from that network passes the forwarded address on', function () {
    TrustProxies::at('10.0.0.0/8');

    $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.40'])->withHeaders(['X-Forwarded-For' => '203.0.113.9'])
        ->get('/_test/client-ip')->assertSee('203.0.113.9');
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->withHeaders(['X-Forwarded-For' => '203.0.113.9'])
        ->get('/_test/client-ip')->assertSee('198.51.100.7')->assertDontSee('203.0.113.9');
})->group('T-SEC-05');

test('T-SEC-05 rotating a forged X-Forwarded-For does not escape the sign-in limit', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->withHeaders(['X-Forwarded-For' => "203.0.113.{$i}"])
            ->post('/login', ['email' => $user->email, 'password' => 'salah-sekali'])->assertStatus(302);
    }
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->withHeaders(['X-Forwarded-For' => '203.0.113.99'])
        ->post('/login', ['email' => $user->email, 'password' => 'salah-sekali'])->assertStatus(429);
    $this->assertGuest();
})->group('T-SEC-05');

test('T-SEC-05 the trusted proxies come from TRUSTED_PROXIES only, never a wildcard in the code or the example environment', function () {
    $bootstrap = (string) file_get_contents(base_path('bootstrap/app.php'));
    expect($bootstrap)->toContain("trustProxies(at: env('TRUSTED_PROXIES') ?: null)")->not->toMatch("/trustProxies\\(at:\\s*'\\*'/");
    expect((string) file_get_contents(base_path('.env.example')))->toMatch('/^TRUSTED_PROXIES=$/m');
})->group('T-SEC-05');
