<?php

use App\Models\Company;
use App\Models\Product;
use App\Ops\BackupUnavailable;
use App\Ops\NoPreMigrationBackup;
use App\Ops\OperationsLock;
use App\Ops\PreMigrationBackup;
use App\Ops\SchemaState;
use App\Support\DataProtection;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

/*
| T-DP-03 `app:migrate` (docs/10-DATA-PROTECTION.md §4): refuses outside the ops container, with a --release that differs
| from APP_VERSION, without the operations lock and without a verified pre-migration backup of the last 60 minutes;
| otherwise it migrates on the separate `migrator` connection, runs the integrity checks and records the outcome. It never
| passes through or relaxes the DataProtection guard (tests/Feature/Security/DataProtectionTest.php stays as it is).
|
| The migrator session commits on its own, so these tests never read the probe table through the test's connection (that
| would hold a lock the clean-up below needs); the clean-up removes what the committed probe migration left.
*/

beforeEach(function () {
    config(['ops.container' => true, 'app.version' => 'rel-1']);
    $this->probeDir = null;
});

afterEach(function () {
    (new ReflectionProperty(OperationsLock::class, 'heldBy'))->setValue(null, null);
    DB::select('select pg_advisory_unlock_all()');
    if ($this->probeDir !== null) {
        array_map('unlink', glob("{$this->probeDir}/*") ?: []);
        @rmdir($this->probeDir);
    }
    opsMigCleanup();
});

/** An autocommit connection outside the test's transaction, to read and clean up what the migrator session committed. */
function opsMigSide(): Connection
{
    config(['database.connections.ops_side' => config('database.connections.pgsql')]);
    $connection = DB::connection('ops_side');
    $connection->statement("set lock_timeout = '3s'");

    return $connection;
}

function opsMigCleanup(): void
{
    $side = opsMigSide();
    $side->statement('drop table if exists ops_probe');
    $side->statement("delete from migrations where migration like '2099\\_01\\_01\\_%'");
    DB::disconnect('ops_side');
}

/** Registers one pending probe migration (a temp folder, never database/migrations) with the given `up()` body. */
function opsMigPending(string $up): void
{
    $dir = sys_get_temp_dir().'/latansajogja-probe-'.getmypid().'-'.bin2hex(random_bytes(4));
    mkdir($dir);
    file_put_contents("{$dir}/2099_01_01_000000_ops_probe.php", <<<PHP
        <?php
        use Illuminate\\Database\\Migrations\\Migration;
        use Illuminate\\Support\\Facades\\DB;
        return new class extends Migration {
            public function up(): void
            {
                {$up}
            }
        };
        PHP);
    app('migrator')->path($dir);
    test()->probeDir = $dir;
}

/** What the committed probe migration recorded, read outside the test's transaction. */
function opsMigProbeRow(): ?object
{
    $side = opsMigSide();
    try {
        return $side->selectOne('select application_name, guard_refused from ops_probe');
    } catch (Throwable) {
        return null;
    } finally {
        DB::disconnect('ops_side');
    }
}

function opsMigProbeTableExists(): bool
{
    $side = opsMigSide();
    $exists = (bool) $side->scalar("select to_regclass('public.ops_probe') is not null");
    DB::disconnect('ops_side');

    return $exists;
}

/** The probe records the connection it ran on and whether the DataProtection guard still refuses plain `migrate` inside. */
const OPS_MIG_PROBE_UP = <<<'BODY'
    $application = DB::scalar("select current_setting('application_name')");
    config(['database.disposable' => false]);
    try {
        \App\Support\DataProtection::guard(new \Illuminate\Console\Events\CommandStarting('migrate', new \Symfony\Component\Console\Input\ArrayInput([]), new \Symfony\Component\Console\Output\NullOutput));
        $refused = false;
    } catch (\RuntimeException) {
        $refused = true;
    } finally {
        config(['database.disposable' => true]);
    }
    DB::unprepared('create table ops_probe (application_name text, guard_refused boolean)');
    DB::table('ops_probe')->insert(['application_name' => $application, 'guard_refused' => $refused]);
    BODY;

