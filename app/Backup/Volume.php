<?php

namespace App\Backup;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * The backups volume `latansajogja-backups` (docs/10 §5, §8) and the files volume it protects. Layout under the backups
 * root, every folder mode 0700 and every file 0600:
 *
 *   packages/   verified packages (`*.backup.age`) and their sidecars (`*.backup.age.json`)
 *   tmp/        work folders of a running backup; removed when it ends, whatever the outcome
 *   incoming/   uploads for a recovery and their extracted staging
 *   recovery/   the durable control files of recoveries (the database is swapped, these are not)
 */
final class Volume
{
    public const EXTENSION = '.backup.age';

    /** @var array{free: int, total: int}|null Disk sizes a test pretends the volume has. */
    private static ?array $fake = null;

    /** Tests only: makes the volume report these sizes (null restores the real disk). */
    public static function fake(?int $free, ?int $total = null): void
    {
        self::$fake = $free === null ? null : ['free' => $free, 'total' => $total ?? max($free, 1) * 10];
    }

    public static function root(): string
    {
        return rtrim((string) config('ops.backups.path'), '/');
    }

    public static function packages(): string
    {
        return self::root().'/packages';
    }

    public static function tmp(): string
    {
        return self::root().'/tmp';
    }

    public static function incoming(): string
    {
        return self::root().'/incoming';
    }

    public static function recovery(): string
    {
        return self::root().'/recovery';
    }

    /** The folder with the application's files (the private disk). */
    public static function filesRoot(): string
    {
        return rtrim(Storage::disk('local')->path(''), '/');
    }

    public static function ensure(): void
    {
        foreach ([self::root(), self::packages(), self::tmp(), self::incoming(), self::recovery()] as $directory) {
            self::directory($directory);
        }
    }

    public static function directory(string $path): void
    {
        if (! is_dir($path) && ! @mkdir($path, 0700, true) && ! is_dir($path)) {
            throw new RuntimeException('A folder of the backups volume cannot be created.');
        }
    }

    public static function freeBytes(): int
    {
        self::directory(self::root());

        return self::$fake['free'] ?? (int) floor((float) @disk_free_space(self::root()));
    }

    public static function totalBytes(): int
    {
        self::directory(self::root());

        return self::$fake['total'] ?? (int) floor((float) @disk_total_space(self::root()));
    }

    /** `latansajogja-{YYYYMMDD}-{HHmmss}-{kind}.backup.age` in WIB, the time the owner reads (docs/10 §8). */
    public static function packageName(CarbonInterface $at, string $kind): string
    {
        return 'latansajogja-'.$at->setTimezone('Asia/Jakarta')->format('Ymd-His').'-'.str_replace('_', '-', $kind).self::EXTENSION;
    }

    public static function isPackageName(string $name): bool
    {
        return preg_match('/^latansajogja-\d{8}-\d{6}-(daily|weekly|monthly|manual|pre-migration|pre-recovery)\.backup\.age$/', $name) === 1;
    }

    public static function packagePath(string $name): string
    {
        return self::packages().'/'.$name;
    }

    /** Creates an empty file with mode 0600 (never wider, whatever the umask) and returns its path. */
    public static function secretFile(string $path): string
    {
        self::directory(dirname($path));
        $handle = @fopen($path, 'x');
        if ($handle === false) {
            throw new RuntimeException('A work file cannot be created.');
        }
        fclose($handle);
        chmod($path, 0600);

        return $path;
    }

    /** A work folder of mode 0700 below `$parent`, named at random. */
    public static function workFolder(string $parent): string
    {
        self::directory($parent);
        for ($try = 0; $try < 5; $try++) {
            $path = $parent.'/'.bin2hex(random_bytes(8));
            if (@mkdir($path, 0700)) {
                return $path;
            }
        }
        throw new RuntimeException('A work folder cannot be created.');
    }

    /** Removes a folder tree of this volume (work folders, staging, scratch files). Never follows a link out of it. */
    public static function removeTree(string $path): void
    {
        if ($path === '' || ! file_exists($path) && ! is_link($path)) {
            return;
        }
        if (is_link($path) || is_file($path)) {
            @unlink($path);

            return;
        }
        $items = @scandir($path) ?: [];
        foreach ($items as $item) {
            if ($item !== '.' && $item !== '..') {
                self::removeTree($path.'/'.$item);
            }
        }
        @rmdir($path);
    }

    /** `1,5 GB`-style size for the owner. */
    public static function format(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $value = (float) max($bytes, 0);
        $unit = 0;
        while ($value >= 1024 && $unit < count($units) - 1) {
            $value /= 1024;
            $unit++;
        }

        return ($unit === 0 ? (string) (int) $value : number_format($value, $value >= 10 ? 0 : 1, ',', '.')).' '.$units[$unit];
    }
}
