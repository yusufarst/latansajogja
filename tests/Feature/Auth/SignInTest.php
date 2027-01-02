<?php

use App\Models\ActivityLog;
use App\Models\User;

/*
| T-AUTH-01 Sign-in and sign-out (A-AUTH-01, A-AUTH-03). Session regeneration and throttling are also covered in
| tests/Feature/Security/SessionCsrfThrottleTest.php (T-SEC-03).
*/

test('a wrong password and an unknown e-mail give the same message and keep the e-mail', function () {
    $user = User::factory()->admin()->create(['email' => 'admin@example.test']);

    $wrong = $this->from('/login')->post('/login', ['email' => 'admin@example.test', 'password' => 'salah-sekali']);
    $wrong->assertRedirect('/login')->assertSessionHasErrors(['email' => __('auth.failed')])->assertSessionHasInput('email', 'admin@example.test');

    $unknown = $this->from('/login')->post('/login', ['email' => 'tidak-ada@example.test', 'password' => 'salah-sekali']);
    $unknown->assertSessionHasErrors(['email' => __('auth.failed')]);
    $this->assertGuest();
})->group('T-AUTH-01');

test('the e-mail is matched regardless of letter case', function () {
    User::factory()->admin()->create(['email' => 'admin@example.test']);

    $this->post('/login', ['email' => 'Admin@Example.TEST', 'password' => 'password'])->assertRedirect('/dashboard');
    $this->assertAuthenticated();
})->group('T-AUTH-01');

test('an inactive account is named only after a correct password', function () {
    User::factory()->admin()->inactive()->create(['email' => 'nonaktif@example.test']);

    $this->post('/login', ['email' => 'nonaktif@example.test', 'password' => 'salah-sekali'])
        ->assertSessionHasErrors(['email' => __('auth.failed')]);
    $this->post('/login', ['email' => 'nonaktif@example.test', 'password' => 'password'])
        ->assertSessionHasErrors(['email' => 'Akun dinonaktifkan. Hubungi Owner.']);
    $this->assertGuest();
})->group('T-AUTH-01');

test('a sign-in records the time and an activity entry with the IP address', function () {
    $user = User::factory()->admin()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');

    $user->refresh();
    expect($user->last_sign_in_at)->not->toBeNull()
        ->and($user->version)->toBe(1);
    $entry = ActivityLog::query()->where('action', 'A-AUTH-01')->sole();
    expect($entry->user_id)->toBe($user->id)->and($entry->ip_address)->toBe('127.0.0.1');
})->group('T-AUTH-01');

test('an open session of a deactivated user ends on its next request', function () {
    $user = User::factory()->admin()->create();
    $this->actingAs($user)->get('/dashboard')->assertOk();

    $user->forceFill(['is_active' => false])->save();

    $this->get('/dashboard')->assertRedirect('/login')->assertSessionHasErrors(['email' => 'Akun dinonaktifkan. Hubungi Owner.']);
    $this->assertGuest();
})->group('T-AUTH-01');

test('the redirect after sign-in goes only to a same-site GET path and never replays a POST', function () {
    $user = User::factory()->admin()->create();

    $this->get('/settings/profile')->assertRedirect('/login');
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(url('/settings/profile'));
    $this->post('/logout');

    // A POST started while signed out is not remembered as the place to return to.
    $this->from('/login')->patch('/settings/profile', ['name' => 'Baru', 'email' => $user->email])->assertRedirect('/login');
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(url('/login'));
    expect($user->fresh()->name)->not->toBe('Baru');
})->group('T-AUTH-01');

test('a wrong password is refused on password confirmation too', function () {
    $user = User::factory()->admin()->create();

    $this->actingAs($user)->post('/user/confirm-password', ['password' => 'salah-sekali'])->assertSessionHasErrors('password');
    expect(session('auth.password_confirmed_at'))->toBeNull();
})->group('T-AUTH-01');

test('sign-out invalidates the session and authenticated pages are not cached', function () {
    $user = User::factory()->admin()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->get('/dashboard')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $sessionId = session()->getId();
    $token = session()->token();

    $this->post('/logout')->assertRedirect('/');

    $this->assertGuest();
    expect(session()->getId())->not->toBe($sessionId)
        ->and(session()->token())->not->toBe($token);
    $this->get('/dashboard')->assertRedirect('/login');
})->group('T-AUTH-01');

it('rejects missing, legacy-only and malformed email fields without starting a session', function () {
    foreach ([['username' => 'legacy'], ['email' => ['unexpected']]] as $input) {
        $this->post('/login', $input + ['password' => 'invalid-test-value'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }
});