/** A backup module that records every question it is asked. */
function opsMigBackup(bool $verified = false, ?string $cannot = null): object
{
    $fake = new class($verified, $cannot) implements PreMigrationBackup
    {
        /** @var list<string> */
        public array $calls = [];

        public function __construct(public bool $verified, private readonly ?string $cannot) {}

        public function verifiedWithin(string $release, int $minutes): bool
        {
            $this->calls[] = "verifiedWithin({$release}, {$minutes})";

            return $this->verified;
        }

        public function makeAndVerify(string $release): void
        {
            $this->calls[] = "makeAndVerify({$release})";
            if ($this->cannot !== null) {
                throw new BackupUnavailable($this->cannot);
            }
            $this->verified = true;
        }
    };
    app()->instance(PreMigrationBackup::class, $fake);

    return $fake;
}

/** The state of a database that no refused run may have changed. */
function opsMigUntouched(): void
{
    expect(opsMigProbeTableExists())->toBeFalse()
        ->and(SchemaState::pending())->toBe(['2099_01_01_000000_ops_probe'])
        ->and(DB::table('migrations')->where('migration', 'like', '2099%')->count())->toBe(0);
}

test('T-DP-03 app:migrate refuses outside the ops container and changes nothing', function () {
    opsMigPending(OPS_MIG_PROBE_UP);
    config(['ops.container' => false]);

    $this->artisan('app:migrate', ['--release' => 'rel-1'])->expectsOutputToContain('runs only in the ops container')->assertExitCode(1);

    opsMigUntouched();
    expect(DB::table('ops_requests')->count())->toBe(0)->and(DB::table('system_runs')->count())->toBe(0);
})->group('T-DP-03');

test('T-DP-03 app:migrate refuses a --release that is missing or differs from APP_VERSION', function () {
    opsMigPending(OPS_MIG_PROBE_UP);

    $this->artisan('app:migrate')->expectsOutputToContain('--release must equal the APP_VERSION')->assertExitCode(1);
    $this->artisan('app:migrate', ['--release' => 'rel-2'])->expectsOutputToContain('--release must equal the APP_VERSION')->assertExitCode(1);
    $this->artisan('app:migrate', ['--release' => 'REL-1'])->expectsOutputToContain('--release must equal the APP_VERSION')->assertExitCode(1);

    config(['app.version' => '']);
    $this->artisan('app:migrate', ['--release' => ''])->expectsOutputToContain('--release must equal the APP_VERSION')->assertExitCode(1);

    opsMigUntouched();
    expect(DB::table('ops_requests')->count())->toBe(0);
})->group('T-DP-03');

test('T-DP-03 app:migrate with nothing pending says so and takes no lock', function () {
    $this->artisan('app:migrate', ['--release' => 'rel-1'])->expectsOutput('Nothing to migrate.')->assertExitCode(0);

    expect(DB::table('ops_requests')->count())->toBe(0)->and(DB::table('system_runs')->count())->toBe(0);
})->group('T-DP-03');

test('T-DP-03 app:migrate refuses while another operation holds the lock and changes nothing', function () {
    opsMigPending(OPS_MIG_PROBE_UP);
    $other = fopen(config('ops.lock_file'), 'c');
    flock($other, LOCK_EX | LOCK_NB);

    try {
        $this->artisan('app:migrate', ['--release' => 'rel-1'])->expectsOutputToContain('Proses lain sedang berjalan.')->assertExitCode(1);
    } finally {
        flock($other, LOCK_UN);
        fclose($other);
    }

    opsMigUntouched();
    expect(DB::table('ops_requests')->count())->toBe(0);
})->group('T-DP-03');

test('T-DP-03 app:migrate on a protected database refuses without a verified backup (the S15 fallback binding has none) and records the refusal', function () {
    opsMigPending(OPS_MIG_PROBE_UP);
    config(['database.disposable' => false]);
    expect(SchemaState::databaseIsEmpty())->toBeFalse();
    // S20 binds the real module (tests/Backup/PreMigrationBackupTest.php); this test keeps proving the seam's S15 fallback.
    app()->instance(PreMigrationBackup::class, new NoPreMigrationBackup);

    $this->artisan('app:migrate', ['--release' => 'rel-1'])->expectsOutputToContain('Modul cadangan belum tersedia')->assertExitCode(1);

    opsMigUntouched();
    $request = DB::table('ops_requests')->sole();
    $run = DB::table('system_runs')->where('task', 'migrate')->sole();
    expect($request->kind)->toBe('migrate')->and($request->status)->toBe('failed')->and($request->release)->toBe('rel-1')
        ->and($run->ok)->toBeFalse()->and($run->message)->toContain('Modul cadangan belum tersedia');
    $this->get('/up')->assertStatus(503)->assertJsonPath('error.code', 'SCHEMA_BEHIND');
})->group('T-DP-03');

