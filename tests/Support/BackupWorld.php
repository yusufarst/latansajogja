<?php

namespace Tests\Support;

use App\Backup\Database;
use App\Backup\Faults;
use App\Backup\Proc;
use App\Backup\Recovery\RecoveryIntake;
use App\Backup\Uploads;
use App\Backup\Volume;
use App\Domain\Numbering\NumberingGuard;
use App\Models\BackupRecipient;
use App\Models\Client;
use App\Models\Company;
use App\Models\CompanySignatory;
use App\Models\Document;
use App\Models\Product;
use App\Models\Project;
use App\Models\User;
use App\Support\ProductPhotos;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A scratch world for the backup and recovery tests (T-BAK-02 … T-BAK-06): a database cloned from a migrated template, its
 * own files volume and its own backups volume. `pg_dump` runs as a separate process and cannot see the uncommitted data of a
 * `RefreshDatabase` transaction, so this suite commits and drops what it makes. Synthetic data only; every database it
 * creates carries the process id in its name and is dropped by {@see self::stop()}.
 */
final class BackupWorld
{
    public string $database;

    public string $backups;

    /** @var array{secret: string, recipient: string}|null */
    public ?array $key = null;

    private static ?string $golden = null;

    private static bool $toolsChecked = false;

    /** Starts a world: the default connection points at a fresh scratch database. */
    public static function start(): self
    {
        self::requireTools();
        $world = new self;
        $world->database = 'lj_s20_'.getmypid().'_'.bin2hex(random_bytes(3));
        self::maintenance()->statement('create database "'.$world->database.'" template "'.self::golden().'"');
        config(['database.connections.pgsql.database' => $world->database]);
        DB::purge('pgsql');

        $world->backups = sys_get_temp_dir().'/lj-world-'.$world->database;
        config([
            'ops.backups.path' => $world->backups,
            'ops.backups.keep_free_percent' => 0,
            'ops.container' => true,
            'ops.backups.step_seconds.drain' => 3,
        ]);
        Faults::reset();
        Volume::fake(null);
        Storage::fake('local');
        Volume::ensure();

        return $world;
    }

    /** Drops every database of this world (the scratch one, and any restore or pre-restore copy) and its folders. */
    public function stop(): void
    {
        Faults::reset();
        Volume::fake(null);
        DB::purge('pgsql');
        foreach (self::maintenance()->select('select datname from pg_database where datname = ? or datname like ?', [$this->database, $this->database.'\\_%']) as $row) {
            self::maintenance()->statement('drop database if exists "'.$row->datname.'" with (force)');
        }
        Volume::removeTree($this->backups);
    }

    /** Makes the key pair of the owner (the real `age-keygen`); the server keeps only the recipient. */
    public function recipient(): BackupRecipient
    {
        $this->key = self::newKey();

        return BackupRecipient::query()->create([
            'recipient' => $this->key['recipient'],
            'fingerprint' => BackupRecipient::fingerprintOf($this->key['recipient']),
            'created_by' => User::query()->where('role', 'owner')->value('id'),
        ]);
    }

    /** @return array{secret: string, recipient: string} */
    public static function newKey(): array
    {
        $result = Proc::run(['age-keygen'], ['capture' => true, 'timeout' => 30]);
        if (! $result->ok() || preg_match('/^(AGE-SECRET-KEY-1[A-Z0-9]+)$/m', $result->stdout, $secret) !== 1 || preg_match('/(age1[a-z0-9]{58})/', $result->stdout.$result->stderr, $public) !== 1) {
            throw new RuntimeException('age-keygen did not make a key pair.');
        }

        return ['secret' => $secret[1], 'recipient' => $public[1]];
    }

    /**
     * Business data of a small company through the same requests a user makes: an owner, a company, a final quotation with its
     * PDF, a product with photo and thumbnail files, and opening stock. Returns what the tests check against.
     *
     * @return array{owner: User, company: Company, document: Document, product: Product}
     */
    public static function seedBusiness($test): array
    {
        $company = Company::factory()->create(['code' => 'C001', 'legal_name' => 'CV Contoh C001', 'legal_form' => 'CV', 'address' => 'Jl. Contoh No. 1', 'city' => 'Yogyakarta', 'phone' => '0274 000000', 'email' => 'kantor@example.test']);
        $signatory = new CompanySignatory(['name' => 'Penanda Contoh', 'position' => 'Direktur', 'is_default' => true]);
        $signatory->company_id = $company->id;
        $signatory->save();
        $owner = User::factory()->owner()->create();
        $test->actingAs($owner);
        $product = Product::factory()->create(['name' => 'Kertas A4 80 g', 'unit' => 'rim', 'kind' => 'goods', 'track_stock' => true]);
        StockChecks::stock($company, $product, '10', 52_000);

        $sha = hash('sha256', 'photo-bytes');
        Storage::disk('local')->put(ProductPhotos::path($sha, 'full'), 'photo-bytes');
        Storage::disk('local')->put(ProductPhotos::path($sha, 'thumb'), 'thumbnail');
        DB::table('products')->where('id', $product->id)->update(['photo_sha256' => $sha]);

        return ['owner' => $owner, 'company' => $company, 'document' => self::finalDocument($test, $company), 'product' => $product];
    }

