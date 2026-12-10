<?php

namespace Tests\Support;

use App\Backup\BackupCatalog;
use App\Backup\Recovery\RecoveryControl;
use App\Backup\Uploads;
use App\Backup\Volume;
use App\Models\BackupPackage;
use App\Models\BackupRecipient;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Rows and files of the S-76 pages for the HTTP tests (T-BAK-01, T-SEC-01): a verified package with a file of the recorded
 * size and its sidecar, an upload of a user and a recovery control file, all on the backups volume of this test process
 * (`TestCase` points it at a private folder). The package file holds random bytes, not a real age file: the web layer only
 * lists, links and records copies of it, the real packages are made and read by the tests of tests/Backup.
 */
final class BackupFixtures
{
    /** A well-formed recipient (never a working key: the tests that need one use {@see BackupWorld::newKey()}). */
    public const RECIPIENT = 'age1qqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqqq00000000';

    public static function recipient(?string $recipient = null, ?User $by = null): BackupRecipient
    {
        $recipient ??= self::RECIPIENT;

        return BackupRecipient::query()->create([
            'recipient' => $recipient,
            'fingerprint' => BackupRecipient::fingerprintOf($recipient),
            'created_by' => $by?->id,
        ]);
    }

    public static function package(string $kind = 'manual', ?CarbonInterface $at = null, int $bytes = 2048, array $row = []): BackupPackage
    {
        Volume::ensure();
        $at = ($at ?? Carbon::now())->toImmutable();
        $name = Volume::packageName($at, $kind);
        $content = random_bytes($bytes);
        $path = Volume::packagePath($name);
        file_put_contents($path, $content);
        chmod($path, 0600);

        $package = new BackupPackage;
        $package->forceFill([
            'kind' => $kind,
            'state' => 'verified',
            'file_name' => $name,
            'size_bytes' => $bytes,
            'sha256' => hash('sha256', $content),
            'recipient_fingerprint' => BackupRecipient::fingerprintOf(self::RECIPIENT),
            'release' => 'test',
            'last_migration' => '2026_12_11_000001_create_backup_tables',
            'postgres_version' => 'PostgreSQL 18',
            'summary' => ['documents' => 0, 'files' => 0],
            'created_at' => $at,
            'verified_at' => $at->addSeconds(5),
            ...$row,
        ])->save();
        BackupCatalog::writeSidecar($package->refresh());

        return $package;
    }

    /** An upload of `$user` that is still receiving chunks. @return array<string, mixed> */
    public static function upload(User $user, ?string $id = null, string $status = 'receiving'): array
    {
        Volume::ensure();
        $id ??= (string) ((int) floor(microtime(true) * 1000));
        Volume::directory(Uploads::path($id));
        Volume::directory(Uploads::path($id).'/chunks');
        $meta = [
            'id' => $id,
            'user_id' => $user->id,
            'file_name' => 'cadangan.backup.age',
            'size' => 1024,
            'chunk_bytes' => (int) config('ops.backups.chunk_bytes'),
            'total_chunks' => 1,
            'client_uuid' => (string) Str::uuid(),
            'status' => $status,
            'created_at' => gmdate('c'),
        ];
        Uploads::save($meta);

        return $meta;
    }

    /** A recovery control file in a status that is not open, so nothing on the page or in the queue treats it as live. */
    public static function recovery(string $id = '20260601020000', string $status = 'failed'): RecoveryControl
    {
        Volume::ensure();

        return RecoveryControl::create($id, ['status' => $status, 'mode' => 'recovery', 'phase' => 'preflight']);
    }

    /**
     * One of each thing a route parameter of S-76 can name, for the authorization and scope matrices. The recovery is failed
     * (closing it is refused, never performed), so the matrix proves who may call, not what the call does.
     *
     * @return array<string, int|string>
     */
    public static function matrix(User $owner): array
    {
        return [
            '{backup}' => self::package()->id,
            '{upload}' => (string) self::upload($owner, '1780000000000')['id'],
            '{recovery}' => (string) self::recovery()->id,
            '{index}' => 0,
        ];
    }
}
