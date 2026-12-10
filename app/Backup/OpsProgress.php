<?php

namespace App\Backup;

use Illuminate\Support\Facades\DB;
use Throwable;

/** Live status of a running job (docs/10 §6 *Progress*): written into the `payload` of its `ops_requests` row. */
final class OpsProgress
{
    /** @param  list<string>  $steps */
    public static function set(?int $requestId, string $kind, array $steps, int $current, ?string $note = null): void
    {
        if ($requestId === null) {
            return;
        }
        $progress = ['kind' => $kind, 'steps' => $steps, 'current' => $current, 'step' => $steps[$current] ?? null, 'note' => $note, 'at' => now()->toIso8601String()];
        try {
            DB::update(
                "update ops_requests set payload = coalesce(payload, '{}'::jsonb) || jsonb_build_object('progress', ?::jsonb) where id = ?",
                [json_encode($progress, JSON_THROW_ON_ERROR), $requestId],
            );
        } catch (Throwable) {
            // Progress is for display only; a failed write never stops the job.
        }
    }
}