test('T-DP-03 app:migrate asks for a backup of this release within 60 minutes, makes and verifies one, and refuses when none can be made', function () {
    opsMigPending(OPS_MIG_PROBE_UP);
    config(['database.disposable' => false]);

    // A package too old: one is made and verified now; the run then reaches the next check (the migration login).
    $fake = opsMigBackup(verified: false);
    $this->artisan('app:migrate', ['--release' => 'rel-1'])->expectsOutputToContain('DB_MIGRATOR_*) is not configured')->assertExitCode(1);
    expect($fake->calls)->toBe(['verifiedWithin(rel-1, 60)', 'makeAndVerify(rel-1)', 'verifiedWithin(rel-1, 60)']);

    // A fresh verified package is used as it is.
    $fake = opsMigBackup(verified: true);
    $this->artisan('app:migrate', ['--release' => 'rel-1'])->expectsOutputToContain('DB_MIGRATOR_*) is not configured')->assertExitCode(1);
    expect($fake->calls)->toBe(['verifiedWithin(rel-1, 60)']);

    // No package can be made: refused with the reason.
    $fake = opsMigBackup(verified: false, cannot: 'Penyimpanan cadangan penuh.');
    $this->artisan('app:migrate', ['--release' => 'rel-1'])->expectsOutputToContain('Penyimpanan cadangan penuh.')->assertExitCode(1);

    // A package that was made but is not verified afterwards is not accepted either.
    $liar = new class implements PreMigrationBackup
    {
        public function verifiedWithin(string $release, int $minutes): bool
        {
            return false;
        }

        public function makeAndVerify(string $release): void {}
    };
    app()->instance(PreMigrationBackup::class, $liar);
    $this->artisan('app:migrate', ['--release' => 'rel-1'])->expectsOutputToContain('the pre-migration package is not verified')->assertExitCode(1);

    opsMigUntouched();
    expect(DB::table('ops_requests')->where('status', 'failed')->count())->toBe(4);
})->group('T-DP-03');

test('T-DP-03 on a protected database app:migrate needs a migration login that is not the runtime login', function () {
    opsMigPending(OPS_MIG_PROBE_UP);
    config(['database.disposable' => false]);
    opsMigBackup(verified: true);

    config(['database.connections.migrator.username' => 'someone', 'database.connections.migrator.password' => '']);
    $this->artisan('app:migrate', ['--release' => 'rel-1'])->expectsOutputToContain('DB_MIGRATOR_*) is not configured')->assertExitCode(1);

    config([
        'database.connections.migrator.username' => config('database.connections.pgsql.username'),
        'database.connections.migrator.password' => 'x',
    ]);
    $this->artisan('app:migrate', ['--release' => 'rel-1'])->expectsOutputToContain('must not be the runtime login')->assertExitCode(1);

    opsMigUntouched();
})->group('T-DP-03');

test('T-DP-03 app:migrate migrates on the migrator connection, runs the integrity checks, records the outcome and the guard stays on', function () {
    opsMigPending(OPS_MIG_PROBE_UP);
    config(['database.connections.migrator' => [...config('database.connections.pgsql'), 'application_name' => 'ops_migrator_probe']]);
    $this->get('/up')->assertStatus(503)->assertJsonPath('error.code', 'SCHEMA_BEHIND');

    $this->artisan('app:migrate', ['--release' => 'rel-1'])
        ->expectsOutputToContain('2099_01_01_000000_ops_probe')
        ->expectsOutputToContain('1 migration(s) run for release rel-1')
        ->assertExitCode(0);

    // It ran on the migration connection (never the default one), and plain `migrate` was refused inside the run.
    $probe = opsMigProbeRow();
    expect($probe->application_name)->toBe('ops_migrator_probe')->and($probe->guard_refused)->toBeTrue();
    expect(DB::table('migrations')->where('migration', '2099_01_01_000000_ops_probe')->count())->toBe(1)
        ->and(SchemaState::pending())->toBe([]);
    $this->get('/up')->assertOk();

    $request = DB::table('ops_requests')->sole();
    $run = DB::table('system_runs')->where('task', 'migrate')->sole();
    expect($request->kind)->toBe('migrate')->and($request->status)->toBe('done')->and($request->release)->toBe('rel-1')
        ->and($run->ok)->toBeTrue()->and($run->finished_at)->not->toBeNull()->and($run->message)->toContain('integrity: 0 problem(s)');
    expect(DB::table('activity_log')->where('action', 'app:migrate')->count())->toBe(1);

    // Afterwards plain migrate is still refused on a protected database, exactly as T-DP-01 tests.
    config(['database.disposable' => false]);
    expect(fn () => DataProtection::guard(new CommandStarting('migrate', new ArrayInput([]), new NullOutput)))
        ->toThrow(RuntimeException::class, 'Perintah migrate ditolak');

    // A second run has nothing to do.
    $this->artisan('app:migrate', ['--release' => 'rel-1'])->expectsOutput('Nothing to migrate.')->assertExitCode(0);
})->group('T-DP-03');

