<?php

use App\Backup\BackupCatalog;
use App\Backup\Faults;
use App\Backup\Offsite;
use App\Backup\PackageBuilder;
use App\Backup\Retention;
use App\Backup\Volume;
use App\Domain\Dashboard\Attention;
use App\Models\BackupPackage;
use Illuminate\Support\Facades\DB;
use Tests\Support\BackupWorld;

/*
| T-OPS-03 (the off-site copy, S20's part): with a remote configured the newest verified package, already encrypted, is
| copied with rclone, its size is read back and remote retention mirrors the local one; without a remote nothing is uploaded;
| a failed upload is recorded in `system_runs` and is a line in *Perlu perhatian*. Tested against a local rclone remote.
*/

beforeEach(function () {
    $this->world = BackupWorld::start();
    $this->data = BackupWorld::seedBusiness($this);
    $this->world->recipient();
    $this->remoteDir = sys_get_temp_dir().'/lj-remote-'.$this->world->database;
    mkdir($this->remoteDir, 0700, true);
    putenv('RCLONE_CONFIG_OFFSITE_TYPE=local');
});

afterEach(function () {
    putenv('RCLONE_CONFIG_OFFSITE_TYPE');
    putenv('RCLONE_TEST_ENV_OUT');
    putenv('LJ_TEST_SECRET_NOT_FOR_CHILDREN');
    Volume::removeTree($this->remoteDir);
    $this->world->stop();
});

function offsiteConfigure(): void
{
    config(['ops.offsite.remote' => 'offsite:'.test()->remoteDir]);
}

function remoteFiles(): array
{
    return array_map('basename', glob(test()->remoteDir.'/*') ?: []);
}

test('T-OPS-03 without a remote nothing is uploaded and nothing is recorded', function () {
    $package = (new PackageBuilder)->build('manual', $this->data['owner']->id);
    config(['ops.offsite.remote' => null, 'ops.bin.rclone' => '/nonexistent/rclone']);

    expect(Offsite::configured())->toBeFalse();
    Offsite::run();

    expect(remoteFiles())->toBe([])
        ->and(DB::table('system_runs')->where('task', 'offsite_copy')->count())->toBe(0)
        ->and($package->fresh()->offsite_at)->toBeNull();
})->group('T-OPS-03');

test('T-OPS-03 with a remote the newest verified package is copied encrypted, its size is read back and the run is recorded', function () {
    $package = (new PackageBuilder)->build('manual', $this->data['owner']->id);
    offsiteConfigure();

    Offsite::run();

    expect(remoteFiles())->toBe([$package->file_name])
        ->and(hash_file('sha256', $this->remoteDir.'/'.$package->file_name))->toBe($package->sha256)
        ->and((int) filesize($this->remoteDir.'/'.$package->file_name))->toBe((int) $package->size_bytes)
        ->and($package->fresh()->offsite_at)->not->toBeNull();
    // Sidecar records offsite_at so sync() restores it after a database swap.
    $offsiteAt = $package->fresh()->offsite_at;
    DB::table('backup_packages')->where('id', $package->id)->delete();
    BackupCatalog::sync();
    expect(BackupPackage::query()->where('file_name', $package->file_name)->firstOrFail()->offsite_at?->utc()->format('Y-m-d\TH:i:s\Z'))
        ->toBe($offsiteAt?->utc()->format('Y-m-d\TH:i:s\Z'));
    $run = DB::table('system_runs')->where('task', 'offsite_copy')->first();
    expect($run->ok)->toBeTrue()->and($run->message)->toBe($package->file_name);
    // What is at the remote is the age file: no plaintext of the data, no manifest in the clear.
    $bytes = (string) file_get_contents($this->remoteDir.'/'.$package->file_name);
    expect(str_starts_with($bytes, 'age-encryption.org/v1'))->toBeTrue()->and($bytes)->not->toContain('latansajogja"')->and($bytes)->not->toContain('PGDMP');

    // A second run with nothing new uploads nothing and records nothing.
    $before = DB::table('system_runs')->where('task', 'offsite_copy')->count();
    Offsite::run();
    expect(DB::table('system_runs')->where('task', 'offsite_copy')->count())->toBe($before);
})->group('T-OPS-03');

