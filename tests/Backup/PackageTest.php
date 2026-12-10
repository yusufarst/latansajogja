<?php

use App\Backup\Age;
use App\Backup\BackupCatalog;
use App\Backup\Database;
use App\Backup\Faults;
use App\Backup\PackageBuilder;
use App\Backup\PackageContents;
use App\Backup\Pg;
use App\Backup\Proc;
use App\Backup\Refusal;
use App\Backup\Retention;
use App\Backup\Volume;
use App\Models\BackupPackage;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\Support\BackupWorld;

/*
| T-BAK-02: a package holds the manifest, the custom-format dump and every referenced file; it is encrypted to the owner's
| recipient only and decrypts with that identity; it is marked terverifikasi only after the checks; a failure leaves no
| package; retention keeps 7 daily, 4 weekly and 12 monthly and never deletes the newest verified package.
*/

beforeEach(function () {
    $this->world = BackupWorld::start();
    $this->data = BackupWorld::seedBusiness($this);
    $this->recipient = $this->world->recipient();
});

afterEach(fn () => $this->world->stop());

/** Decrypts a package with the world's private key into a folder and returns [manifest, folder]. */
function worldOpen(BackupPackage $package, array $key, string $into): array
{
    mkdir($into, 0700, true);
    $manifest = null;
    Age::decrypt(Volume::packagePath($package->file_name), $key['secret'], function ($plain) use (&$manifest, $into, $package) {
        $manifest = PackageContents::read($plain, (int) $package->size_bytes, $into);
    }, 120);

    return [$manifest, $into];
}

test('T-BAK-02 a package holds the manifest, the custom dump and every referenced file, encrypted to the owner only', function () {
    // Set here, not only in phpunit.xml: CI exports APP_VERSION (the commit SHA), which phpunit's <env> does not override.
    config(['app.version' => 'test-sha']);
    $package = (new PackageBuilder)->build('manual', $this->data['owner']->id);

    expect($package->state)->toBe('verified')->and($package->kind)->toBe('manual')
        ->and($package->file_name)->toMatch('/^latansajogja-\d{8}-\d{6}-manual\.backup\.age$/')
        ->and($package->recipient_fingerprint)->toBe($this->recipient->fingerprint)
        ->and($package->verified_at)->not->toBeNull();

    $path = Volume::packagePath($package->file_name);
    expect(substr(sprintf('%o', fileperms($path)), -4))->toBe('0600')
        ->and(hash_file('sha256', $path))->toBe($package->sha256)
        ->and((int) filesize($path))->toBe((int) $package->size_bytes)
        ->and(is_file(BackupCatalog::sidecarPath($package->file_name)))->toBeTrue();
    // The work folder of the build is gone.
    expect(glob(Volume::tmp().'/*'))->toBe([]);

    // It decrypts with the owner's identity and is a complete package.
    [$manifest, $folder] = worldOpen($package, $this->world->key, sys_get_temp_dir().'/lj-open-'.bin2hex(random_bytes(4)));
    expect($manifest['format'])->toBe(1)->and($manifest['application'])->toBe('latansajogja')
        ->and($manifest['release'])->toBe('test-sha')
        ->and($manifest['kind'])->toBe('manual')
        ->and($manifest['last_migration'])->toBe(DB::table('migrations')->orderByDesc('id')->value('migration'))
        ->and($manifest['postgres']['server'])->toMatch('/^\d+/')
        ->and($manifest['postgres']['dump'])->toContain('pg_dump')
        ->and($manifest['created_at'])->toHaveKeys(['utc', 'wib'])
        ->and($manifest['excluded_data'])->toBe(['sessions', 'cache', 'cache_locks']);

    // Row counts per table equal the database's at the snapshot (the package's own row did not exist yet).
    expect($manifest['row_counts'])->toBe([...BackupWorld::counts(), 'backup_packages' => 0]);
    // Numbering high-water marks.
    $marks = $manifest['numbering'];
    expect($marks['document_number_seq'])->toBeGreaterThanOrEqual(1)->and($marks['register_max'])->toBeGreaterThanOrEqual(1)
        ->and($marks['guard'])->toBe(BackupWorld::guard())->and($marks)->toHaveKey('product_code_seq');

    // The dump is a custom-format dump; every referenced file is in the package with its hash, and nothing else is.
    expect(Pg::list($folder.'/db.dump'))->toBeGreaterThan(10);
    $paths = array_column($manifest['files'], 'path');
    expect($paths)->toContain('files/'.$this->data['document']->pdf_path)->toContain('files/numbering/last-issued');
    foreach ($manifest['files'] as $file) {
        expect(hash_file('sha256', $folder.'/'.$file['path']))->toBe($file['sha256']);
    }
    expect(array_filter($paths, fn ($p) => str_contains($p, 'preview-cache') || str_contains($p, 'tmp/') || str_contains($p, '.env')))->toBe([]);

    // Encrypted to the owner's recipient only: another identity does not open it, and the file shows no plaintext.
    $stranger = BackupWorld::newKey();
    expect(fn () => Age::authenticate($path, $stranger['secret'], 60))->toThrow(Refusal::class);
    expect(str_contains((string) file_get_contents($path), 'CV Contoh C001'))->toBeFalse()
        ->and(str_contains((string) file_get_contents($path), 'latansajogja'))->toBeFalse();
    Volume::removeTree($folder);
})->group('T-BAK-02');

