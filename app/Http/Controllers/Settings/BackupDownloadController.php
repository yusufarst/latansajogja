<?php

namespace App\Http\Controllers\Settings;

use App\Backup\BackupCatalog;
use App\Backup\Refusal;
use App\Backup\Volume;
use App\Http\Controllers\Controller;
use App\Models\BackupDownload;
use App\Models\BackupPackage;
use App\Support\Activity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A-BAK-04 Simpan ke penyimpanan eksternal and A-BAK-05 Unduh file cadangan (docs/10 §7). A link works once, for 10 minutes,
 * in the session that made it; only the hash of its token is stored. The link is spent before the first byte, so a download
 * that stops half way needs a new link, and every download is logged.
 */
class BackupDownloadController extends Controller
{
    public function store(Request $request, int $backup): JsonResponse
    {
        $package = $this->verified($backup);
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $minutes = (int) config('ops.backups.download_minutes');
        BackupDownload::query()->create([
            'backup_package_id' => $package->id,
            'user_id' => $request->user()->id,
            'token_hash' => hash('sha256', $token),
            'session_hash' => hash('sha256', $request->session()->getId()),
            'expires_at' => now()->addMinutes($minutes),
        ]);
        Activity::log('A-BAK-04', $package, ['link' => [null, 'created']], $package->file_name, ipAddress: $request->ip());

        return response()->json([
            'url' => route('backups.download', ['backup' => $package->id], false).'?token='.$token,
            'fileName' => $package->file_name,
            'sizeBytes' => (int) $package->size_bytes,
            'sha256' => $package->sha256,
            'expiresInSeconds' => $minutes * 60,
        ], 201);
    }

    public function show(Request $request, int $backup): StreamedResponse
    {
        $token = (string) $request->query('token');
        $package = BackupPackage::query()->whereNull('removed_at')->where('state', 'verified')->find($backup);
        // One atomic claim: unused, unexpired, this package, this user, this session. Every other case is the same answer.
        $claimed = $package === null || $token === '' ? 0 : DB::table('backup_downloads')
            ->where('backup_package_id', $package->id)
            ->where('token_hash', hash('sha256', $token))
            ->where('session_hash', hash('sha256', $request->session()->getId()))
            ->where('user_id', $request->user()->id)
            ->whereNull('used_at')->where('expires_at', '>', now())
            ->update(['used_at' => now()]);
        if ($claimed !== 1 || ! BackupCatalog::fileMatches($package)) {
            throw new Refusal('DOWNLOAD_EXPIRED');
        }
        Activity::log('A-BAK-05', $package, ['download' => [null, (int) $package->size_bytes]], $package->file_name, ipAddress: $request->ip());

        $path = Volume::packagePath($package->file_name);

        return response()->stream(function () use ($path): void {
            $handle = fopen($path, 'rb');
            while ($handle !== false && ! feof($handle)) {
                echo fread($handle, 1_048_576);
                flush();
            }
            if ($handle !== false) {
                fclose($handle);
            }
        }, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Length' => (string) $package->size_bytes,
            // The file name is made by the server from the package's own time and kind, never from a request.
            'Content-Disposition' => 'attachment; filename="'.$package->file_name.'"',
            'Cache-Control' => 'no-store',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Encoding' => 'identity',
        ]);
    }

    private function verified(int $id): BackupPackage
    {
        $package = BackupPackage::query()->whereNull('removed_at')->where('state', 'verified')->find($id);
        abort_if($package === null || ! BackupCatalog::fileMatches($package), 404);

        return $package;
    }
}
