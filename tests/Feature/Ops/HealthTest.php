<?php

use App\Ops\SchemaState;

/*
| T-DP-03 (health side): `/up` answers 200 only when the database answers and no migration of this image is pending; with
| a pending migration it answers 503 SCHEMA_BEHIND and with the database down 503 UNAVAILABLE. Neither leaks detail.
| `/version` returns the SHA only (T-OPS-01).
*/

/** A temporary folder holding one extra migration file, which counts as pending because no row records it. */
function opsPendingMigrationPath(): string
{
    $dir = sys_get_temp_dir().'/latansajogja-pending-'.getmypid().'-'.bin2hex(random_bytes(4));
    mkdir($dir);
    file_put_contents("{$dir}/2099_01_01_000000_ops_health_probe.php", "<?php\nuse Illuminate\\Database\\Migrations\\Migration;\nreturn new class extends Migration { public function up(): void {} };\n");

    return $dir;
}

function opsRemoveDirectory(string $dir): void
{
    array_map('unlink', glob("{$dir}/*") ?: []);
    @rmdir($dir);
}

test('T-DP-03 /up answers 200 when the database answers and every migration has run', function () {
    expect(SchemaState::pending())->toBe([]);

    $this->get('/up')->assertOk()->assertSee('OK');
})->group('T-DP-03');

test('T-DP-03 /up answers 503 SCHEMA_BEHIND while a migration of this image is pending, and says nothing more', function () {
    $dir = opsPendingMigrationPath();
    try {
        app('migrator')->path($dir);
        expect(SchemaState::pending())->toBe(['2099_01_01_000000_ops_health_probe']);

        $response = $this->get('/up')->assertStatus(503)->assertJsonPath('error.code', 'SCHEMA_BEHIND');
        expect($response->getContent())->not->toContain('2099_01_01')->not->toContain('ops_health_probe')->not->toContain('migrations');
    } finally {
        opsRemoveDirectory($dir);
    }
})->group('T-DP-03');

test('T-DP-03 /up answers 503 UNAVAILABLE when the database is down, without connection details', function () {
    // A second connection that cannot connect, made the default for the request only; the test's own stays untouched.
    config(['database.connections.ops_down' => [...config('database.connections.pgsql'), 'host' => '127.0.0.1', 'port' => 1, 'database' => 'no_such_database']]);
    config(['database.default' => 'ops_down']);
    try {
        $response = $this->get('/up')->assertStatus(503)->assertJsonPath('error.code', 'UNAVAILABLE');
    } finally {
        config(['database.default' => 'pgsql']);
    }

    expect($response->getContent())->not->toContain('no_such_database')->not->toContain('127.0.0.1')->not->toContain('SQLSTATE');
})->group('T-DP-03');

test('T-OPS-01 /version returns the SHA of the build and nothing else', function () {
    config(['app.version' => 'abc123def456']);

    $this->get('/version')->assertOk()->assertExactJson(['version' => 'abc123def456']);
})->group('T-OPS-01');