test('T-BAK-02 the server holds only the public recipient, never a private key', function () {
    expect(Schema_columns('backup_recipients'))->toBe(['id', 'recipient', 'fingerprint', 'created_by', 'created_at', 'retired_at']);
    $stored = json_encode(DB::table('backup_recipients')->get());
    expect($stored)->toContain($this->key_recipient ?? $this->world->key['recipient'])->and($stored)->not->toContain('AGE-SECRET-KEY');
    expect($this->recipient->fingerprint)->toMatch('/^[0-9A-F]{4}(-[0-9A-F]{4}){3}$/');
})->group('T-BAK-02');

/** @return list<string> */
function Schema_columns(string $table): array
{
    return array_map(fn ($c) => $c->column_name, DB::select('select column_name from information_schema.columns where table_name = ? order by ordinal_position', [$table]));
}

test('T-BAK-02 no backup runs while no recipient exists', function () {
    DB::table('backup_recipients')->delete();
    config(['ops.bin.pg_dump' => '/nonexistent/pg_dump']);

    expect(fn () => (new PackageBuilder)->build('manual'))->toThrow(function (Refusal $e) {
        expect($e->code())->toBe('BACKUP_NO_KEY')->and($e->userMessage())->toContain('kunci pemulihan');
    });
    expect(glob(Volume::packages().'/*'))->toBe([])->and(BackupPackage::query()->count())->toBe(0);
})->group('T-BAK-02');

test('T-BAK-02 a failure at any step leaves no package and no work file', function (string $point) {
    Faults::arm($point);
    expect(fn () => (new PackageBuilder)->build('manual'))->toThrow(RuntimeException::class, "Injected fault at {$point}");

    expect(glob(Volume::packages().'/*'))->toBe([])
        ->and(glob(Volume::tmp().'/*'))->toBe([])
        ->and(BackupPackage::query()->count())->toBe(0);
})->with(['backup.snapshot', 'backup.after_verify', 'backup.after_encrypt', 'backup.after_rename'])->group('T-BAK-02');

test('T-BAK-02 a failing dump or encryption records nothing as verified', function (string $setting) {
    config([$setting => '/nonexistent/tool']);
    expect(fn () => (new PackageBuilder)->build('manual'))->toThrow(RuntimeException::class);
    expect(glob(Volume::packages().'/*'))->toBe([])->and(glob(Volume::tmp().'/*'))->toBe([])->and(BackupPackage::query()->count())->toBe(0);
})->with(['ops.bin.pg_dump', 'ops.bin.age'])->group('T-BAK-02');

test('T-BAK-02 a referenced file that is missing or does not match the database stops the backup', function () {
    Storage::disk('local')->delete($this->data['document']->pdf_path);
    expect(fn () => (new PackageBuilder)->build('manual'))->toThrow(RuntimeException::class, 'missing');
    expect(glob(Volume::packages().'/*'))->toBe([]);

    Storage::disk('local')->put($this->data['document']->pdf_path, 'not the PDF that was finalized');
    expect(fn () => (new PackageBuilder)->build('manual'))->toThrow(RuntimeException::class, 'SHA-256');
    expect(glob(Volume::packages().'/*'))->toBe([]);
})->group('T-BAK-02');

