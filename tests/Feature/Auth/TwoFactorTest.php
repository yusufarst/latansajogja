<?php

use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\User;
use Laravel\Fortify\Features;
use PragmaRX\Google2FA\Google2FA;

/* T-AUTH-02 Two-step verification (A-AUTH-02, A-AUTH-06, A-AUTH-07, A-AUTH-09; Q-15 owner 2FA mandatory). */

function userWithTotp(array $state = []): array
{
    $g = app(Google2FA::class);
    $secret = $g->generateSecretKey();
    $user = User::factory()->admin()->create([
        'two_factor_secret' => encrypt($secret),
        'two_factor_recovery_codes' => encrypt(json_encode(['kode-pulih-satu', 'kode-pulih-dua'])),
        'two_factor_confirmed_at' => now(),
        ...$state,
    ]);

    return [$user, $secret, $g];
}

test('a valid code completes the sign-in and a wrong code is refused', function () {
    [$user, $secret, $g] = userWithTotp();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/two-factor-challenge');
    $this->assertGuest();
    $this->post('/two-factor-challenge', ['code' => '000000'])->assertSessionHasErrors('code');
    $this->assertGuest();

    $this->post('/two-factor-challenge', ['code' => $g->getCurrentOtp($secret)])->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
})->group('T-AUTH-02');

test('a recovery code passes once and is consumed', function () {
    [$user] = userWithTotp();

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->post('/two-factor-challenge', ['recovery_code' => 'kode-pulih-satu'])->assertRedirect('/dashboard');
    $this->post('/logout');

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->post('/two-factor-challenge', ['recovery_code' => 'kode-pulih-satu'])->assertSessionHasErrors('recovery_code');
    $this->assertGuest();
    // Fortify replaces a used code with a fresh one.
    expect($user->fresh()->recoveryCodes())->not->toContain('kode-pulih-satu')->toContain('kode-pulih-dua')->toHaveCount(2);
})->group('T-AUTH-02');

test('enabling 2FA and viewing recovery codes need a password confirmation', function () {
    $user = User::factory()->admin()->create();
    $this->actingAs($user);

    $this->get('/settings/two-factor')->assertRedirect('/user/confirm-password');
    $this->post('/user/two-factor-authentication')->assertRedirect('/user/confirm-password');

    [$withTwoFactor] = userWithTotp();
    $this->actingAs($withTwoFactor)->get('/user/two-factor-recovery-codes')->assertRedirect('/user/confirm-password');
    $this->withSession(['auth.password_confirmed_at' => time()])->getJson('/user/two-factor-recovery-codes')
        ->assertOk()->assertJsonCount(2);
})->group('T-AUTH-02');

test('2FA is enabled only after a confirming code, and confirming is logged', function () {
    $user = User::factory()->admin()->create();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

    $this->post('/user/two-factor-authentication')->assertRedirect();
    $user->refresh();
    expect($user->two_factor_secret)->not->toBeNull()->and($user->two_factor_confirmed_at)->toBeNull();

    $this->post('/user/confirmed-two-factor-authentication', ['code' => '000000'])
        ->assertSessionHasErrorsIn('confirmTwoFactorAuthentication', 'code');
    $secret = decrypt($user->two_factor_secret);
    $this->post('/user/confirmed-two-factor-authentication', ['code' => app(Google2FA::class)->getCurrentOtp($secret)]);

    expect($user->fresh()->two_factor_confirmed_at)->not->toBeNull()
        ->and(ActivityLog::query()->where('action', 'A-AUTH-06')->where('subject_id', $user->id)->exists())->toBeTrue();
})->group('T-AUTH-02');

test('an owner without confirmed 2FA is sent to set it up from every route except sign-out', function () {
    $owner = User::factory()->create(['role' => 'owner']);
    Company::factory()->create();
    $this->actingAs($owner);

    foreach (['/dashboard', '/settings/profile', '/settings/password', '/settings/users', '/account/password/new'] as $uri) {
        $this->get($uri)->assertRedirect('/settings/two-factor');
    }
    $this->patch('/settings/profile', ['name' => 'X', 'email' => $owner->email])->assertRedirect('/settings/two-factor');
    expect($owner->fresh()->name)->not->toBe('X');

    // The setup itself stays reachable.
    $this->get('/settings/two-factor')->assertRedirect('/user/confirm-password');
    $this->get('/user/confirm-password')->assertOk();
    $this->withSession(['auth.password_confirmed_at' => time()])->get('/settings/two-factor')->assertOk()
        ->assertInertia(fn ($p) => $p->where('auth.capabilities', [])->where('companies', [])
            ->where('workspace.active', null)->where('workspace.recent', [])->where('companyFilter', null));
    $this->post('/logout')->assertRedirect('/');
})->group('T-AUTH-02');

test('the owner cannot disable 2FA while it is mandatory; an admin can, and it is logged', function () {
    [$owner] = userWithTotp(['role' => 'owner']);
    $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
        ->from('/settings/two-factor')->delete('/user/two-factor-authentication')
        ->assertSessionHasErrors(['two_factor' => 'Verifikasi dua langkah wajib untuk Owner.']);
    expect($owner->fresh()->hasConfirmedTwoFactor())->toBeTrue();

    [$admin] = userWithTotp();
    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
        ->delete('/user/two-factor-authentication')->assertRedirect();
    expect($admin->fresh()->hasConfirmedTwoFactor())->toBeFalse()
        ->and(ActivityLog::query()->where('action', 'A-AUTH-07')->where('subject_id', $admin->id)->exists())->toBeTrue();
})->group('T-AUTH-02');

test('disabling 2FA needs a password confirmation', function () {
    [$admin] = userWithTotp();

    $this->actingAs($admin)->delete('/user/two-factor-authentication')->assertRedirect('/user/confirm-password');
    expect($admin->fresh()->hasConfirmedTwoFactor())->toBeTrue();
})->group('T-AUTH-02');

test('R1 signs in with a password and TOTP only: the passkey feature and its routes stay off (JOGJA-GAP-035)', function () {
    expect(Features::enabled(Features::passkeys()))->toBeFalse();

    $passkeyRoutes = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($route) => str_contains(strtolower($route->uri().' '.($route->getName() ?? '')), 'passkey'));

    expect($passkeyRoutes)->toBeEmpty();
})->group('T-AUTH-02');
