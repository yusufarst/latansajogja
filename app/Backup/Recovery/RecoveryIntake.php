<?php

namespace App\Backup\Recovery;

use App\Backup\OpsQueue;
use App\Backup\PackageChecker;
use App\Backup\Recoveries;
use App\Backup\Refusal;
use App\Backup\Uploads;
use App\Backup\Volume;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The web side of a recovery (docs/10 §9 steps 1–5): the owner's checked upload becomes a recovery that the ops container
 * carries out. It checks a finished upload with the owner's key (A-BAK-13) and, after the owner's confirmation, records the
 * recovery's control file and queues one request for it (A-BAK-14). It does no restoring and never touches the live data.
 */
final class RecoveryIntake
{
    /**
     * Reads the uploaded package with the key (kept in memory only) and extracts it into the upload's staging folder.
     *
     * @param  array<string, mixed>  $upload
     * @return array<string, mixed> what the owner sees before confirming
     *
     * @throws Refusal
     */
    public static function check(array $upload, string $identity): array
    {
        $directory = Uploads::path((string) $upload['id']);
        if (! in_array($upload['status'] ?? '', ['complete', 'checked'], true) || ! is_file($directory.'/package.age')) {
            throw new Refusal('PACKAGE_CORRUPT', [], 'The upload is not complete.');
        }
        if (self::usedByOpenRecovery((string) $upload['id'])) {
            throw new Refusal('RECOVERY_OPEN', [], 'A recovery uses this upload.');
        }
        @unlink($directory.'/manifest.json');
        $upload['status'] = 'complete';
        unset($upload['summary'], $upload['checked_at']);
        Uploads::save($upload);

        $summary = (new PackageChecker)->check($directory.'/package.age', $identity, $directory.'/staging', $directory.'/manifest.json');
        $upload['status'] = 'checked';
        $upload['checked_at'] = gmdate('c');
        $upload['summary'] = $summary;
        Uploads::save($upload);

        return $summary;
    }

    /**
     * Accepts the recovery: the control file, then one request in the queue. The same client_uuid returns the first recovery.
     *
     * @param  array<string, mixed>  $upload  a checked upload
     * @return array{id: string, request_id: int, repeated: bool}
     *
     * @throws Refusal RECOVERY_NOT_READY, RECOVERY_OPEN, DISK_SPACE or OPS_BUSY
     */
    public static function accept(array $upload, string $mode, int $userId, string $clientUuid): array
    {
        $existing = OpsQueue::existing($clientUuid);
        if ($existing !== null && ($existing->payload['recovery'] ?? null) !== null) {
            return ['id' => (string) $existing->payload['recovery'], 'request_id' => $existing->id, 'repeated' => true];
        }
        $directory = Uploads::path((string) $upload['id']);
        $manifestPath = $directory.'/manifest.json';
        if (($upload['status'] ?? '') !== 'checked' || ! is_file($directory.'/staging/db.dump') || ! is_file($manifestPath)) {
            throw new Refusal('RECOVERY_NOT_READY', [], 'The package has not been checked with the key.');
        }
        if (Recoveries::open() !== []) {
            throw new Refusal('RECOVERY_OPEN', [], 'Another recovery is open.');
        }
        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        if (! is_array($manifest)) {
            throw new Refusal('RECOVERY_NOT_READY', [], 'The checked manifest cannot be read.');
        }
        $needed = Recoveries::needed(self::liveBytes(), (int) $upload['size']);
        $free = Volume::freeBytes();
        if ($free < $needed) {
            throw new Refusal('DISK_SPACE', ['perlu' => Volume::format($needed), 'tersedia' => Volume::format($free)], 'Not enough free space for the recovery.');
        }

        $id = RecoveryControl::newId();
        RecoveryControl::create($id, [
            'status' => 'queued',
            'mode' => $mode === 'rehearsal' ? 'rehearsal' : 'recovery',
            'requested_by' => $userId,
            'client_uuid' => $clientUuid,
            'upload_id' => (string) $upload['id'],
            'staging' => $directory.'/staging',
            'manifest_path' => $manifestPath,
            'package_size' => (int) $upload['size'],
            'package_sha256' => $upload['sha256'] ?? null,
            'package_created_at' => $manifest['created_at']['utc'] ?? null,
        ]);
        try {
            $request = OpsQueue::enqueue('recovery', ['recovery' => $id, 'mode' => $mode === 'rehearsal' ? 'rehearsal' : 'recovery'], $userId, $clientUuid);
        } catch (Throwable $e) {
            Volume::removeTree(RecoveryControl::directory($id));
            throw $e;
        }
        if ($request->repeated) {
            // A concurrent twin won: this control file is a duplicate of the first one.
            Volume::removeTree(RecoveryControl::directory($id));
            $first = OpsQueue::existing($clientUuid);

            return ['id' => (string) ($first?->payload['recovery'] ?? ''), 'request_id' => $request->id, 'repeated' => true];
        }

        return ['id' => $id, 'request_id' => $request->id, 'repeated' => false];
    }

    private static function usedByOpenRecovery(string $uploadId): bool
    {
        foreach (Recoveries::open() as $recovery) {
            if (($recovery['upload_id'] ?? null) === $uploadId) {
                return true;
            }
        }

        return false;
    }

    private static function liveBytes(): int
    {
        try {
            return (int) DB::scalar('select pg_database_size(current_database())');
        } catch (Throwable) {
            return 0;
        }
    }
}