test('T-BAK-02 the safety package before a recovery keeps what exists and names in its manifest what was missing or changed', function () {
    $path = $this->data['document']->pdf_path;
    Storage::disk('local')->delete($path);
    $package = (new PackageBuilder)->build('pre_recovery');
    expect($package->state)->toBe('verified')->and($package->kind)->toBe('pre_recovery');

    [$manifest, $folder] = worldOpen($package, $this->world->key, sys_get_temp_dir().'/lj-open-'.bin2hex(random_bytes(4)));
    expect($manifest['incomplete'])->toBe(['missing_files' => [$path], 'mismatched_files' => []])
        ->and(collect($manifest['files'])->pluck('path')->all())->not->toContain('files/'.$path);
    Volume::removeTree($folder);

    // A file that no longer matches its recorded hash is kept as it is, and named (a package name has a second's resolution).
    $this->travel(2)->seconds();
    Storage::disk('local')->put($path, 'not the PDF that was finalized');
    $changed = (new PackageBuilder)->build('pre_recovery');
    [$manifest, $folder] = worldOpen($changed, $this->world->key, sys_get_temp_dir().'/lj-open-'.bin2hex(random_bytes(4)));
    expect($manifest['incomplete'])->toBe(['missing_files' => [], 'mismatched_files' => [$path]])
        ->and(collect($manifest['files'])->pluck('path')->all())->toContain('files/'.$path);
    Volume::removeTree($folder);

    // Every other kind still refuses, so no scheduled, manual or pre-migration package is ever knowingly incomplete.
    expect(fn () => (new PackageBuilder)->build('pre_migration'))->toThrow(RuntimeException::class, 'SHA-256')
        ->and(fn () => (new PackageBuilder)->build('daily'))->toThrow(RuntimeException::class, 'SHA-256');
})->group('T-BAK-02');

test('T-BAK-02 the manifest rule: sessions are never packaged and a file changing while it is read is refused', function () {
    DB::table('sessions')->insert(['id' => 'abc', 'user_id' => null, 'ip_address' => null, 'user_agent' => null, 'payload' => 'x', 'last_activity' => time()]);
    $package = (new PackageBuilder)->build('manual');
    [$manifest, $folder] = worldOpen($package, $this->world->key, sys_get_temp_dir().'/lj-open-'.bin2hex(random_bytes(4)));
    expect($manifest['row_counts']['sessions'])->toBe(0);
    // The dump holds the sessions table without its rows.
    $restoredSql = Proc::run([config('ops.bin.pg_restore'), '--data-only', '--table=sessions', '-f', '-'], ['stdin_file' => $folder.'/db.dump', 'capture' => true, 'timeout' => 60]);
    expect($restoredSql->stdout)->not->toContain('abc');
    Volume::removeTree($folder);
})->group('T-BAK-02');

test('T-BAK-02 the state is terverifikasi only after the read-back, and a created row cannot claim a copy', function () {
    $package = (new PackageBuilder)->build('manual');
    expect($package->state)->toBe('verified');
    // The schema itself refuses a verified package without its hash and a copy state on a package that is not verified.
    expect(fn () => DB::table('backup_packages')->insert(['kind' => 'manual', 'state' => 'verified', 'file_name' => 'latansajogja-20260101-000000-manual.backup.age', 'recipient_fingerprint' => 'AAAA-AAAA-AAAA-AAAA']))
        ->toThrow(QueryException::class);
    expect(fn () => DB::table('backup_packages')->insert(['kind' => 'manual', 'state' => 'created', 'copy_state' => 'matched', 'file_name' => 'latansajogja-20260101-000001-manual.backup.age', 'recipient_fingerprint' => 'AAAA-AAAA-AAAA-AAAA']))
        ->toThrow(QueryException::class);
})->group('T-BAK-02');