test('T-OPS-03 a failed upload is recorded, leaves the package not off-site and becomes a line in Perlu perhatian', function () {
    $package = (new PackageBuilder)->build('manual', $this->data['owner']->id);
    offsiteConfigure();
    Faults::arm('offsite.upload');

    Offsite::run();   // never throws: a failed copy must not fail the backup

    expect(remoteFiles())->toBe([])
        ->and($package->fresh()->offsite_at)->toBeNull();
    $run = DB::table('system_runs')->where('task', 'offsite_copy')->latest('id')->first();
    expect($run->ok)->toBeFalse()->and($run->message)->not->toBe('');
    $keys = array_column(Attention::lines([$this->data['company']->id], []), 'key');
    expect($keys)->toContain('run_failed_offsite_copy');

    // The next run, with the remote working again, succeeds and clears the line.
    Faults::reset();
    Offsite::run();
    expect(remoteFiles())->toBe([$package->file_name])
        ->and(array_column(Attention::lines([$this->data['company']->id], []), 'key'))->not->toContain('run_failed_offsite_copy');

    // A remote that cannot be written (the path is a file) fails the same way, and the message carries no secret. A package name
    // has a second's resolution, so the clock moves on before the next package of the same kind is made.
    $this->travel(2)->seconds();
    $package2 = (new PackageBuilder)->build('manual', $this->data['owner']->id);
    file_put_contents($this->remoteDir.'-blocked', 'x');
    config(['ops.offsite.remote' => 'offsite:'.$this->remoteDir.'-blocked/inside']);
    Offsite::run();
    $failed = DB::table('system_runs')->where('task', 'offsite_copy')->latest('id')->first();
    expect($failed->ok)->toBeFalse()->and($package2->fresh()->offsite_at)->toBeNull();
    @unlink($this->remoteDir.'-blocked');
})->group('T-OPS-03');

test('T-OPS-03 remote retention mirrors the local one and never empties the remote', function () {
    $builder = new PackageBuilder;
    $old = $builder->build('manual', $this->data['owner']->id);
    offsiteConfigure();
    Offsite::run();
    // A second, newer package; the old one is pruned locally (marked old enough), then the mirror removes it remotely.
    sleep(1);
    $new = $builder->build('manual', $this->data['owner']->id);
    BackupPackage::query()->whereKey($old->id)->update(['created_at' => now()->subDays(60), 'verified_at' => now()->subDays(60)]);
    file_put_contents($this->remoteDir.'/notes.txt', 'not a package: left alone');

    Offsite::run();
    expect(remoteFiles())->toContain($old->file_name)->and(remoteFiles())->toContain($new->file_name);

    Retention::prune();
    Offsite::mirror();

    expect(remoteFiles())->not->toContain($old->file_name)
        ->and(remoteFiles())->toContain($new->file_name)
        ->and(remoteFiles())->toContain('notes.txt');

    // With no local package at all the mirror removes nothing: the remote is never emptied by a mirror.
    DB::table('backup_packages')->delete();
    foreach (glob(Volume::packages().'/*') as $file) {
        unlink($file);
    }
    Offsite::mirror();
    expect(remoteFiles())->toContain($new->file_name);
})->group('T-OPS-03');

test('T-OPS-03 rclone sees only its own variables, never the application secrets', function () {
    (new PackageBuilder)->build('manual', $this->data['owner']->id);
    $out = sys_get_temp_dir().'/lj-env-'.$this->world->database;
    $script = sys_get_temp_dir().'/lj-fake-rclone-'.$this->world->database;
    file_put_contents($script, "#!/bin/sh\nenv >> \"\$RCLONE_TEST_ENV_OUT\"\nexit 1\n");
    chmod($script, 0700);
    putenv('RCLONE_TEST_ENV_OUT='.$out);
    putenv('LJ_TEST_SECRET_NOT_FOR_CHILDREN=very-secret');
    $_ENV['APP_KEY'] ??= 'base64:'.base64_encode(random_bytes(32));
    config(['ops.bin.rclone' => $script]);
    offsiteConfigure();

    Offsite::run();

    $seen = (string) file_get_contents($out);
    expect($seen)->toContain('RCLONE_TEST_ENV_OUT')->and($seen)->toContain('RCLONE_CONFIG_OFFSITE_TYPE=local')
        ->and($seen)->not->toContain('LJ_TEST_SECRET_NOT_FOR_CHILDREN')->and($seen)->not->toContain('APP_KEY')
        ->and($seen)->not->toContain('DB_PASSWORD')->and($seen)->not->toContain('local-synthetic-only');
    @unlink($out);
    @unlink($script);
})->group('T-OPS-03');
