<?php

namespace App\Backup;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The owner's requests to the ops container (docs/10 §9, §10): the web container only queues a row in `ops_requests`
 * (status `queued`); `ops:work` starts it. One request at a time: anything queued or running refuses a new one with
 * OPS_BUSY, backed by the partial unique indexes of the schema, and a repeated client_uuid returns the first request.
 */
final class OpsQueue
{
    /** Minutes a request may wait for the ops container before it is closed as not started. */
    public const WAIT_MINUTES = 10;

    /**
     * @param  array<string, mixed>  $payload
     * @return object{id: int, kind: string, status: string, repeated: bool}
     *
     * @throws Refusal OPS_BUSY when another request is queued or running
     */
    public static function enqueue(string $kind, array $payload, ?int $userId, string $clientUuid): object
    {
        self::expire();
        $existing = self::byClientUuid($clientUuid);
        if ($existing !== null) {
            return (object) ['id' => (int) $existing->id, 'kind' => $existing->kind, 'status' => $existing->status, 'repeated' => true];
        }
        if (DB::table('ops_requests')->whereIn('status', ['queued', 'running'])->exists()) {
            throw new Refusal('OPS_BUSY');
        }
        try {
            $id = (int) DB::table('ops_requests')->insertGetId([
                'kind' => $kind,
                'status' => 'queued',
                'requested_by' => $userId,
                'release' => (string) config('app.version'),
                'payload' => json_encode([...$payload, 'client_uuid' => $clientUuid], JSON_THROW_ON_ERROR),
                'expires_at' => now()->addMinutes(self::WAIT_MINUTES),
            ]);
        } catch (UniqueConstraintViolationException) {
            // A concurrent request won the single queue place, or the same client_uuid just arrived.
            $existing = self::byClientUuid($clientUuid);
            if ($existing !== null) {
                return (object) ['id' => (int) $existing->id, 'kind' => $existing->kind, 'status' => $existing->status, 'repeated' => true];
            }
            throw new Refusal('OPS_BUSY');
        }

        return (object) ['id' => $id, 'kind' => $kind, 'status' => 'queued', 'repeated' => false];
    }

    /** The request an earlier call with this client_uuid made, if any (a retry returns the first one). */
    public static function existing(string $clientUuid): ?object
    {
        $row = self::byClientUuid($clientUuid);

        return $row === null ? null : (object) ['id' => (int) $row->id, 'kind' => $row->kind, 'status' => $row->status, 'payload' => json_decode((string) $row->payload, true) ?: [], 'repeated' => true];
    }

    /** The oldest request still waiting, or null. */
    public static function next(): ?object
    {
        self::expire();

        return DB::table('ops_requests')->where('status', 'queued')->orderBy('id')->first();
    }

    /** Requests that waited too long were never started: they are closed so a new one can be made. */
    public static function expire(): void
    {
        if (! Schema::hasTable('ops_requests')) {
            return;
        }
        $expired = DB::table('ops_requests')->where('status', 'queued')->whereNotNull('expires_at')->where('expires_at', '<', now())->get(['id', 'kind', 'payload']);
        self::sweepOrphanRecoveries();
        foreach ($expired as $row) {
            DB::table('ops_requests')->where('id', $row->id)->where('status', 'queued')->update([
                'status' => 'failed',
                'message' => 'Tidak dijalankan: kontainer operasi tidak mengambilnya tepat waktu.',
                'finished_at' => now(),
            ]);
            $payload = json_decode((string) $row->payload, true) ?: [];
            if ($row->kind === 'recovery' && isset($payload['recovery'])) {
                $control = Recovery\RecoveryControl::find((string) $payload['recovery']);
                if ($control !== null && ($control->state()['status'] ?? null) === 'queued') {
                    $control->update(['status' => 'failed', 'error' => ['code' => 'STEP_TIMEOUT', 'detail' => 'Not started in time.', 'phase' => 'accepted'], 'finished_at' => gmdate('c')]);
                }
            }
        }
    }

    /**
     * A recovery accepted by the web container whose request never reached the queue (the process died in between) has a
     * control file and no `ops_requests` row: after a quarter of an hour it is closed as not started, so it cannot hold
     * the "recovery open" state for ever.
     */
    private static function sweepOrphanRecoveries(): void
    {
        foreach (Recovery\RecoveryControl::all() as $state) {
            if (($state['status'] ?? null) !== 'queued' || strtotime((string) ($state['created_at'] ?? '')) > time() - 900) {
                continue;
            }
            $linked = DB::table('ops_requests')->whereIn('status', ['queued', 'running'])->whereRaw("payload->>'recovery' = ?", [(string) $state['id']])->exists();
            if (! $linked) {
                Recovery\RecoveryControl::find((string) $state['id'])?->update(['status' => 'failed', 'error' => ['code' => 'STEP_TIMEOUT', 'detail' => 'Never queued.', 'phase' => 'accepted'], 'finished_at' => gmdate('c')]);
            }
        }
    }

    public static function markFailed(int $id, string $message): void
    {
        DB::table('ops_requests')->where('id', $id)->whereIn('status', ['queued', 'running'])->update([
            'status' => 'failed',
            'message' => mb_substr($message, 0, 500),
            'finished_at' => now(),
        ]);
    }

    private static function byClientUuid(string $uuid): ?object
    {
        return DB::table('ops_requests')->whereRaw("payload->>'client_uuid' = ?", [$uuid])->first();
    }
}
