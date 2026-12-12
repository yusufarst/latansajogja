<?php

namespace App\Backup;

use App\Backup\Tar\TarWriter;
use App\Models\BackupPackage;
use App\Models\BackupRecipient;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Builds one backup package (docs/10 §8, T-BAK-02). It does not take the operations lock: {@see BackupService} does, or
 * `app:migrate` already holds it.
 *
 *  1. Membuat: one repeatable-read snapshot of the database (read-only backup login) gives the row counts, the numbering
 *     marks and the list of referenced files, and feeds `pg_dump --format=custom --snapshot`; the files are read after it.
 *  2. Memeriksa: the finished tar is read back with the same strict reader a restore uses (manifest, every hash) and
 *     `pg_restore --list` must accept the dump.
 *  3. Mengenkripsi: streamed through `age` to the public recipient. The server holds no private key, so it cannot read it back.
 *  4. Menyalin: renamed from `tmp/` into `packages/` in one step.
 *  5. Memverifikasi: the file is read back, its SHA-256 compared with the recorded one, the sidecar written; only then the
 *     row is `terverifikasi`.
 *
 * Everything lives in a work folder of mode 0700 that is removed whatever happens. A failure after the rename removes the
 * package again: a failed run leaves no package.
 */
final class PackageBuilder
{
    public const STEPS = ['Membuat', 'Memeriksa', 'Mengenkripsi', 'Menyalin', 'Memverifikasi', 'Selesai'];

    /** Free space assumed when no package exists yet to measure by. */
    private const FIRST_PACKAGE_ESTIMATE = 256 * 1024 * 1024;

    /** @param  (callable(string, int): void)|null  $progress  called with the step name and its index */
    public function __construct(private readonly mixed $progress = null) {}

    /** The kind a scheduled package gets by its date in WIB: the 1st is monthly, a Sunday weekly, else daily. */
    public static function scheduledKind(CarbonInterface $at): string
    {
        $local = $at->setTimezone('Asia/Jakarta');

        return match (true) {
            $local->day === 1 => 'monthly',
            $local->dayOfWeek === 0 => 'weekly',
            default => 'daily',
        };
    }

    /**
     * @throws Refusal when no recipient exists or the disk is too full
     * @throws RuntimeException when any part of the build or of its checks fails (the message holds no secret)
     */
    public function build(string $kind, ?int $userId = null): BackupPackage
    {
        if (! in_array($kind, BackupPackage::KINDS, true)) {
            throw new RuntimeException("Unknown package kind {$kind}.");
        }
        $recipient = BackupRecipient::active() ?? throw new Refusal('BACKUP_NO_KEY');
        Volume::ensure();
        self::guardDisk();
        $work = Volume::workFolder(Volume::tmp());
        $final = null;
        $row = null;

        try {
            $this->step(0);
            $now = CarbonImmutable::now('UTC');
            $collected = $this->snapshot($work.'/db.dump');
            [$manifest, $plan] = $this->manifest($kind, $now, $collected, $work.'/db.dump');

            $tar = Volume::secretFile($work.'/package.tar');
            $this->writeTar($tar, $manifest, $work.'/db.dump', $plan);

            $this->step(1);
            $this->verifyTar($tar);
            Faults::check('backup.after_verify');
            Pg::list($work.'/db.dump');

            $this->step(2);
            $part = $work.'/package.age';
            Age::encrypt($recipient->recipient, $tar, $part, (int) config('ops.backups.step_seconds.default'));
            $sha256 = hash_file('sha256', $part);
            $size = (int) filesize($part);
            Faults::check('backup.after_encrypt');

            $this->step(3);
            $name = Volume::packageName($now, $kind);
            $final = Volume::packagePath($name);
            if (file_exists($final)) {
                throw new RuntimeException('A package of the same second exists already.');
            }
            $handle = fopen($part, 'rb');
            fsync($handle);
            fclose($handle);
            if (! rename($part, $final)) {
                throw new RuntimeException('The package cannot be moved into place.');
            }
            $row = new BackupPackage;
            $row->forceFill([
                'kind' => $kind,
                'state' => 'created',
                'file_name' => $name,
                'size_bytes' => $size,
                'sha256' => $sha256,
                'recipient_id' => $recipient->id,
                'recipient_fingerprint' => $recipient->fingerprint,
                'release' => $collected['manifest']['release'],
                'image_digest' => $collected['manifest']['image_digest'],
                'last_migration' => $collected['manifest']['last_migration'],
                'postgres_version' => $collected['manifest']['postgres']['server'],
                'summary' => $collected['summary'],
                'created_by' => $userId,
                'created_at' => $now,
            ])->save();
            Faults::check('backup.after_rename');

            $this->step(4);
            if ((int) filesize($final) !== $size || ! hash_equals($sha256, (string) hash_file('sha256', $final))) {
                throw new RuntimeException('The package on the volume does not match its recorded hash.');
            }
            $row->forceFill(['state' => 'verified', 'verified_at' => CarbonImmutable::now('UTC')])->save();
            BackupCatalog::writeSidecar($row);
            $this->step(5);

            return $row->refresh();
        } catch (Throwable $e) {
            // A failure leaves no package: not the file, not the row, not the sidecar.
            if ($final !== null) {
                @unlink($final);
                @unlink(BackupCatalog::sidecarPath(basename($final)));
            }
            if ($row !== null && $row->exists) {
                DB::table('backup_packages')->where('id', $row->id)->delete();
            }
            throw $e;
        } finally {
            Volume::removeTree($work);
        }
    }

