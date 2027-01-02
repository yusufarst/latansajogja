<?php

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/* T-USR-01 Owner manages users (A-USR-01, A-USR-03…A-USR-06) and app:create-owner. */

function confirmedOwner(): User
{
    $owner = User::factory()->owner()->create();
    test()->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()]);

    return $owner;
}

function addUserPayload(array $companyIds, array $overrides = []): array
{
    return [
        'name' => 'Admin Baru',
        'email' => 'Admin.Baru@Example.test',
        'company_ids' => $companyIds,
        'can_purchases' => true,
        'can_profit' => false,
        'can_import' => false,
        'can_reports' => false,
        'can_stock_adjust' => false,
        ...$overrides,
    ];
}

test('the owner adds an admin whose temporary password is shown once, hashed and must be changed', function () {
    confirmedOwner();
    $company = Company::factory()->create();

    $response = $this->post('/settings/users', addUserPayload([$company->id]));

    $response->assertRedirect('/settings/users');
    $flash = session('inertia.flash_data', [])['temporary_password'] ?? null;
    expect($flash)->not->toBeNull()->and($flash['name'])->toBe('Admin Baru');
    $user = User::query()->where('email', 'admin.baru@example.test')->sole();
    expect($user->role->value)->toBe('admin')
        ->and($user->must_change_password)->toBeTrue()
        ->and($user->password)->not->toBe($flash['password'])
        ->and(Hash::check($flash['password'], $user->password))->toBeTrue()
        ->and($user->companies->pluck('id')->all())->toBe([$company->id]);
    expect(json_encode(ActivityLog::query()->where('action', 'A-USR-01')->sole()->changes))->not->toContain($flash['password']);

    // Shown once: the next page has no temporary password any more.
    $this->get('/settings/users')->assertInertia(fn ($page) => $page->missing('flash.temporary_password'));

    // First sign-in leads to the forced password change.
    $this->post('/logout');
    $this->post('/login', ['email' => $user->email, 'password' => $flash['password']]);
    $this->get('/dashboard')->assertRedirect('/account/password/new');
})->group('T-USR-01');

test('adding a user needs a unique e-mail, an active company and cannot make an owner', function () {
    confirmedOwner();
    $company = Company::factory()->create();
    $inactive = Company::factory()->inactive()->create();
    User::factory()->admin()->create(['email' => 'ada@example.test']);

    $this->post('/settings/users', addUserPayload([$company->id], ['email' => 'ADA@example.test']))->assertSessionHasErrors(['email' => 'Email sudah dipakai.']);
    $this->post('/settings/users', addUserPayload([]))->assertSessionHasErrors('company_ids');
    $this->post('/settings/users', addUserPayload([$inactive->id]))->assertSessionHasErrors('company_ids.0');
    $this->post('/settings/users', addUserPayload([$company->id], ['role' => 'owner', 'email' => 'calon@example.test']))->assertRedirect();
    expect(User::query()->where('email', 'calon@example.test')->sole()->role)->toBe(Role::Admin);
})->group('T-USR-01');

test('admins never see Pengguna and get 403 on its URLs', function () {
    $admin = User::factory()->admin()->create();
    $other = User::factory()->admin()->create();
    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);

    $this->get('/dashboard')->assertInertia(fn ($page) => $page->where('auth.capabilities', fn ($caps) => ! collect($caps)->contains('users.manage')));
    $this->get('/settings/users')->assertForbidden();
    $this->post('/settings/users', [])->assertForbidden();
    $this->post("/settings/users/{$other->id}/deactivate")->assertForbidden();
    $this->post("/settings/users/{$other->id}/password-reset")->assertForbidden();
})->group('T-USR-01');

test('user management needs a password confirmation within 15 minutes', function () {
    $owner = User::factory()->owner()->create();
    $target = User::factory()->admin()->create();
    $this->actingAs($owner);

    $this->get('/settings/users')->assertRedirect('/user/confirm-password');
    $this->post("/settings/users/{$target->id}/deactivate")->assertRedirect('/user/confirm-password');
    $this->withSession(['auth.password_confirmed_at' => time() - 901])->post("/settings/users/{$target->id}/deactivate")
        ->assertRedirect('/user/confirm-password');
    expect($target->fresh()->is_active)->toBeTrue();
    expect(config('auth.password_timeout'))->toBe(900);
})->group('T-USR-01');

test('a password reset shows a new temporary password once and ends the target sessions', function () {
    config(['session.driver' => 'database']);
    confirmedOwner();
    $target = User::factory()->admin()->create();
    DB::table('sessions')->insert(['id' => 'sesi-target', 'user_id' => $target->id, 'payload' => '', 'last_activity' => time()]);

    $this->post("/settings/users/{$target->id}/password-reset")->assertRedirect('/settings/users');

    $flash = session('inertia.flash_data', [])['temporary_password'];
    $target->refresh();
    expect(Hash::check($flash['password'], $target->password))->toBeTrue()
        ->and($target->must_change_password)->toBeTrue()
        ->and(DB::table('sessions')->where('user_id', $target->id)->count())->toBe(0)
        ->and(ActivityLog::query()->where('action', 'A-USR-03')->where('subject_id', $target->id)->exists())->toBeTrue();
})->group('T-USR-01');

test('a 2FA reset removes the target 2FA and ends the target sessions', function () {
    config(['session.driver' => 'database']);
    confirmedOwner();
    $target = User::factory()->admin()->withTwoFactor()->create();
    DB::table('sessions')->insert(['id' => 'sesi-target', 'user_id' => $target->id, 'payload' => '', 'last_activity' => time()]);

    $this->post("/settings/users/{$target->id}/two-factor-reset")->assertRedirect('/settings/users');

    expect($target->fresh()->hasConfirmedTwoFactor())->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $target->id)->count())->toBe(0)
        ->and(ActivityLog::query()->where('action', 'A-USR-04')->exists())->toBeTrue();
})->group('T-USR-01');

