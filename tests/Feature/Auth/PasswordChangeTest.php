<?php

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/* T-AUTH-03 Forced and voluntary password change, profile (A-AUTH-04, A-AUTH-05, A-AUTH-08). */

function seedSession(int $userId, string $id): void
{
    DB::table('sessions')->insert(['id' => $id, 'user_id' => $userId, 'payload' => '', 'last_activity' => time()]);
}

test('a user who must change the password is sent to S-03 from every route except sign-out', function () {
    $user = User::factory()->admin()->mustChangePassword()->create();
    $this->actingAs($user);

    foreach (['/dashboard', '/settings/profile', '/settings/password', '/settings/two-factor'] as $uri) {
        $this->get($uri)->assertRedirect('/account/password/new');
    }
    $this->put('/settings/password', [])->assertRedirect('/account/password/new');
    $this->get('/account/password/new')->assertOk()->assertInertia(fn ($page) => $page->component('auth/new-password')
        ->where('auth.capabilities', [])->where('companies', [])->where('workspace.recent', [])->where('companyFilter', null));
    $this->post('/logout')->assertRedirect('/');
})->group('T-AUTH-03');

test('the new password has at least 10 characters, is confirmed and differs from the temporary one', function () {
    $user = User::factory()->admin()->mustChangePassword()->create(['password' => 'sementara-123']);
    $this->actingAs($user);

    $this->put('/account/password/new', ['password' => 'pendek', 'password_confirmation' => 'pendek'])->assertSessionHasErrors('password');
    $this->put('/account/password/new', ['password' => 'panjang-sekali-1', 'password_confirmation' => 'beda-sekali-12'])->assertSessionHasErrors('password');
    $this->put('/account/password/new', ['password' => 'sementara-123', 'password_confirmation' => 'sementara-123'])
        ->assertSessionHasErrors(['password' => 'Kata sandi baru harus berbeda dari kata sandi sementara.']);
    expect($user->fresh()->must_change_password)->toBeTrue();
})->group('T-AUTH-03');

test('saving the new password clears the flag, ends other sessions and continues to Beranda', function () {
    config(['session.driver' => 'database']);
    $user = User::factory()->admin()->mustChangePassword()->create();
    seedSession($user->id, 'perangkat-lama');
    $this->actingAs($user)->get('/account/password/new');

    $this->put('/account/password/new', ['password' => 'kata-sandi-baru-1', 'password_confirmation' => 'kata-sandi-baru-1'])
        ->assertRedirect('/dashboard');

    $user->refresh();
    expect($user->must_change_password)->toBeFalse()
        ->and(Hash::check('kata-sandi-baru-1', $user->password))->toBeTrue()
        ->and(DB::table('sessions')->where('id', 'perangkat-lama')->exists())->toBeFalse()
        ->and(ActivityLog::query()->where('action', 'A-AUTH-04')->exists())->toBeTrue();
    $this->get('/dashboard')->assertOk();
    $this->get('/account/password/new')->assertRedirect('/dashboard');
})->group('T-AUTH-03');

test('an owner continues from the new password to the mandatory 2FA setup', function () {
    $owner = User::factory()->mustChangePassword()->create(['role' => 'owner']);
    $this->actingAs($owner);

    $this->put('/account/password/new', ['password' => 'kata-sandi-baru-1', 'password_confirmation' => 'kata-sandi-baru-1'])
        ->assertRedirect('/dashboard');
    $this->get('/dashboard')->assertRedirect('/settings/two-factor');
})->group('T-AUTH-03');

test('changing the password needs the current one and ends the other sessions', function () {
    config(['session.driver' => 'database']);
    $user = User::factory()->admin()->create();
    seedSession($user->id, 'perangkat-lain');
    $this->actingAs($user);

    $this->put('/settings/password', ['current_password' => 'salah-sekali', 'password' => 'kata-sandi-baru-1', 'password_confirmation' => 'kata-sandi-baru-1'])
        ->assertSessionHasErrors('current_password');
    expect(DB::table('sessions')->where('id', 'perangkat-lain')->exists())->toBeTrue();

    $this->put('/settings/password', ['current_password' => 'password', 'password' => 'kata-sandi-baru-1', 'password_confirmation' => 'kata-sandi-baru-1'])
        ->assertSessionHasNoErrors();
    expect(DB::table('sessions')->where('id', 'perangkat-lain')->exists())->toBeFalse()
        ->and(ActivityLog::query()->where('action', 'A-AUTH-05')->exists())->toBeTrue();
})->group('T-AUTH-03');

test('profile: the name is required and the e-mail is unique regardless of letter case', function () {
    User::factory()->admin()->create(['email' => 'dipakai@example.test']);
    $user = User::factory()->admin()->create(['name' => 'Nama Lama']);
    $this->actingAs($user);

    $this->patch('/settings/profile', ['name' => '', 'email' => $user->email])->assertSessionHasErrors('name');
    $this->patch('/settings/profile', ['name' => 'Nama', 'email' => 'Dipakai@Example.test'])
        ->assertSessionHasErrors(['email' => 'Email sudah dipakai.']);

    $this->patch('/settings/profile', ['name' => 'Nama Baru', 'email' => $user->email])->assertSessionHasNoErrors();
    $entry = ActivityLog::query()->where('action', 'A-AUTH-08')->sole();
    expect($entry->changes)->toBe(['name' => ['Nama Lama', 'Nama Baru']]);
})->group('T-AUTH-03');

test('JOGJA-GAP-030 changing the sign-in e-mail needs a password confirmation within 15 minutes; the name alone does not', function () {
    $user = User::factory()->admin()->create(['name' => 'Nama Lama', 'email' => 'lama@example.test']);
    $this->actingAs($user);
    $change = ['name' => 'Nama Baru', 'email' => 'baru@example.test'];

    $this->from('/settings/profile')->patch('/settings/profile', $change)->assertRedirect('/user/confirm-password');
    expect($user->fresh()->only(['name', 'email']))->toBe(['name' => 'Nama Lama', 'email' => 'lama@example.test'])
        ->and(ActivityLog::query()->where('action', 'A-AUTH-08')->exists())->toBeFalse();
    $this->withSession(['auth.password_confirmed_at' => time() - 901])->patch('/settings/profile', $change)->assertRedirect('/user/confirm-password');
    expect($user->fresh()->email)->toBe('lama@example.test');

    $this->patch('/settings/profile', ['name' => 'Nama Baru', 'email' => 'lama@example.test'])->assertSessionHasNoErrors()->assertRedirect('/settings/profile');
    expect($user->fresh()->name)->toBe('Nama Baru');

    $this->withSession(['auth.password_confirmed_at' => time()])->patch('/settings/profile', $change)
        ->assertSessionHasNoErrors()->assertRedirect('/settings/profile');
    expect($user->fresh()->email)->toBe('baru@example.test')
        ->and(ActivityLog::query()->where('action', 'A-AUTH-08')->latest('id')->first()->changes)->toBe(['email' => ['lama@example.test', 'baru@example.test']]);
})->group('T-AUTH-03');