    /**
     * Refuses to start when the disk could not hold a package and stay healthy: free space under 3 × the newest package
     * or the free share under the limit after it (docs/10 §8.2).
     */
    public static function guardDisk(): void
    {
        $newest = (int) (BackupCatalog::newest()?->size_bytes ?? 0);
        $estimate = $newest > 0 ? $newest : self::FIRST_PACKAGE_ESTIMATE;
        $free = Volume::freeBytes();
        $total = max(Volume::totalBytes(), 1);
        $need = (int) config('ops.backups.keep_free_multiple') * $estimate;
        $afterShare = (($free - $estimate) / $total) * 100;
        if ($free < $need || $afterShare < (float) config('ops.backups.keep_free_percent')) {
            throw new Refusal('DISK_SPACE', ['perlu' => Volume::format($need), 'tersedia' => Volume::format($free)], 'Free space is too low for a package.');
        }
    }

    /**
     * Takes the snapshot, dumps it and gathers what the manifest records.
     *
     * @return array{manifest: array<string, mixed>, files: array<string, string|null>, summary: array<string, int>}
     */
    private function snapshot(string $dump): array
    {
        $db = Database::connection('backup');
        $db->unprepared('BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY');
        try {
            $snapshot = (string) $db->scalar('select pg_export_snapshot()');
            $tables = array_map(fn ($r) => $r->tablename, $db->select("select tablename from pg_tables where schemaname = 'public' order by tablename"));
            $counts = [];
            foreach ($tables as $table) {
                $counts[$table] = in_array($table, Pg::EXCLUDED_DATA, true) ? 0 : (int) $db->scalar('select count(*) from "'.str_replace('"', '""', $table).'"');
            }
            $sequence = function (string $name) use ($db): int {
                $row = $db->selectOne("select last_value, is_called from {$name}");

                return $row->is_called ? (int) $row->last_value : 0;
            };
            $register = (int) $db->selectOne("select greatest(
                coalesce((select max(sequence) from document_issues where event = 'issued'), 0),
                coalesce((select max(to_sequence) from document_issues where event = 'reconciled'), 0)) as value")->value;
            $migrations = array_map(fn ($r) => $r->migration, $db->select('select migration from migrations order by id'));
            $database = $db->selectOne('select pg_encoding_to_char(encoding) as encoding, datcollate, datctype from pg_database where datname = current_database()');
            $server = (string) $db->scalar('show server_version');
            $files = FileSet::referenced($db);
            Faults::check('backup.snapshot');

            Pg::dump($snapshot, $dump, (int) config('ops.backups.step_seconds.restore_db'));
        } finally {
            try {
                $db->unprepared('ROLLBACK');
            } catch (Throwable) {
                // The session ends with the connection.
            }
        }

        $guard = Volume::filesRoot().'/'.FileSet::guardPath();
        $guardValue = is_file($guard) ? (int) trim((string) file_get_contents($guard)) : 0;

        return [
            'manifest' => [
                'release' => (string) config('app.version'),
                'image_digest' => config('ops.image_digest'),
                'last_migration' => $migrations === [] ? null : end($migrations),
                'migrations' => $migrations,
                'postgres' => ['server' => $server, 'dump' => Pg::dumpVersion()],
                'database' => ['encoding' => $database->encoding, 'collation' => $database->datcollate, 'ctype' => $database->datctype],
                'row_counts' => $counts,
                'excluded_data' => Pg::EXCLUDED_DATA,
                'numbering' => [
                    'document_number_seq' => $sequence('document_number_seq'),
                    'product_code_seq' => $sequence('product_code_seq'),
                    'register_max' => $register,
                    'guard' => $guardValue,
                ],
            ],
            'files' => $files,
            'summary' => [
                'companies' => $counts['companies'] ?? 0,
                'projects' => $counts['projects'] ?? 0,
                'documents' => $counts['documents'] ?? 0,
                'stock_records' => $counts['stock_records'] ?? 0,
                'files' => count($files) + ($guardValue > 0 || is_file($guard) ? 1 : 0),
            ],
        ];
    }

