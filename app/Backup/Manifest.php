<?php

namespace App\Backup;

use App\Ops\SchemaState;
use Illuminate\Database\Migrations\Migrator;

/**
 * `manifest.json` of a package (docs/10 §8): what the package is, what it holds and how to check it. Reading refuses the
 * package of another application, a newer format, a manifest this server did not seal ({@see ManifestSeal}) and a schema
 * newer than this release, each with its own code.
 */
final class Manifest
{
    public const FORMAT = 1;

    public const APPLICATION = 'latansajogja';

    /** The migration names this release knows, oldest first. @return list<string> */
    public static function knownMigrations(): array
    {
        /** @var Migrator $migrator */
        $migrator = app('migrator');

        return array_keys($migrator->getMigrationFiles([...$migrator->paths(), database_path('migrations')]));
    }

    /**
     * Checks a decoded manifest. `$migrations` is this release's migration list (injectable for tests).
     *
     * @param  list<string>|null  $migrations
     *
     * @throws Refusal
     */
    public static function validate(mixed $manifest, ?array $migrations = null): array
    {
        if (! is_array($manifest) || array_is_list($manifest)) {
            throw new Refusal('PACKAGE_INVALID', [], 'The manifest is not an object.');
        }
        $application = $manifest['application'] ?? null;
        if ($application !== self::APPLICATION) {
            $shown = is_string($application) ? preg_replace('/[^A-Za-z0-9 ._-]/', '', mb_substr($application, 0, 40)) : '?';
            throw new Refusal('PACKAGE_FOREIGN', ['aplikasi' => $shown === '' ? '?' : $shown], 'The package belongs to another application.');
        }
        $format = $manifest['format'] ?? null;
        if (! is_int($format) || $format < 1) {
            throw new Refusal('PACKAGE_INVALID', [], 'The manifest has no format version.');
        }
        if ($format > self::FORMAT) {
            throw new Refusal('PACKAGE_NEWER_FORMAT', [], "Package format {$format} is newer than ".self::FORMAT.'.');
        }
        // The origin: only a manifest this server sealed is read further (docs/10 §8 step 3).
        ManifestSeal::verify($manifest);

        $listed = $manifest['migrations'] ?? null;
        if (! is_array($listed) || ! array_is_list($listed) || $listed === [] || array_filter($listed, fn ($m) => ! is_string($m)) !== []) {
            throw new Refusal('PACKAGE_INVALID', [], 'The manifest lists no migrations.');
        }
        $known = array_flip($migrations ?? self::knownMigrations());
        foreach ($listed as $name) {
            if (! isset($known[$name])) {
                throw new Refusal('PACKAGE_NEWER_SCHEMA', [], 'The package has a migration this release does not know.');
            }
        }

        $db = $manifest['db'] ?? null;
        if (! is_array($db) || ($db['path'] ?? null) !== 'db.dump' || ! self::validSize($db['size'] ?? null) || ! self::validHash($db['sha256'] ?? null)) {
            throw new Refusal('PACKAGE_INVALID', [], 'The manifest has no valid database dump entry.');
        }
        $files = $manifest['files'] ?? null;
        if (! is_array($files) || ! array_is_list($files)) {
            throw new Refusal('PACKAGE_INVALID', [], 'The manifest has no file list.');
        }
        $seen = [];
        foreach ($files as $file) {
            $path = is_array($file) ? ($file['path'] ?? null) : null;
            if (! is_string($path) || ! str_starts_with($path, 'files/') || isset($seen[$path]) || ! self::validSize($file['size'] ?? null) || ! self::validHash($file['sha256'] ?? null)) {
                throw new Refusal('PACKAGE_INVALID', [], 'The manifest has an invalid file entry.');
            }
            $seen[$path] = true;
        }
        $counts = $manifest['row_counts'] ?? null;
        if (! is_array($counts) || array_filter($counts, fn ($n) => ! is_int($n) || $n < 0) !== []) {
            throw new Refusal('PACKAGE_INVALID', [], 'The manifest has no valid row counts.');
        }
        $created = $manifest['created_at']['utc'] ?? null;
        if (! is_string($created) || strtotime($created) === false) {
            throw new Refusal('PACKAGE_INVALID', [], 'The manifest has no creation time.');
        }
        foreach (['numbering', 'postgres'] as $section) {
            if (! is_array($manifest[$section] ?? null)) {
                throw new Refusal('PACKAGE_INVALID', [], "The manifest has no {$section} section.");
            }
        }

        return $manifest;
    }

    /** The migrations of this release the package has not run (an older package restores into an older schema). @return list<string> */
    public static function behind(array $manifest): array
    {
        return array_values(array_diff(self::knownMigrations(), $manifest['migrations']));
    }

    public static function validHash(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[0-9a-f]{64}$/', $value) === 1;
    }

    private static function validSize(mixed $value): bool
    {
        return is_int($value) && $value >= 0;
    }

    /** True when the migrations table lists a migration this release does not know (the live schema is ahead). */
    public static function liveSchemaIsAhead(): bool
    {
        return SchemaState::unknownRan() !== [];
    }
}