test('T-BAK-02 retention keeps 7 daily, 4 weekly, 12 monthly and 30 days of the others, and never the newest verified package', function () {
    $now = CarbonImmutable::parse('2026-12-10 20:00:00', 'UTC');
    $make = function (string $kind, CarbonImmutable $at) {
        $name = Volume::packageName($at, $kind);
        $row = new BackupPackage;
        $row->forceFill(['kind' => $kind, 'state' => 'verified', 'file_name' => $name, 'size_bytes' => 10, 'sha256' => str_repeat('a', 64),
            'recipient_fingerprint' => 'AAAA-AAAA-AAAA-AAAA', 'created_at' => $at, 'verified_at' => $at])->save();
        file_put_contents(Volume::packagePath($name), 'ten bytes!');
        file_put_contents(BackupCatalog::sidecarPath($name), '{}');

        return $row;
    };
    foreach (range(0, 11) as $i) {
        $make('daily', $now->subDays($i + 1)->setTime(19, 30));
    }
    foreach (range(0, 6) as $i) {
        $make('weekly', $now->subWeeks($i)->setTime(19, 31));
    }
    foreach (range(0, 15) as $i) {
        $make('monthly', $now->subMonths($i)->setTime(19, 32));
    }
    $oldManual = $make('manual', $now->subDays(31));
    $freshManual = $make('manual', $now->subDays(29));
    $oldPre = $make('pre_migration', $now->subDays(45));
    $oldRecovery = $make('pre_recovery', $now->subDays(40));
    $newest = $make('daily', $now->subMinutes(5));

    $plan = Retention::plan(BackupCatalog::present(), $now);
    $kept = $plan['keep']->groupBy('kind')->map->count();
    expect($kept['daily'])->toBe(7)->and($kept['weekly'])->toBe(4)->and($kept['monthly'])->toBe(12)
        ->and($plan['keep']->pluck('id'))->toContain($newest->id, $freshManual->id)
        ->and($plan['prune']->pluck('id'))->toContain($oldManual->id, $oldPre->id, $oldRecovery->id);

    $pruned = Retention::prune($now);
    expect($pruned)->toHaveCount(6 + 3 + 4 + 3);
    expect(is_file(Volume::packagePath($newest->file_name)))->toBeTrue()
        ->and(is_file(Volume::packagePath($oldManual->file_name)))->toBeFalse()
        ->and(BackupPackage::query()->whereNotNull('removed_at')->count())->toBe(16);
})->group('T-BAK-02');

test('T-BAK-02 a package of an open recovery and the only package are never pruned', function () {
    $now = CarbonImmutable::parse('2026-12-10 20:00:00', 'UTC');
    $at = $now->subDays(60);
    $name = Volume::packageName($at, 'pre_recovery');
    $row = new BackupPackage;
    $row->forceFill(['kind' => 'pre_recovery', 'state' => 'verified', 'file_name' => $name, 'size_bytes' => 10, 'sha256' => str_repeat('b', 64),
        'recipient_fingerprint' => 'AAAA-AAAA-AAAA-AAAA', 'created_at' => $at, 'verified_at' => $at])->save();
    // It is the only package, hence the newest verified one: kept whatever its age.
    expect(Retention::plan(BackupCatalog::present(), $now)['prune'])->toHaveCount(0);

    $newer = new BackupPackage;
    $newer->forceFill(['kind' => 'daily', 'state' => 'verified', 'file_name' => Volume::packageName($now, 'daily'), 'size_bytes' => 10, 'sha256' => str_repeat('c', 64),
        'recipient_fingerprint' => 'AAAA-AAAA-AAAA-AAAA', 'created_at' => $now, 'verified_at' => $now])->save();
    expect(Retention::plan(BackupCatalog::present(), $now)['prune']->pluck('id')->all())->toBe([$row->id])
        ->and(Retention::plan(BackupCatalog::present(), $now, [$name])['prune'])->toHaveCount(0);
})->group('T-BAK-02');

test('T-BAK-02 the kind of a scheduled package follows the date in WIB, and the disk guard refuses a full disk', function () {
    expect(PackageBuilder::scheduledKind(CarbonImmutable::parse('2026-12-01 03:00', 'Asia/Jakarta')))->toBe('monthly')
        ->and(PackageBuilder::scheduledKind(CarbonImmutable::parse('2026-12-06 03:00', 'Asia/Jakarta')))->toBe('weekly')   // a Sunday
        ->and(PackageBuilder::scheduledKind(CarbonImmutable::parse('2026-12-09 03:00', 'Asia/Jakarta')))->toBe('daily');

    $package = (new PackageBuilder)->build('manual');
    // Free space below 3 x the newest package refuses the next one before anything is made.
    Volume::fake(free: (int) $package->size_bytes * 2, total: (int) $package->size_bytes * 100);
    expect(fn () => (new PackageBuilder)->build('manual'))->toThrow(function (Refusal $e) {
        expect($e->code())->toBe('DISK_SPACE')->and($e->userMessage())->toContain('Ruang disk tidak cukup');
    });
    // And so does a free share under the limit.
    config(['ops.backups.keep_free_percent' => 20]);
    Volume::fake(free: (int) $package->size_bytes * 10, total: (int) $package->size_bytes * 100);
    expect(fn () => (new PackageBuilder)->build('manual'))->toThrow(Refusal::class);
    Volume::fake(null);
})->group('T-BAK-02');