    /**
     * Reads every referenced file (hash pass) and the dump, then builds the manifest.
     *
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>} the manifest and the files to pack
     */
    private function manifest(string $kind, CarbonImmutable $now, array $collected, string $dump): array
    {
        $root = Volume::filesRoot();
        $plan = [];
        // A *Sebelum pemulihan* package is taken of a system that may already be damaged (that can be why it is recovered):
        // it keeps what exists and says in its manifest what did not, instead of refusing. Every other kind fails closed.
        $tolerant = $kind === 'pre_recovery';
        $missing = [];
        $mismatched = [];
        foreach ($collected['files'] as $relative => $expected) {
            $this->assertPortable($relative);
            $source = $root.'/'.$relative;
            if (! is_file($source) || is_link($source)) {
                if (! $tolerant) {
                    throw new RuntimeException("A referenced file is missing: {$relative}");
                }
                $missing[] = $relative;

                continue;
            }
            $sha = (string) hash_file('sha256', $source);
            if ($expected !== null && ! hash_equals($expected, $sha)) {
                if (! $tolerant) {
                    throw new RuntimeException("A file does not match the SHA-256 recorded in the database: {$relative}");
                }
                $mismatched[] = $relative;
            }
            $plan[] = ['path' => 'files/'.$relative, 'source' => $source, 'size' => (int) filesize($source), 'sha256' => $sha];
        }
        $guard = $root.'/'.FileSet::guardPath();
        if (is_file($guard)) {
            $content = (string) file_get_contents($guard);
            $plan[] = ['path' => 'files/'.FileSet::guardPath(), 'content' => $content, 'size' => strlen($content), 'sha256' => hash('sha256', $content)];
        }

        $manifest = ManifestSeal::sign([
            'format' => Manifest::FORMAT,
            'application' => Manifest::APPLICATION,
            'kind' => $kind,
            'created_at' => ['utc' => $now->format('Y-m-d\TH:i:s\Z'), 'wib' => $now->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP')],
            ...$collected['manifest'],
            'db' => ['path' => 'db.dump', 'size' => (int) filesize($dump), 'sha256' => (string) hash_file('sha256', $dump)],
            'files' => array_map(fn (array $f) => ['path' => $f['path'], 'size' => $f['size'], 'sha256' => $f['sha256']], $plan),
            ...($missing === [] && $mismatched === [] ? [] : ['incomplete' => ['missing_files' => $missing, 'mismatched_files' => $mismatched]]),
        ]);

        return [$manifest, $plan];
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @param  list<array<string, mixed>>  $plan
     */
    private function writeTar(string $tar, array $manifest, string $dump, array $plan): void
    {
        $dumpSize = $manifest['db']['size'];
        $dumpSha = $manifest['db']['sha256'];
        $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $out = fopen($tar, 'wb');
        if ($out === false) {
            throw new RuntimeException('The package work file cannot be opened.');
        }
        try {
            $writer = new TarWriter($out);
            $writer->addString('manifest.json', $json);
            if ($writer->addFile('db.dump', $dump, $dumpSize) !== $dumpSha) {
                throw new RuntimeException('The database dump changed while it was packaged.');
            }
            foreach ($plan as $file) {
                if (isset($file['content'])) {
                    $writer->addString($file['path'], $file['content']);

                    continue;
                }
                if ($writer->addFile($file['path'], $file['source'], $file['size']) !== $file['sha256']) {
                    throw new RuntimeException("A file changed while it was packaged: {$file['path']}");
                }
            }
            $writer->finish();
        } finally {
            fclose($out);
        }
    }

    /** Reads the tar back with the strict restore reader: safety, manifest, every hash. */
    private function verifyTar(string $tar): void
    {
        $in = fopen($tar, 'rb');
        try {
            PackageContents::read(new StreamSource($in), (int) filesize($tar));
        } catch (Refusal $e) {
            throw new RuntimeException('The package failed its own check: '.$e->getMessage());
        } finally {
            fclose($in);
        }
    }

    private function assertPortable(string $relative): void
    {
        if (preg_match('#^[A-Za-z0-9][A-Za-z0-9._ /+()@=,-]*$#', $relative) !== 1 || str_contains($relative, '..') || strlen($relative) > 240) {
            throw new RuntimeException("A referenced path cannot be packaged: {$relative}");
        }
    }

    private function step(int $index): void
    {
        if (is_callable($this->progress)) {
            ($this->progress)(self::STEPS[$index], $index);
        }
    }
}
