<?php

namespace App\Ops;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Writes `system_runs` (docs/03 §3.10): one row per scheduled or operator task. The owner's *Perlu perhatian* list
 * reads the newest finished row of each task. A task that runs before the table exists (the migration that creates
 * it) records nothing and never fails because of that.
 */
final class SystemRuns
{
    public const PRUNE = 'prune';

    public const MIGRATE = 'migrate';

    public const INTEGRITY = 'integrity';

    /** Written by the backup module (S20). */
    public const BACKUP = 'backup';

    public const RETENTION = 'retention';

    public const BACKUP_SKIPPED = 'backup_skipped';

    public const OFFSITE_COPY = 'offsite_copy';

    /** Prefix written on carried-over rows closed in a restored database so health checks do not treat them as real failures. */
    public const CARRIED_OVER_PREFIX = 'Ditutup saat pemulihan ';

    /** Indonesian names for the owner's list. */
    public const LABELS = [
        self::PRUNE => 'Pembersihan berkas',
        self::MIGRATE => 'Migrasi database',
        self::INTEGRITY => 'Pemeriksaan integritas',
        self::BACKUP => 'Cadangan',
        self::RETENTION => 'Pemangkasan retensi cadangan',
        self::BACKUP_SKIPPED => 'Cadangan dilewati',
        self::OFFSITE_COPY => 'Salinan eksternal otomatis',
    ];

    /** Starts a run and returns its id, or null when the table does not exist yet. */
    public static function start(string $task): ?int
    {
        if (! Schema::hasTable('system_runs')) {
            return null;
        }

        return (int) DB::table('system_runs')->insertGetId(['task' => $task, 'started_at' => now()]);
    }

    public static function finish(?int $id, bool $ok, ?string $message = null): void
    {
        if ($id === null) {
            return;
        }
        DB::table('system_runs')->where('id', $id)->update([
            'finished_at' => now(),
            'ok' => $ok,
            'message' => $message === null ? null : mb_substr($message, 0, 500),
        ]);
    }

    /** Records a run that is already over. */
    public static function record(string $task, bool $ok, ?string $message = null): void
    {
        self::finish(self::start($task), $ok, $message);
    }

    /** Whether a `system_runs` row was closed only because it was carried over from a restored backup dump. */
    public static function isCarriedOver(object $run): bool
    {
        return str_starts_with((string) ($run->message ?? ''), self::CARRIED_OVER_PREFIX);
    }

    /** A failure message safe to store and show: the exception class and its first line, never a trace. */
    public static function failure(Throwable $e): string
    {
        $line = trim(strtok($e->getMessage(), "\n") ?: '');

        return mb_substr(class_basename($e).($line === '' ? '' : ': '.$line), 0, 300);
    }

    /**
     * The newest finished run of each task, keyed by task.
     *
     * @return array<string, object{task: string, ok: bool, finished_at: string, message: string|null}>
     */
    public static function latest(): array
    {
        if (! Schema::hasTable('system_runs')) {
            return [];
        }
        $rows = DB::select('select distinct on (task) task, ok, finished_at, message from system_runs
            where finished_at is not null order by task, finished_at desc, id desc');

        return collect($rows)->keyBy('task')->all();
    }

    /** The time of the newest successful run of `$task`, or null. */
    public static function lastSuccess(string $task): ?CarbonImmutable
    {
        if (! Schema::hasTable('system_runs')) {
            return null;
        }
        $at = DB::table('system_runs')->where('task', $task)->where('ok', true)->whereNotNull('finished_at')->max('finished_at');

        return $at === null ? null : CarbonImmutable::parse($at);
    }
}