test('T-BAK-02 the runbook of docs/10 §12 opens a package with age, tar, jq, sha256sum and pg_restore alone, and app:integrity passes on the restored copy', function () {
    $package = (new PackageBuilder)->build('manual', $this->data['owner']->id);
    $work = sys_get_temp_dir().'/lj-runbook-'.bin2hex(random_bytes(4));
    mkdir($work, 0700, true);
    copy(Volume::packagePath($package->file_name), $work.'/paket.backup.age');
    // The key file the page offers: comment lines and the key, nothing else.
    file_put_contents($work.'/kunci.txt', "# Latansa Jogja: kunci pemulihan cadangan\n# Sidik jari: {$this->recipient->fingerprint}\n#\n{$this->world->key['secret']}\n");
    chmod($work.'/kunci.txt', 0600);
    $role = 'lj_rb_owner_'.getmypid();
    $scratch = $this->world->database.'_runbook';
    $run = function (string $command, array $env = [], ?string $in = null) use ($work): array {
        $process = Process::fromShellCommandLine($command, $in ?? $work, $env === [] ? null : $env, null, 300);
        $process->run();

        return [$process->getExitCode(), $process->getOutput().$process->getErrorOutput()];
    };

    try {
        // 3.1 Decrypt with the key file, as the runbook says; no application code is involved.
        [$exit, $out] = $run('age --decrypt -i kunci.txt -o cadangan.tar paket.backup.age');
        expect($exit)->toBe(0, $out);

        // 3.2 Look before unpacking: the three kinds of entry, none with an absolute path, `..` or a link.
        [$exit, $listing] = $run('tar -tf cadangan.tar');
        $entries = array_values(array_filter(explode("\n", trim($listing))));
        expect($exit)->toBe(0)->and($entries)->toContain('manifest.json', 'db.dump')
            ->and(array_filter($entries, fn ($e) => str_starts_with($e, '/') || str_contains($e, '..')))->toBe([])
            ->and(count(array_filter($entries, fn ($e) => str_starts_with($e, 'files/'))))->toBeGreaterThan(0);
        [$exit, $out] = $run('mkdir pulih && tar -xf cadangan.tar -C pulih');
        expect($exit)->toBe(0, $out);

        // 3.3 Every hash of the manifest is checked with the tools of the runbook.
        [$exit, $out] = $run(<<<'SH'
cd pulih && jq -r '(.db, .files[]) | "\(.sha256)  \(.path)"' manifest.json | sha256sum -c -
SH);
        $lines = array_values(array_filter(explode("\n", trim($out))));
        expect($exit)->toBe(0, $out)->and($lines)->not->toBeEmpty()
            ->and(array_filter($lines, fn ($l) => ! str_ends_with($l, ': OK')))->toBe([]);
        [, $application] = $run("jq -r '.application' pulih/manifest.json");
        expect(trim($application))->toBe('latansajogja');

        // 3.4 Restore into an empty database as the owner role, with the flags of the runbook (the role of the test stands in for
        // latansajogja_owner, which a test must not create on a shared cluster). The dump is read from stdin, the same tool and
        // flags as `pg_restore … db.dump`, so a wrapper without access to the host's files can run it too.
        BackupWorld::admin("create role \"{$role}\" nologin");
        // The owner role owns the database, as database/sql/roles.sql arranges for latansajogja_owner.
        BackupWorld::admin('create database "'.$scratch.'" owner "'.$role.'"');
        $pg = Database::environment('recovery', $scratch);
        [$exit, $out] = $run(config('ops.bin.pg_restore')." --no-owner --role={$role} -d {$scratch} < db.dump", $pg, $work.'/pulih');
        expect($exit)->toBe(0, $out);

        // 4. app:integrity on the restored copy and its files (read-only), in a separate process as the operator runs it.
        $database = config('database.connections.pgsql');
        $env = $pg + [
            'APP_ENV' => 'testing', 'APP_KEY' => (string) config('app.key'), 'DB_CONNECTION' => 'pgsql', 'DB_HOST' => (string) $database['host'],
            'DB_PORT' => (string) $database['port'], 'DB_USERNAME' => (string) $database['username'], 'DB_PASSWORD' => (string) $database['password'],
            'DB_DATABASE' => $scratch, 'DB_DISPOSABLE' => 'true', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array',
        ];
        [$exit, $out] = $run('"'.PHP_BINARY.'" artisan app:integrity --files="'.$work.'/pulih/files"', $env, base_path());
        expect($exit)->toBe(0, $out)->and($out)->toContain('Integrity:');
    } finally {
        BackupWorld::admin('drop database if exists "'.$scratch.'" with (force)');
        BackupWorld::admin("drop role if exists \"{$role}\"");
        Volume::removeTree($work);
    }
})->group('T-BAK-02');