test('T-DP-03 a failing migration leaves the schema as it was, records the failure and keeps /up at SCHEMA_BEHIND', function () {
    opsMigPending("DB::unprepared('create table ops_probe (id int)');\n throw new RuntimeException('probe failed');");

    $this->artisan('app:migrate', ['--release' => 'rel-1'])->expectsOutputToContain('Migration failed: RuntimeException: probe failed')->assertExitCode(1);

    opsMigUntouched();
    expect(DB::table('ops_requests')->sole()->status)->toBe('failed')
        ->and(DB::table('system_runs')->where('task', 'migrate')->sole()->message)->toBe('RuntimeException: probe failed');
    $this->get('/up')->assertStatus(503)->assertJsonPath('error.code', 'SCHEMA_BEHIND');
})->group('T-DP-03');

test('T-DP-03 app:migrate runs app:integrity after the migrations and fails the run when a check fails', function () {
    // A balance that its movements do not explain.
    $company = Company::factory()->create();
    $product = Product::factory()->create(['track_stock' => true]);
    DB::table('stock_balances')->insert(['company_id' => $company->id, 'product_id' => $product->id, 'quantity' => '5.000', 'value' => 5000]);
    opsMigPending(OPS_MIG_PROBE_UP);

    $this->artisan('app:migrate', ['--release' => 'rel-1'])
        ->expectsOutputToContain('FAIL  balances: company')
        ->expectsOutputToContain('The migrations ran but the integrity checks failed')
        ->assertExitCode(1);

    // The migration is committed (it is never rolled back); the run is recorded as failed so the owner sees it.
    expect(opsMigProbeRow())->not->toBeNull()->and(SchemaState::pending())->toBe([]);
    expect(DB::table('system_runs')->where('task', 'migrate')->sole()->ok)->toBeFalse()
        ->and(DB::table('ops_requests')->sole()->status)->toBe('failed');
})->group('T-DP-03');

test('T-DP-03 app:migrate never passes through or relaxes the DataProtection guard', function () {
    $source = (string) file_get_contents(app_path('Console/Commands/Migrate.php'));

    // The only thing it asks of the guard is whether the database is disposable.
    preg_match_all('/DataProtection::(\w+)/', $source, $uses);
    expect(array_unique($uses[1]))->toBe(['disposable']);
    foreach (['asMigrationRunner', "call('migrate'", 'callSilent', 'Artisan::call', 'prohibitDestructiveCommands', "'database.disposable'", 'Event::forget', 'Event::fake'] as $forbidden) {
        expect($source)->not->toContain($forbidden);
    }

    // The guard itself still refuses plain migrate, seeding and the destructive commands on a protected database.
    config(['database.disposable' => false]);
    foreach ([...DataProtection::DESTRUCTIVE, 'migrate'] as $command) {
        expect(fn () => DataProtection::guard(new CommandStarting($command, new ArrayInput([]), new NullOutput)))
            ->toThrow(RuntimeException::class, "Perintah {$command} ditolak");
    }
})->group('T-DP-03');

test('T-DP-03 a database with no tables but migrations has nothing to back up', function () {
    DB::statement('create schema ops_empty');
    DB::statement('set local search_path to ops_empty');
    expect(SchemaState::databaseIsEmpty())->toBeTrue();

    DB::statement('create table migrations (id serial primary key, migration varchar(255) not null)');
    expect(SchemaState::databaseIsEmpty())->toBeTrue();

    DB::statement('create table suppliers_probe (id serial primary key)');
    expect(SchemaState::databaseIsEmpty())->toBeFalse();
})->group('T-DP-03');