    /** A draft quotation of a new project, made through the same request a user makes. */
    public static function draftDocument($test, Company $company, string $title = 'Proyek Contoh'): Document
    {
        $client = Client::factory()->create(['name' => 'Dinas Contoh Kota', 'address' => 'Jl. Klien Contoh No. 2', 'city' => 'Yogyakarta']);
        $project = Project::factory()->for($company)->for($client)->withItems([['Kertas A4', '10', 58000]])->create(['title' => $title]);
        $test->post("/projects/{$project->id}/documents", ['type' => 'PNW', 'client_uuid' => (string) Str::uuid()])->assertSessionHasNoErrors();

        return Document::query()->where('project_id', $project->id)->latest('id')->firstOrFail();
    }

    public static function finalDocument($test, Company $company, string $title = 'Proyek Contoh'): Document
    {
        $document = self::draftDocument($test, $company, $title);
        $test->postJson("/documents/{$document->id}/finalize", ['version' => $document->version, 'client_uuid' => (string) Str::uuid()])->assertOk();

        return $document->fresh();
    }

    /**
     * The owner's side of a recovery without a browser: uploads the package file in small chunks (each with its SHA-256), checks
     * it with the owner's key and accepts the recovery, which queues one request. Returns the recovery id, the request id and
     * the upload.
     *
     * @return array{id: string, request_id: int, repeated: bool, upload: array<string, mixed>}
     */
    public function accept(string $packageFile, string $mode = 'recovery'): array
    {
        $owner = User::query()->where('role', 'owner')->firstOrFail();
        config(['ops.backups.chunk_bytes' => 65536]);
        $size = (int) filesize($packageFile);
        $meta = Uploads::create($owner->id, basename($packageFile), $size, (string) Str::uuid());
        $in = fopen($packageFile, 'rb');
        foreach (range(0, $meta['total_chunks'] - 1) as $index) {
            $body = (string) fread($in, $meta['chunk_bytes']);
            Uploads::storeChunk($meta, $index, $body, hash('sha256', $body));
        }
        fclose($in);
        $meta = Uploads::complete($meta);
        RecoveryIntake::check($meta, $this->key['secret']);
        $meta = Uploads::find($meta['id']);

        return [...RecoveryIntake::accept($meta, $mode, $owner->id, (string) Str::uuid()), 'upload' => $meta];
    }

    /** Runs a queued recovery the way the ops container does (`ops:request`); returns the exit code. */
    public static function runRecovery(array $accepted): int
    {
        return Artisan::call('ops:request', ['id' => $accepted['request_id']]);
    }

    /**
     * Everything a failed recovery must leave exactly as it was (T-BAK-05): the business rows, the numbering sequences, every
     * file of the files volume with its hash, which database sits under the live name (its oid) and which databases of this world
     * exist. Operational bookkeeping (requests, runs, the log, the package catalog) legitimately changes and is left out.
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $sequences = [];
        foreach (['document_number_seq', 'product_code_seq'] as $name) {
            $row = DB::selectOne("select last_value, is_called from {$name}");
            $sequences[$name] = [(int) $row->last_value, (bool) $row->is_called];
        }
        $files = [];
        $root = Volume::filesRoot();
        if (is_dir($root)) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $relative = substr($file->getPathname(), strlen($root) + 1);
                if (! str_starts_with($relative, 'restore/')) {
                    $files[$relative] = hash_file('sha256', $file->getPathname());
                }
            }
            ksort($files);
        }
        $databases = array_map(fn ($row) => $row->datname, self::maintenance()->select('select datname from pg_database where datname = ? or datname like ? order by 1', [$this->database, $this->database.'\\_%']));

        return [
            'rows' => array_diff_key(self::counts(), array_flip(['ops_requests', 'system_runs', 'activity_log', 'backup_packages'])),
            'sequences' => $sequences,
            'files' => $files,
            'oid' => (int) DB::scalar('select oid::int from pg_database where datname = current_database()'),
            'databases' => $databases,
        ];
    }

    /** The files volume folder of this world. */
    public static function files(): string
    {
        return Volume::filesRoot();
    }

