<?php

use App\Backup\BackupCatalog;
use App\Backup\PackagePreMigrationBackup;
use App\Backup\Volume;
use App\Models\BackupPackage;
use App\Ops\BackupUnavailable;
use App\Ops\OperationsLock;
use App\Ops\PreMigrationBackup;
use App\Support\DataProtection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\BackupWorld;

/*
| T-DP-03 with the real backup module (docs/10 §4): `app:migrate` works on a protected database only with a verified
| *Sebelum migrasi* package of this release, at most 60 minutes old, or one made and verified at that moment; without a key
| or with a failed package it refuses before a single migration runs. (S15's own T-DP-03 tests, with a recording fake, stay as
| they are in tests/Feature/Ops/AppMigrateTest.php.)
*/

beforeEach(function () {
    $this->world = BackupWorld::start();
    $this->data = BackupWorld::seedBusiness($this);
    config(['app.version' => 'rel-1']);
    $this->seam = app(PreMigrationBackup::class);
});

afterEach(function () {
    (new ReflectionProperty(OperationsLock::class, 'heldBy'))->setValue(null, null);
    ($this->probeDir ?? null) && array_map('unlink', glob($this->probeDir.'/*') ?: []);
    ($this->probeDir ?? null) && @rmdir($this->probeDir);
    $this->world->stop();
});

/** Marks the scratch database as a production one, so that the disposable shortcut no longer applies, and gives the backup login explicitly. */
function protectWorld(): void
{
    $name = test()->world->database;
    $maintenance = new ReflectionMethod(BackupWorld::class, 'maintenance');
    $maintenance->setAccessible(true);
    $maintenance->invoke(null)->statement('comment on database "'.$name.'" is \''.DataProtection::MARK.'\'');
    $default = config('database.connections.'.config('database.default'));
    config(['database.connections.backup' => $default, 'database.connections.migrator.username' => '', 'database.connections.migrator.password' => '']);
    expect(DataProtection::disposable())->toBeFalse();
}

function pendingProbe(): void
{
    $dir = sys_get_temp_dir().'/lj-probe-'.getmypid().'-'.bin2hex(random_bytes(4));
    mkdir($dir);
    file_put_contents("{$dir}/2099_01_01_000000_backup_probe.php", <<<'PHP'
        <?php
        use Illuminate\Database\Migrations\Migration;
        use Illuminate\Support\Facades\DB;
        return new class extends Migration {
            public function up(): void { DB::unprepared('create table backup_probe (id int)'); }
        };
        PHP);
    app('migrator')->path($dir);
    test()->probeDir = $dir;
}

test('T-DP-03 the real module is bound to the pre-migration seam', function () {
    expect($this->seam)->toBeInstanceOf(PackagePreMigrationBackup::class);
})->group('T-DP-03');

test('T-DP-03 a verified package of this release counts within the window only, and only while its file is intact', function () {
    $this->world->recipient();
    expect($this->seam->verifiedWithin('rel-1', 60))->toBeFalse();

    $this->seam->makeAndVerify('rel-1');
    $package = BackupPackage::query()->where('kind', 'pre_migration')->firstOrFail();
    expect($package->state)->toBe('verified')->and($package->release)->toBe('rel-1')
        ->and($this->seam->verifiedWithin('rel-1', 60))->toBeTrue()
        ->and($this->seam->verifiedWithin('rel-2', 60))->toBeFalse();

    // Outside the window.
    $package->forceFill(['verified_at' => now()->subMinutes(61)])->save();
    expect($this->seam->verifiedWithin('rel-1', 60))->toBeFalse();
    $package->forceFill(['verified_at' => now()->subMinutes(10)])->save();
    expect($this->seam->verifiedWithin('rel-1', 60))->toBeTrue();

    // A kind other than pre_migration (a manual one) never stands in.
    $package->forceFill(['kind' => 'manual'])->save();
    expect($this->seam->verifiedWithin('rel-1', 60))->toBeFalse();
    $package->forceFill(['kind' => 'pre_migration'])->save();

    // The file itself must be there with its recorded size.
    $path = Volume::packagePath($package->file_name);
    file_put_contents($path, 'x', FILE_APPEND);
    expect(BackupCatalog::fileMatches($package->fresh()))->toBeFalse()->and($this->seam->verifiedWithin('rel-1', 60))->toBeFalse();
    unlink($path);
    expect($this->seam->verifiedWithin('rel-1', 60))->toBeFalse();
})->group('T-DP-03');

test('T-DP-03 without a recovery key no package can be made and the reason is in Indonesian', function () {
    $this->seam->verifiedWithin('rel-1', 60);
    expect(fn () => $this->seam->makeAndVerify('rel-1'))->toThrow(BackupUnavailable::class, 'Belum ada kunci pemulihan');
    expect(BackupPackage::query()->count())->toBe(0)->and(glob(Volume::packages().'/*'))->toBe([]);
})->group('T-DP-03');

test('T-DP-03 app:migrate on a protected database makes and verifies a package first, then asks for the migration login', function () {
    $this->world->recipient();
    protectWorld();
    pendingProbe();

    $exit = Artisan::call('app:migrate', ['--release' => 'rel-1']);
    $output = Artisan::output();

    // The package was made (and verified) before anything else; the run then stopped at the missing migration login, so the
    // pending migration did not run.
    $package = BackupPackage::query()->where('kind', 'pre_migration')->first();
    expect($exit)->toBe(1)->and($output)->toContain('making and verifying one now')->and($output)->toContain('migration login')
        ->and($package)->not->toBeNull()->and($package->state)->toBe('verified')
        ->and(DB::scalar("select to_regclass('public.backup_probe') is not null"))->toBeFalse()
        ->and(DB::table('migrations')->where('migration', 'like', '2099%')->count())->toBe(0);
    $run = DB::table('system_runs')->where('task', 'migrate')->latest('id')->first();
    expect($run->ok)->toBeFalse()->and(DB::table('ops_requests')->where('status', 'running')->count())->toBe(0);

    // A recent package of this release is reused: no second package is made.
    $exit = Artisan::call('app:migrate', ['--release' => 'rel-1']);
    expect($exit)->toBe(1)->and(Artisan::output())->not->toContain('making and verifying one now')
        ->and(BackupPackage::query()->where('kind', 'pre_migration')->count())->toBe(1);
})->group('T-DP-03');

test('T-DP-03 app:migrate on a protected database with no recovery key refuses before any migration', function () {
    protectWorld();
    pendingProbe();

    $exit = Artisan::call('app:migrate', ['--release' => 'rel-1']);

    expect($exit)->toBe(1)->and(Artisan::output())->toContain('Refused: Belum ada kunci pemulihan')
        ->and(BackupPackage::query()->count())->toBe(0)
        ->and(DB::scalar("select to_regclass('public.backup_probe') is not null"))->toBeFalse()
        ->and(DB::table('migrations')->where('migration', 'like', '2099%')->count())->toBe(0);
})->group('T-DP-03');
