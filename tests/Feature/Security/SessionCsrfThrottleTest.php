<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PragmaRX\Google2FA\Google2FA;

/*
| T-SEC-03: CSRF on every non-GET route, the session cookie, the session lifetime, session ID changes and the rate
| limits with their waiting time. Deactivation, resets and 2FA changes join with S2 (docs/08-EXECUTION.md §3).
*/

test('every non-GET route requires a CSRF token', function () {
    // The CSRF middleware is skipped while running unit tests; pretend to be a normal environment.
    app()['env'] = 'local';
    $user = User::factory()->create();
    $checked = 0;

    foreach (Route::getRoutes()->getRoutes() as $route) {
        $methods = array_diff($route->methods(), ['GET', 'HEAD', 'OPTIONS']);
        if ($methods === [] || ! in_array('web', $route->gatherMiddleware(), true)) {
            continue;
        }
        $uri = '/'.ltrim(preg_replace('/\{[^}]+\}/', '1', $route->uri()), '/');
        $guestOnly = collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'guest'));

        foreach ($methods as $method) {
            auth()->logout();
            if (! $guestOnly) {
                $this->actingAs($user);
            }
            $this->call($method, $uri)->assertStatus(419);
            $checked++;
        }
    }

    expect($checked)->toBeGreaterThan(5);
})->group('T-SEC-03');

test('the session cookie is host-only, Secure, HttpOnly and SameSite=Lax', function () {
    $cookie = collect($this->get('/login')->headers->getCookies())->firstWhere(fn ($c) => $c->getName() === 'latansajogja_session');

    expect($cookie)->not->toBeNull()
        ->and($cookie->getDomain())->toBeNull()
        ->and($cookie->isSecure())->toBeTrue()
        ->and($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->getSameSite())->toBe('lax');
    expect(file_get_contents(base_path('.env.example')))->toContain("SESSION_SECURE_COOKIE=true\n")->not->toContain('SESSION_DOMAIN');
})->group('T-SEC-03');

test('sessions live in the database and expire after 120 idle minutes', function () {
    expect(config('session.lifetime'))->toBe(120)
        ->and(config('session.expire_on_close'))->toBeFalse();
    // phpunit.xml uses the array driver; the application default and the deployed value are the database driver.
    expect(file_get_contents(config_path('session.php')))->toContain("env('SESSION_DRIVER', 'database')");
    expect(file_get_contents(base_path('.env.example')))->toContain("SESSION_DRIVER=database\nSESSION_LIFETIME=120");
})->group('T-SEC-03');

test('the session ID changes at sign-in', function () {
    $user = User::factory()->create();
    $this->get('/login');
    $before = session()->getId();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');

    expect(session()->getId())->not->toBe($before);
    $this->assertAuthenticatedAs($user);
})->group('T-SEC-03');

test('a password change gives this session a new ID and ends the other sessions', function () {
    config(['session.driver' => 'database']);
    $user = User::factory()->create();
    $other = User::factory()->create();
    foreach ([[$user->id, 'old-device'], [$other->id, 'someone-else']] as [$id, $sid]) {
        DB::table('sessions')->insert(['id' => $sid, 'user_id' => $id, 'payload' => '', 'last_activity' => time()]);
    }
    $this->actingAs($user)->get('/settings/password');
    $before = session()->getId();

    $this->put('/settings/password', [
        'current_password' => 'password',
        'password' => 'kata-sandi-baru-123',
        'password_confirmation' => 'kata-sandi-baru-123',
    ])->assertSessionHasNoErrors()->assertRedirect('/settings/password');

    expect(session()->getId())->not->toBe($before)
        ->and(DB::table('sessions')->where('id', 'old-device')->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'someone-else')->exists())->toBeTrue();
})->group('T-SEC-03');

test('sign-in is limited to 5 attempts a minute and the 429 page says how long to wait', function () {
    $user = User::factory()->create();
    foreach (range(1, 5) as $_) {
        $this->post('/login', ['email' => $user->email, 'password' => 'salah-sekali'])->assertSessionHasErrors('email');
    }

    $response = $this->post('/login', ['email' => $user->email, 'password' => 'salah-sekali']);

    $response->assertStatus(429)->assertHeader('Retry-After');
    $seconds = (int) $response->headers->get('Retry-After');
    $response->assertSee("Coba lagi dalam {$seconds} detik.", false);
})->group('T-SEC-03');