    /** How many rows each table holds right now (the checks compare packages and restores with it). @return array<string, int> */
    public static function counts(?string $connection = null): array
    {
        $db = DB::connection($connection);
        $out = [];
        foreach ($db->select("select tablename from pg_tables where schemaname = 'public' order by 1") as $row) {
            $out[$row->tablename] = in_array($row->tablename, ['sessions', 'cache', 'cache_locks'], true) ? 0 : (int) $db->scalar('select count(*) from "'.$row->tablename.'"');
        }

        return $out;
    }

    public static function guard(): int
    {
        return (int) trim((string) Storage::disk('local')->get(NumberingGuard::PATH));
    }

    /** Runs one statement as the maintenance login on the cluster: a scratch database or role of a test, synthetic only. */
    public static function admin(string $sql): void
    {
        self::maintenance()->statement($sql);
    }

    private static function maintenance(): Connection
    {
        config(['database.connections.world_maintenance' => [...config('database.connections.pgsql'), 'database' => 'postgres']]);

        return DB::connection('world_maintenance');
    }

    /** The migrated template the scratch databases are cloned from; made once per test process. */
    private static function golden(): string
    {
        if (self::$golden !== null) {
            return self::$golden;
        }
        $name = 'lj_s20_gold_'.getmypid();
        $maintenance = self::maintenance();
        self::dropAbandonedTemplates($maintenance);
        $maintenance->statement('drop database if exists "'.$name.'" with (force)');
        $maintenance->statement('create database "'.$name.'"');
        $original = config('database.connections.pgsql.database');
        config(['database.connections.pgsql.database' => $name]);
        DB::purge('pgsql');
        Artisan::call('migrate', ['--force' => true]);
        DB::purge('pgsql');
        config(['database.connections.pgsql.database' => $original]);
        // At shutdown the application is gone (its facades are flushed), so the template is dropped over a plain connection.
        $login = config('database.connections.pgsql');
        register_shutdown_function(function () use ($name, $login) {
            try {
                $pdo = new \PDO("pgsql:host={$login['host']};port={$login['port']};dbname=postgres", $login['username'], $login['password']);
                $pdo->exec('drop database if exists "'.$name.'" with (force)');
            } catch (\Throwable) {
            }
        });

        return self::$golden = $name;
    }

    /**
     * Templates of earlier test processes that ended without running their shutdown function (the workers of a parallel run are
     * killed by their parent, a timeout kills the rest) are dropped here, so the database server does not fill up. Only a name
     * whose process is gone is touched; a process that cannot be told about is left alone.
     */
    private static function dropAbandonedTemplates(Connection $maintenance): void
    {
        if (! function_exists('posix_kill')) {
            return;
        }
        foreach ($maintenance->select("select datname from pg_database where datname like 'lj\\_s20\\_gold\\_%'") as $row) {
            $pid = (int) substr($row->datname, strlen('lj_s20_gold_'));
            if ($pid <= 0 || $pid === getmypid() || posix_kill($pid, 0) || posix_get_last_error() === 1) {
                continue;
            }
            try {
                $maintenance->statement('drop database if exists "'.$row->datname.'" with (force)');
            } catch (\Throwable) {
                // Another process is dropping the same one.
            }
        }
    }

    private static function requireTools(): void
    {
        if (self::$toolsChecked) {
            return;
        }
        $missing = [];
        foreach ([
            [config('ops.bin.age'), '--version'], ['age-keygen', '--version'], [config('ops.bin.pg_dump'), '--version'],
            [config('ops.bin.pg_restore'), '--version'], [config('ops.bin.rclone'), 'version'],
        ] as [$bin, $flag]) {
            try {
                if (! Proc::run([$bin, $flag], ['capture' => true, 'timeout' => 30, 'env' => Database::environment('backup')])->ok()) {
                    $missing[] = $bin;
                }
            } catch (\Throwable) {
                $missing[] = $bin;
            }
        }
        if ($missing !== []) {
            // A missing tool is a failure, never a silent skip: these tests are the proof of the backups (T-BAK, T-OPS-03).
            throw new RuntimeException('Required tool(s) missing for the backup tests: '.implode(', ', $missing).'. Install age, rclone and the PostgreSQL 18 client, or point BACKUP_*_BIN at them.');
        }
        self::$toolsChecked = true;
    }
}
