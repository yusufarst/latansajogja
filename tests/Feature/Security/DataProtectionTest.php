<?php

use App\Support\DataProtection;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

/*
| docs/10-DATA-PROTECTION.md §2–§3. Everything here runs inside the test's transaction, including the production mark
| and the roles of database/sql/roles.sql, so it is rolled back afterwards.
*/

function starting(string $command): CommandStarting
{
    return new CommandStarting($command, new ArrayInput([]), new NullOutput);
}

function markProduction(): void
{
    DB::unprepared("do \$\$ begin execute format('comment on database %I is %L', current_database(), 'latansajogja:production'); end \$\$;");
}

test('T-DP-01 a database is disposable only with APP_ENV local or testing, DB_DISPOSABLE and no production mark', function () {
    expect(DataProtection::disposable())->toBeTrue();

    config(['database.disposable' => false]);
    expect(DataProtection::disposable())->toBeFalse();
    config(['database.disposable' => true]);

    app()['env'] = 'production';
    expect(DataProtection::disposable())->toBeFalse();
    app()['env'] = 'staging';
    expect(DataProtection::disposable())->toBeFalse();
    app()['env'] = 'testing';

    markProduction();
    expect(DataProtection::marked())->toBeTrue()
        ->and(DataProtection::disposable())->toBeFalse();
})->group('T-DP-01');

test('T-DP-01 destructive commands, seeding and plain migrate are refused on a protected database', function () {
    config(['database.disposable' => false]);

    foreach ([...DataProtection::DESTRUCTIVE, 'migrate'] as $command) {
        expect(fn () => DataProtection::guard(starting($command)))
            ->toThrow(RuntimeException::class, "Perintah {$command} ditolak");
    }
    // Harmless commands still run.
    DataProtection::guard(starting('route:list'));
    DataProtection::guard(starting('migrate:status'));

    // The authorized migration runner may migrate; nothing else may.
    DataProtection::asMigrationRunner(fn () => DataProtection::guard(starting('migrate')));
    expect(fn () => DataProtection::guard(starting('migrate')))->toThrow(RuntimeException::class);

    // Wired to the console: `php artisan …` meets the listener, and a programmatic call meets Laravel's prohibition.
    expect(Event::hasListeners(CommandStarting::class))->toBeTrue();
    foreach (['migrate:rollback' => ['--pretend' => true], 'db:seed' => ['--class' => 'NoSuchSeeder']] as $command => $options) {
        expect(Artisan::call($command, $options))->toBe(1)
            ->and(Artisan::output())->toContain('prohibited');
    }
})->group('T-DP-01');

test('T-DP-01 a production mark wins over APP_ENV and DB_DISPOSABLE, and DemoSeeder refuses', function () {
    markProduction();

    expect(fn () => DataProtection::guard(starting('db:wipe')))->toThrow(RuntimeException::class)
        ->and(fn () => (new DemoSeeder)->run())->toThrow(RuntimeException::class, 'DemoSeeder menolak');
})->group('T-DP-01', 'T-SEC-05');

/** Runs `$sql` as `$role` in a savepoint and reports whether PostgreSQL allowed it. */
function allowedAs(string $role, string $sql): bool
{
    try {
        DB::transaction(function () use ($role, $sql) {
            DB::statement("set local role {$role}");
            DB::unprepared($sql);
            throw new LogicException('allowed');
        });
    } catch (LogicException) {
        return true;
    } catch (QueryException) {
        return false;
    }

    return false;
}

test('T-DP-02 the runtime role changes data only; it cannot alter, truncate, drop or disable triggers', function () {
    DB::unprepared((string) file_get_contents(database_path('sql/roles.sql')));

    $roles = collect(DB::select("select rolname, rolsuper, rolcreatedb, rolcreaterole, rolcanlogin from pg_roles where rolname like 'latansajogja\\_%'"))
        ->keyBy('rolname');
    expect($roles['latansajogja_owner']->rolcanlogin)->toBeFalse()
        ->and($roles['latansajogja_app']->rolsuper || $roles['latansajogja_app']->rolcreatedb || $roles['latansajogja_app']->rolcreaterole)->toBeFalse()
        ->and($roles['latansajogja_backup']->rolsuper || $roles['latansajogja_backup']->rolcreatedb)->toBeFalse()
        ->and($roles['latansajogja_recovery']->rolcreatedb)->toBeTrue()
        ->and($roles['latansajogja_recovery']->rolsuper)->toBeFalse();
    expect(DB::scalar('select pg_get_userbyid(datdba) from pg_database where datname = current_database()'))->toBe('latansajogja_owner')
        ->and(DB::scalar("select count(*) from pg_tables where schemaname = 'public' and tableowner <> 'latansajogja_owner'"))->toBe(0);

    // Data changes through the application are allowed.
    expect(allowedAs('latansajogja_app', 'select count(*) from users'))->toBeTrue()
        ->and(allowedAs('latansajogja_app', "insert into suppliers (name) values ('Pemasok Uji')"))->toBeTrue();

    // Administration is not.
    foreach ([
        'create table probe (id int)',
        'alter table users add column probe int',
        'truncate users',
        'drop table suppliers',
        'alter table activity_log disable trigger all',
        'drop schema public cascade',
        "comment on table users is 'probe'",
        'create role probe',
    ] as $sql) {
        expect(allowedAs('latansajogja_app', $sql))->toBeFalse("latansajogja_app may not run: {$sql}");
    }

    // The backup role only reads.
    expect(allowedAs('latansajogja_backup', 'select count(*) from activity_log'))->toBeTrue()
        ->and(allowedAs('latansajogja_backup', "insert into suppliers (name) values ('Pemasok Uji')"))->toBeFalse()
        ->and(allowedAs('latansajogja_backup', 'delete from suppliers'))->toBeFalse();

    // Objects the migrator creates belong to the owner, and the runtime gets data rights on them automatically.
    DB::transaction(function () {
        DB::statement('set local role latansajogja_owner');
        DB::statement('create table dp_probe (id bigint generated always as identity primary key, note text)');
    });
    expect(DB::scalar("select tableowner from pg_tables where tablename = 'dp_probe'"))->toBe('latansajogja_owner')
        ->and(allowedAs('latansajogja_app', "insert into dp_probe (note) values ('x')"))->toBeTrue()
        ->and(allowedAs('latansajogja_app', 'truncate dp_probe'))->toBeFalse();
})->group('T-DP-02');
