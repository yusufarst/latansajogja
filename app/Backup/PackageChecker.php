<?php

namespace App\Backup;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Reads an uploaded package with the owner's private key (docs/10 §8, §9 steps 2–3; A-BAK-13) in the order of §8: age
 * authentication of the whole payload, tar safety, manifest (application, format, schema), per-file hashes. It extracts into
 * the isolated staging folder, and shows what the package holds and what a restore would lose. The key arrives in memory and
 * goes to `age` on standard input; it is never written, logged or returned. Any refusal removes the staging folder and
 * changes nothing else.
 */
final class PackageChecker
{
    /**
     * @return array<string, mixed> the summary for the owner
     *
     * @throws Refusal
     */
    public function check(string $packageFile, string $identity, string $staging, ?string $manifestOut = null): array
    {
        if (! is_file($packageFile)) {
            throw new Refusal('PACKAGE_CORRUPT', [], 'The uploaded file is missing.');
        }
        $size = (int) filesize($packageFile);
        $timeout = (int) config('ops.backups.check_seconds');
        Volume::removeTree($staging);
        Volume::directory($staging);
        $manifest = null;

        try {
            // Steps 1 and 2 of docs/10 §8: the whole payload must authenticate, and the archive must be safe. One pass does both;
            // `age`'s verdict outranks anything the archive reader saw, so authentication comes first.
            Age::decrypt($packageFile, $identity, fn (ByteSource $plain) => PackageContents::scan($plain, $size, Volume::freeBytes()), $timeout);
            // Steps 3 and 4: manifest, then every file against its hash, extracted into staging.
            Age::decrypt($packageFile, $identity, function (ByteSource $plain) use ($size, $staging, &$manifest): void {
                $manifest = PackageContents::read($plain, $size, $staging, Volume::freeBytes());
            }, $timeout);
            // Step 5: the dump holds only what this application creates, checked before anything is shown or confirmed.
            if ($manifest !== null) {
                Pg::checkDump($staging.'/db.dump', $timeout);
            }
        } catch (Throwable $e) {
            Volume::removeTree($staging);
            throw $e;
        }
        if ($manifest === null) {
            Volume::removeTree($staging);
            throw new Refusal('PACKAGE_INVALID', [], 'The package holds no manifest.');
        }
        if ($manifestOut !== null) {
            // The checked manifest travels with the staging folder, so a recovery reads what was checked.
            file_put_contents($manifestOut, json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            chmod($manifestOut, 0600);
        }

        return $this->summary($manifest, $size);
    }

    /** @return array<string, mixed> */
    public function summary(array $manifest, int $packageBytes): array
    {
        $counts = $manifest['row_counts'];
        $needed = Recoveries::needed(self::liveDatabaseBytes(), $packageBytes);
        $free = Volume::freeBytes();

        return [
            'created_at' => $manifest['created_at'],
            'kind' => $manifest['kind'] ?? null,
            'release' => $manifest['release'] ?? null,
            'counts' => [
                'companies' => $counts['companies'] ?? 0,
                'projects' => $counts['projects'] ?? 0,
                'documents' => $counts['documents'] ?? 0,
                'stock_records' => $counts['stock_records'] ?? 0,
                'files' => count($manifest['files']),
            ],
            'older_schema' => Manifest::behind($manifest) !== [],
            'newer' => $this->newerThan((string) $manifest['created_at']['utc']),
            'needed_bytes' => $needed,
            'free_bytes' => $free,
            'capacity_ok' => $free >= $needed,
        ];
    }

    /** Records of the live database newer than the package: what the restore would lose (docs/10 §9 step 3). @return array<string, int> */
    private function newerThan(string $utc): array
    {
        $out = [];
        foreach (['projects', 'documents', 'stock_records', 'invoices', 'payments', 'purchases'] as $table) {
            $out[$table] = Schema::hasTable($table) && Schema::hasColumn($table, 'created_at')
                ? (int) DB::table($table)->where('created_at', '>', $utc)->count()
                : 0;
        }

        return $out;
    }

    private static function liveDatabaseBytes(): int
    {
        try {
            return (int) DB::scalar('select pg_database_size(current_database())');
        } catch (Throwable) {
            return 0;
        }
    }
}
