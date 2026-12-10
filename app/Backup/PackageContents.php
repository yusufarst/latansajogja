<?php

namespace App\Backup;

use App\Backup\Tar\TarReader;

/**
 * Reads the tar inside a package in the order of docs/10 §8: tar safety (inside {@see TarReader}), then the manifest
 * (application, format, schema), then every file against its recorded SHA-256. With a staging folder it also extracts
 * `db.dump` and `files/…` into it (folders 0700, files 0600); without one it only checks.
 *
 * It never trusts a name: only `manifest.json` (first), `db.dump` and the paths the manifest lists are accepted, each once.
 */
final class PackageContents
{
    public const MAX_MANIFEST_BYTES = 128 * 1024 * 1024;

    /**
     * Step 2 of docs/10 §8 on its own: walks the whole archive, headers only, and enforces the safety rules (names, entry
     * types, at most the allowed entries, declared sizes within 4 × the package and below the free space). Run inside the
     * authenticating pass of `age`, so it is reached only for a payload that authenticated, and before any manifest is read.
     *
     * @throws Refusal
     */
    public static function scan(ByteSource $plain, int $packageBytes, ?int $freeBytes = null): void
    {
        $reader = new TarReader($plain, (int) config('ops.backups.max_entries'), max(1, $packageBytes) * (int) config('ops.backups.max_expansion'));
        while ($reader->next() !== null) {
            // headers are checked inside next(); the body is skipped by the next call
        }
        $expanded = $reader->counts()['expanded'];
        if ($freeBytes !== null && $expanded >= $freeBytes) {
            throw new Refusal('DISK_SPACE', ['perlu' => Volume::format($expanded), 'tersedia' => Volume::format($freeBytes)], 'The expanded package does not fit.');
        }
    }

    /**
     * @param  int  $packageBytes  size of the encrypted file (the expansion limit is a multiple of it)
     * @param  int|null  $freeBytes  free space the expanded package must stay below; null skips the check
     * @param  list<string>|null  $migrations  this release's migrations (tests may inject)
     * @return array<string, mixed> the validated manifest
     *
     * @throws Refusal
     */
    public static function read(ByteSource $plain, int $packageBytes, ?string $staging = null, ?int $freeBytes = null, ?array $migrations = null, ?int $maxExpanded = null): array
    {
        $reader = new TarReader(
            $plain,
            (int) config('ops.backups.max_entries'),
            $maxExpanded ?? max(1, $packageBytes) * (int) config('ops.backups.max_expansion'),
        );

        $first = $reader->next();
        if ($first === null || $first->name !== 'manifest.json') {
            throw new Refusal('PACKAGE_INVALID', [], 'The package does not start with its manifest.');
        }
        if ($first->size > self::MAX_MANIFEST_BYTES) {
            throw new Refusal('PACKAGE_TOO_LARGE', [], 'The manifest is absurdly large.');
        }
        $json = '';
        while (($chunk = $reader->read(1_048_576)) !== '') {
            $json .= $chunk;
        }
        try {
            $manifest = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new Refusal('PACKAGE_INVALID', [], 'The manifest is not valid JSON.');
        }
        $manifest = Manifest::validate($manifest, $migrations);

        $expected = ['db.dump' => $manifest['db']];
        $total = (int) $manifest['db']['size'];
        foreach ($manifest['files'] as $file) {
            $expected[$file['path']] = $file;
            $total += (int) $file['size'];
        }
        if ($freeBytes !== null && $total >= $freeBytes) {
            throw new Refusal('DISK_SPACE', ['perlu' => Volume::format($total), 'tersedia' => Volume::format($freeBytes)], 'The expanded package does not fit.');
        }

        $seen = [];
        while (($entry = $reader->next()) !== null) {
            $want = $expected[$entry->name] ?? null;
            if ($want === null || isset($seen[$entry->name])) {
                throw new Refusal('PACKAGE_INVALID', [], 'The package holds a file its manifest does not list.');
            }
            if ($entry->size !== (int) $want['size']) {
                throw new Refusal('PACKAGE_HASH_MISMATCH', ['berkas' => $entry->name], 'A file has another size than recorded.');
            }
            $seen[$entry->name] = true;

            $out = $staging === null ? null : self::open($staging, $entry->name);
            $hash = hash_init('sha256');
            try {
                while (($chunk = $reader->read(1_048_576)) !== '') {
                    hash_update($hash, $chunk);
                    if ($out !== null && fwrite($out, $chunk) !== strlen($chunk)) {
                        throw new Refusal('DISK_SPACE', ['perlu' => Volume::format($total), 'tersedia' => Volume::format((int) @disk_free_space($staging))], 'The staging area is full.');
                    }
                }
            } finally {
                if ($out !== null) {
                    fclose($out);
                }
            }
            if (! hash_equals((string) $want['sha256'], hash_final($hash))) {
                throw new Refusal('PACKAGE_HASH_MISMATCH', ['berkas' => $entry->name], 'A file does not match its recorded SHA-256.');
            }
        }
        if (count($seen) !== count($expected)) {
            throw new Refusal('PACKAGE_INVALID', [], 'The package lacks a file its manifest lists.');
        }

        return $manifest;
    }

    /** @return resource */
    private static function open(string $staging, string $name)
    {
        $path = $staging.'/'.$name;
        Volume::directory(dirname($path));
        $handle = @fopen($path, 'xb');
        if ($handle === false) {
            throw new Refusal('PACKAGE_UNSAFE', [], 'A package file cannot be placed in staging.');
        }
        chmod($path, 0600);

        return $handle;
    }
}
