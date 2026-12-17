<?php

use App\Backup\BackupHealth;
use App\Backup\Volume;
use App\Domain\Dashboard\Attention;
use App\Models\Company;
use App\Models\User;
use App\Ops\SystemRuns;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\BackupFixtures;

/*
| T-BAK-01 and T-OPS-03 (docs/10 §6, §7, docs/05 §6): what S-76 and the owner's *Perlu perhatian* say about the backups, from one
| list of reasons: no key, a failed or missing backup, an external copy older than 7 days or never confirmed, a low disk and a
| recovery that needs the operator or waits to be closed. A line opens S-76; the S15 lines keep their text and stay plain text.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->company = Company::factory()->create();
    $this->owner = User::factory()->owner()->create();
});

afterEach(function () {
    app()['env'] = 'testing';
});

function s76Lines(): array
{
    return collect(Attention::lines([test()->company->id], []))->keyBy('key')->all();
}

function s76Run(string $task, bool $ok, string $finishedAt): void
{
    DB::table('system_runs')->insert(['task' => $task, 'started_at' => $finishedAt, 'finished_at' => $finishedAt, 'ok' => $ok, 'message' => $ok ? null : 'gagal']);
}

test('T-BAK-01 an external copy older than 7 days, or none yet, is a line of Beranda in production that opens S-76', function () {
    // Nothing to copy yet: no line, in any environment.
    app()['env'] = 'production';
    expect(s76Lines())->toHaveKey('backup_missing')->not->toHaveKey('external_copy_never')->not->toHaveKey('external_copy_old');

    $package = BackupFixtures::package('daily', now()->subHours(2));
    $lines = s76Lines();
    expect($lines['external_copy_never'])->toMatchArray(['text' => 'Belum ada salinan eksternal yang dikonfirmasi', 'href' => '/settings/backups', 'count' => 1, 'amount' => null]);

    // Confirmed 8 days ago: *Salinan eksternal terakhir 8 hari lalu*; 7 days is still inside the limit.
    $package->forceFill(['copy_state' => 'confirmed', 'copy_confirmed_at' => now()->subDays(8), 'copy_matched_at' => now()->subDays(8), 'copy_written_at' => now()->subDays(8)])->save();
    expect(s76Lines()['external_copy_old'])->toMatchArray(['text' => 'Salinan eksternal terakhir 8 hari lalu', 'href' => '/settings/backups'])->and(s76Lines())->not->toHaveKey('external_copy_never');
    $package->forceFill(['copy_confirmed_at' => now()->subDays(7)->subHours(5)])->save();
    expect(s76Lines())->not->toHaveKey('external_copy_old');
    $package->forceFill(['copy_confirmed_at' => now()->subDays(3)])->save();
    expect(s76Lines())->not->toHaveKey('external_copy_old')->not->toHaveKey('external_copy_never');

    // A development or test installation has no scheduler and no habit of copying: no line outside production.
    $package->forceFill(['copy_state' => 'none', 'copy_confirmed_at' => null, 'copy_matched_at' => null, 'copy_written_at' => null])->save();
    app()['env'] = 'testing';
    expect(s76Lines())->not->toHaveKey('external_copy_never');
})->group('T-BAK-01');

test('T-BAK-01 a low backup disk is a line in production and a recovery that needs the operator or waits to be closed is one anywhere', function () {
    app()['env'] = 'production';
    config(['ops.backups.keep_free_percent' => 20]);
    Volume::fake(30_000_000_000, 100_000_000_000);
    expect(s76Lines())->not->toHaveKey('backup_disk_low');

    // Under 20 % free, and (with a package) under 3 times the newest package.
    Volume::fake(1_000_000_000, 100_000_000_000);
    expect(s76Lines()['backup_disk_low']['text'])->toBe('Ruang disk cadangan menipis: sisa 954 MB')->and(s76Lines()['backup_disk_low']['href'])->toBe('/settings/backups');
    config(['ops.backups.keep_free_percent' => 0]);
    Volume::fake(5_000_000_000, 100_000_000_000);
    BackupFixtures::package('daily', now()->subHours(2), 2000);
    expect(s76Lines())->not->toHaveKey('backup_disk_low');
    Volume::fake(5000, 100_000_000_000);
    expect(s76Lines())->toHaveKey('backup_disk_low');
    Volume::fake(null);

    app()['env'] = 'testing';
    expect(s76Lines())->not->toHaveKey('backup_disk_low')->not->toHaveKey('recovery_attention');
    BackupFixtures::recovery('20260601020000', 'attention');
    expect(s76Lines()['recovery_attention'])->toMatchArray(['text' => 'Pemulihan perlu tindakan operator', 'href' => '/settings/backups']);
    BackupFixtures::recovery('20260602020000', 'awaiting_close');
    expect(s76Lines()['recovery_awaiting_close'])->toMatchArray(['text' => 'Pemulihan menunggu penutupan: backup terjadwal ditangguhkan', 'href' => '/settings/backups']);
    // A finished or failed one is not a line.
    BackupFixtures::recovery('20260603020000', 'closed');
    BackupFixtures::recovery('20260604020000', 'failed');
    expect(array_keys(array_filter(s76Lines(), fn ($line) => str_starts_with($line['key'], 'recovery_'))))->toEqualCanonicalizing(['recovery_attention', 'recovery_awaiting_close']);
})->group('T-BAK-01');

test('T-BAK-01 the health of S-76 is Sehat, Perlu perhatian or Gagal with the reason, from the same list', function () {
    $health = fn () => BackupHealth::summary();
    // No key blocks every backup, in every environment.
    expect($health())->toMatchArray(['level' => 'attention', 'label' => 'Perlu perhatian'])->and($health()['reasons'][0]['key'])->toBe('backup_no_key');

    BackupFixtures::recipient();
    BackupFixtures::package('daily', now()->subHours(30));
    expect($health())->toBe(['level' => 'healthy', 'label' => 'Sehat', 'reasons' => []]);

    // Production adds what is expected there: a backup in 26 hours and an external copy.
    app()['env'] = 'production';
    $keys = array_column($health()['reasons'], 'key');
    expect($keys)->toBe(['backup_missing', 'external_copy_never'])->and($health()['level'])->toBe('attention');
    // docs/10 §8.2: a verified package newer than 26 hours is a backup, with or without a run on record (a restored
    // database knows no finished run of the package it came from, LJ-024); so is a successful run.
    BackupFixtures::package('daily', now()->subHours(2));
    expect(array_column($health()['reasons'], 'key'))->toBe(['external_copy_never']);
    s76Run('backup', true, now()->subHours(3)->toDateTimeString());
    expect(array_column($health()['reasons'], 'key'))->toBe(['external_copy_never']);

    // A failed backup is *Gagal* until a later one succeeds; so is a recovery that needs the operator.
    s76Run('backup', false, now()->subHour()->toDateTimeString());
    expect($health()['level'])->toBe('failed')->and($health()['label'])->toBe('Gagal')->and(array_column($health()['reasons'], 'text'))->toContain('Cadangan terakhir gagal');
    s76Run('backup', true, now()->subMinutes(5)->toDateTimeString());
    expect($health()['level'])->toBe('attention');
    BackupFixtures::recovery('20260601020000', 'attention');
    expect($health()['level'])->toBe('failed')->and(array_column($health()['reasons'], 'key'))->toContain('recovery_attention');

    // The S-76 page carries the same summary.
    $this->actingAs($this->owner)->get('/settings/backups')->assertInertia(fn ($p) => $p->where('health.level', 'failed')->where('health.label', 'Gagal'));
})->group('T-BAK-01');

test('T-BAK-01 the Beranda of the Owner shows these lines as links and the S15 lines stay plain text', function () {
    app()['env'] = 'production';
    BackupFixtures::recipient();
    BackupFixtures::package('daily', now()->subHours(2));
    s76Run('backup', false, now()->subHours(2)->toDateTimeString());
    s76Run('prune', false, now()->subHours(1)->toDateTimeString());

    $lines = collect($this->actingAs($this->owner)->get('/dashboard')->assertOk()->inertiaProps('attention'))->keyBy('key');
    expect($lines->keys()->all())->toBe(['backup_failed', 'run_failed_prune', 'external_copy_never'])
        ->and($lines['backup_failed']['href'])->toBeNull()->and($lines['run_failed_prune']['href'])->toBeNull()
        ->and($lines['external_copy_never']['href'])->toBe('/settings/backups');
})->group('T-BAK-01');

test('T-BAK-01 retention or skipped failures do not mark backup failed and an older failed run is superseded by a newer verified package', function () {
    app()['env'] = 'production';
    BackupFixtures::recipient();

    // A failed backup run older than the newest verified package does not raise backup_failed on health, Beranda or lastBackup.
    s76Run(SystemRuns::BACKUP, false, now()->subHours(5)->toDateTimeString());
    $package = BackupFixtures::package('daily', now()->subHours(2));
    s76Run(SystemRuns::RETENTION, false, now()->subHour()->toDateTimeString());
    s76Run(SystemRuns::BACKUP_SKIPPED, false, now()->subMinutes(30)->toDateTimeString());

    $health = BackupHealth::summary();
    expect($health['level'])->toBe('attention')
        ->and(array_column($health['reasons'], 'key'))->toBe(['external_copy_never'])
        ->and(s76Lines())->not->toHaveKey('backup_failed');

    $this->actingAs($this->owner)->get('/settings/backups')->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('health.level', 'attention')
            ->where('lastBackup.ok', true)
            ->where('lastBackup.finishedAt', $package->created_at->toIso8601String())
            ->where('lastBackup.message', $package->file_name));
})->group('T-BAK-01');

test('T-BAK-01 after recovery with no finished backup run the lastBackup card matches the newest verified package', function () {
    app()['env'] = 'production';
    BackupFixtures::recipient();
    $package = BackupFixtures::package('daily', now()->subHours(3));
    BackupFixtures::recovery('20260602020000', 'awaiting_close');

    $health = BackupHealth::summary();
    $reasons = collect($health['reasons'])->keyBy('key');
    expect($reasons->has('recovery_awaiting_close'))->toBeTrue()
        ->and($reasons['recovery_awaiting_close']['text'])->toBe('Pemulihan menunggu penutupan: backup terjadwal ditangguhkan');

    $this->actingAs($this->owner)->get('/settings/backups')->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('lastBackup.ok', true)
            ->where('lastBackup.finishedAt', $package->created_at->toIso8601String())
            ->where('lastBackup.message', $package->file_name));
})->group('T-BAK-01');