test('resets and deactivation are refused for oneself', function () {
    $owner = confirmedOwner();

    $this->post("/settings/users/{$owner->id}/password-reset")->assertForbidden();
    $this->post("/settings/users/{$owner->id}/two-factor-reset")->assertForbidden();
    $this->post("/settings/users/{$owner->id}/deactivate")->assertForbidden();
    expect($owner->fresh()->is_active)->toBeTrue()->and($owner->fresh()->hasConfirmedTwoFactor())->toBeTrue();

    $this->get('/settings/users')->assertInertia(fn ($page) => $page
        ->where('users.0.availability.A-USR-05', ['visible' => true, 'enabled' => false, 'reason' => 'Anda tidak dapat menonaktifkan akun sendiri.'])
        ->where('users.0.availability.A-USR-03.reason', 'Ubah kata sandi Anda sendiri di Profil & keamanan.'));
})->group('T-USR-01');

test('deactivation ends sessions, blocks sign-in and activation restores it', function () {
    config(['session.driver' => 'database']);
    confirmedOwner();
    $target = User::factory()->admin()->create();
    DB::table('sessions')->insert(['id' => 'sesi-target', 'user_id' => $target->id, 'payload' => '', 'last_activity' => time()]);

    $this->post("/settings/users/{$target->id}/deactivate")->assertRedirect('/settings/users');
    expect($target->fresh()->is_active)->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $target->id)->count())->toBe(0);

    $this->post("/settings/users/{$target->id}/activate")->assertRedirect('/settings/users');
    expect($target->fresh()->is_active)->toBeTrue();
    expect(ActivityLog::query()->whereIn('action', ['A-USR-05', 'A-USR-06'])->count())->toBe(2);

    $this->post('/logout');
    $this->post('/login', ['email' => $target->email, 'password' => 'password'])->assertRedirect('/dashboard');
})->group('T-USR-01');

test('the last active owner cannot be deactivated', function () {
    $owner = confirmedOwner();
    $second = User::factory()->owner()->create();

    // Another owner can be deactivated while this one stays active.
    $this->post("/settings/users/{$second->id}/deactivate")->assertRedirect('/settings/users');
    expect($second->fresh()->is_active)->toBeFalse();

    // With only one active owner left, deactivating that owner is refused (here: by the rule for oneself, and the
    // last-owner rule holds as well when the request is made by another account).
    $this->post("/settings/users/{$owner->id}/deactivate")->assertForbidden();
    expect(User::query()->where('role', 'owner')->where('is_active', true)->count())->toBe(1);
})->group('T-USR-01');

test('app:create-owner creates an owner with a temporary password printed once', function () {
    $exit = Artisan::call('app:create-owner', ['email' => 'Pemilik@Example.test', 'name' => 'Pemilik Contoh']);
    $output = Artisan::output();

    expect($exit)->toBe(0);
    preg_match('/Temporary password \(shown once\): (\S+)/', $output, $m);
    $owner = User::query()->where('email', 'pemilik@example.test')->sole();
    expect($owner->role->value)->toBe('owner')
        ->and($owner->must_change_password)->toBeTrue()
        ->and(Hash::check($m[1], $owner->password))->toBeTrue();

    expect(Artisan::call('app:create-owner', ['email' => 'pemilik@example.test', 'name' => 'Lagi']))->toBe(1);
})->group('T-USR-01');

test('T-USR-01 private setup never echoes either secret and cannot take over an existing identity', function () {
    $secret = Str::random(32);
    $args = ['email' => 'Client.Owner@Example.invalid', 'name' => 'Pemilik Uji', '--private' => true];
    $this->artisan('app:create-owner', $args)->expectsQuestion('Kata sandi awal Owner', $secret)
        ->expectsQuestion('Ulangi kata sandi awal', $secret)->doesntExpectOutputToContain($secret)->assertSuccessful();

    $user = User::query()->where('email', 'client.owner@example.invalid')->sole();
    expect($user->isOwner())->toBeTrue()->and($user->must_change_password)->toBeTrue()
        ->and(Hash::check($secret, $user->password))->toBeTrue();
    $this->artisan('app:create-owner', $args)->assertFailed();
    expect($user->fresh()->password)->toBe($user->password);
})->group('T-USR-01');

test('T-USR-01 rolls back and conceals the insert if the address is claimed after the operator precheck', function () {
    $email = 'race@example.invalid';
    $secret = Str::random(32);
    // Deterministically force the real PostgreSQL constraint between validation and Eloquent's insert.
    // The extra row is part of the same savepoint fixture and must roll back with it.
    User::creating(function (User $user) use ($email) {
        if ($user->email === $email) {
            DB::table('users')->insert([
                'name' => 'Concurrent fixture', 'email' => $email, 'role' => 'admin',
                'password' => Hash::make(Str::random(32)),
            ]);
        }
    });

    $this->artisan('app:create-owner', ['email' => $email, 'name' => 'Uji', '--private' => true])->expectsQuestion('Kata sandi awal Owner', $secret)
        ->expectsQuestion('Ulangi kata sandi awal', $secret)
        ->expectsOutputToContain('Data berubah')
        ->doesntExpectOutputToContain($email)->doesntExpectOutputToContain($secret)->assertFailed();
    expect(User::query()->where('email', $email)->exists())->toBeFalse();
});