test('on the sign-in form a throttled attempt shows the waiting time beside the email field', function () {
    $user = User::factory()->create();
    foreach (range(1, 5) as $_) {
        $this->post('/login', ['email' => $user->email, 'password' => 'salah-sekali']);
    }

    $response = $this->from('/login')->withHeaders(['X-Inertia' => 'true'])
        ->post('/login', ['email' => $user->email, 'password' => 'salah-sekali']);

    $response->assertRedirect('/login')->assertSessionHasErrors('email');
    expect(session('errors')->first('email'))->toMatch('/^Terlalu banyak percobaan\. Coba lagi dalam \d+ detik\.$/');
    expect(session()->getOldInput('password'))->toBeNull();
})->group('T-SEC-03');

test('two-step verification is limited to 5 attempts a minute', function () {
    $user = User::factory()->withTwoFactor()->create();
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/two-factor-challenge');

    foreach (range(1, 5) as $_) {
        $this->post('/two-factor-challenge', ['code' => '000000']);
    }

    $this->post('/two-factor-challenge', ['code' => '000000'])->assertStatus(429)->assertHeader('Retry-After');
})->group('T-SEC-03');

test('other throttled Inertia forms go back with the THROTTLED message', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    foreach (range(1, 6) as $_) {
        $this->put('/settings/password', ['current_password' => 'salah']);
    }

    $response = $this->from('/settings/password')->withHeaders(['X-Inertia' => 'true'])->put('/settings/password', ['current_password' => 'salah']);

    $response->assertRedirect('/settings/password');
    expect(session('toast'))->toMatchArray(['type' => 'error', 'code' => 'THROTTLED'])
        ->and(session('toast')['message'])->toMatch('/^Terlalu banyak permintaan\. Coba lagi dalam \d+ detik\.$/');
})->group('T-SEC-03');

test('an expired session on an Inertia form opens Masuk with a message', function () {
    app()['env'] = 'local';

    $response = $this->withHeaders(['X-Inertia' => 'true'])->from('/login')->post('/login', ['email' => 'a@example.test']);

    $response->assertRedirect('/login');
    expect(session('toast')['message'])->toBe('Sesi Anda berakhir. Masuk lagi, lalu coba lagi.');
})->group('T-SEC-03');

/**
 * Signs in with "remember me" (through the 2FA challenge when the user has 2FA) and returns the remember cookie, name and
 * decrypted value, as another device would keep it.
 */
function rememberedDevice(User $user, ?string $secret = null): array
{
    $name = Auth::guard('web')->getRecallerName();
    $response = test()->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => 'on']);
    if ($secret !== null) {
        $response = test()->post('/two-factor-challenge', ['code' => app(Google2FA::class)->getCurrentOtp($secret)]);
    }
    $cookie = $response->getCookie($name);
    expect($cookie)->not->toBeNull();
    leaveDevice();

    return [$name, $cookie->getValue()];
}

/** Forgets the signed-in user and the session, as if the next request came from another browser. */
function leaveDevice(): void
{
    app('auth')->forgetGuards();
    test()->flushSession();
}

test('JOGJA-DEF-007 a remembered device stops signing in after a 2FA reset, a password reset or a password change', function () {
    // The remember cookie carries the password hash, so a new password already ends it; a 2FA reset keeps the password.
    $secret = app(Google2FA::class)->generateSecretKey();
    $victim = User::factory()->admin()->create(['two_factor_secret' => encrypt($secret), 'two_factor_recovery_codes' => encrypt(json_encode(['kode-pulih'])), 'two_factor_confirmed_at' => now()]);
    [$name, $value] = rememberedDevice($victim, $secret);
    $this->withCookie($name, $value)->get('/dashboard')->assertOk();
    $this->assertAuthenticatedAs($victim);
    leaveDevice();

    $owner = User::factory()->owner()->create();
    $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
        ->post("/settings/users/{$victim->id}/two-factor-reset")->assertRedirect('/settings/users');
    leaveDevice();
    $this->withCookie($name, $value)->get('/dashboard')->assertRedirect('/login');
    $this->assertGuest();

    // A password reset by the owner and the user's own password change end it as well.
    $other = User::factory()->admin()->create();
    [$name, $value] = rememberedDevice($other);
    $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
        ->post("/settings/users/{$other->id}/password-reset")->assertRedirect('/settings/users');
    leaveDevice();
    $this->withCookie($name, $value)->get('/dashboard')->assertRedirect('/login');
    $this->assertGuest();

    $user = User::factory()->admin()->create();
    [$name, $value] = rememberedDevice($user);
    $this->actingAs($user)->put('/settings/password', [
        'current_password' => 'password', 'password' => 'kata-sandi-baru-123', 'password_confirmation' => 'kata-sandi-baru-123',
    ])->assertSessionHasNoErrors();
    leaveDevice();
    $this->withCookie($name, $value)->get('/dashboard')->assertRedirect('/login');
    $this->assertGuest();
})->group('T-SEC-03');

test('JOGJA-DEF-007 every reset, deactivation and password change gives the account a new remember token', function () {
    $owner = User::factory()->owner()->create();
    $target = User::factory()->admin()->withTwoFactor()->create();
    $token = fn (User $user): ?string => $user->fresh()->remember_token;
    $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()]);
    foreach (['two-factor-reset', 'password-reset', 'deactivate'] as $action) {
        $before = $token($target);
        $this->post("/settings/users/{$target->id}/{$action}")->assertRedirect('/settings/users');
        expect($token($target))->not->toBe($before)->and(strlen((string) $token($target)))->toBe(60);
    }

    $forced = User::factory()->admin()->mustChangePassword()->create();
    $before = $token($forced);
    $this->actingAs($forced)->put('/account/password/new', ['password' => 'kata-sandi-baru-1', 'password_confirmation' => 'kata-sandi-baru-1'])
        ->assertRedirect('/dashboard');
    expect($token($forced))->not->toBe($before);
})->group('T-SEC-03');

test('JOGJA-DEF-015 confirming or disabling 2FA gives this session a new ID and ends the other sessions', function () {
    config(['session.driver' => 'database']);
    $user = User::factory()->admin()->create();
    $other = fn (string $id) => DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->get('/settings/two-factor')->assertOk();
    $this->post('/user/two-factor-authentication')->assertRedirect();
    $other('perangkat-lama');
    $before = session()->getId();
    $token = $user->fresh()->remember_token;

    $secret = decrypt($user->fresh()->two_factor_secret);
    $this->post('/user/confirmed-two-factor-authentication', ['code' => app(Google2FA::class)->getCurrentOtp($secret)])->assertSessionHasNoErrors();
    expect($user->fresh()->hasConfirmedTwoFactor())->toBeTrue()
        ->and(session()->getId())->not->toBe($before)
        ->and(DB::table('sessions')->where('id', 'perangkat-lama')->exists())->toBeFalse()
        ->and($user->fresh()->remember_token)->not->toBe($token);
    $this->get('/settings/two-factor')->assertOk();

    $other('perangkat-lain');
    $before = session()->getId();
    $this->delete('/user/two-factor-authentication')->assertRedirect();
    expect($user->fresh()->hasConfirmedTwoFactor())->toBeFalse()
        ->and(session()->getId())->not->toBe($before)
        ->and(DB::table('sessions')->where('id', 'perangkat-lain')->exists())->toBeFalse();
    $this->get('/settings/two-factor')->assertOk();
})->group('T-SEC-03');

test('JOGJA-DEF-013 the password confirmation is limited to 6 attempts a minute per user, then 429 with the waiting time', function () {
    $user = User::factory()->admin()->create();
    $this->actingAs($user);
    foreach (range(1, 6) as $_) {
        $this->post('/user/confirm-password', ['password' => 'salah-sekali'])->assertSessionHasErrors('password');
    }

    $this->post('/user/confirm-password', ['password' => 'password'])->assertStatus(429)->assertHeader('Retry-After');
    expect(session('auth.password_confirmed_at'))->toBeNull();

    // Another user keeps their own count, and after the minute the right password passes.
    $this->actingAs(User::factory()->admin()->create())->post('/user/confirm-password', ['password' => 'password'])->assertSessionHasNoErrors();
    $this->actingAs($user);
    $this->travel(61)->seconds();
    $this->post('/user/confirm-password', ['password' => 'password'])->assertSessionHasNoErrors();
    expect(session('auth.password_confirmed_at'))->not->toBeNull();
})->group('T-SEC-03');
