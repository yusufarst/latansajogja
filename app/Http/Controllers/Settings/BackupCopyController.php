<?php

namespace App\Http\Controllers\Settings;

use App\Backup\BackupCatalog;
use App\Backup\Refusal;
use App\Http\Controllers\Controller;
use App\Models\BackupPackage;
use App\Support\Activity;
use App\Support\Copy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * A-BAK-06 Catat salinan eksternal and A-BAK-07 the owner's confirmation (docs/10 §6, §7). The states walk none → tersalin
 * → salinan cocok → dikonfirmasi pemilik, each recorded only after the browser proved it: `matched` needs the SHA-256 and the
 * size of the package, so a copy that does not match is never recorded, and a state never goes back.
 */
class BackupCopyController extends Controller
{
    public function store(Request $request, int $backup): JsonResponse
    {
        $data = $request->validate([
            'state' => ['required', 'in:written,matched'],
            'method' => ['required', 'in:stream,file'],
            'sha256' => ['nullable', 'regex:/^[0-9a-f]{64}$/'],
            'size' => ['nullable', 'integer', 'min:0'],
        ]);
        $result = DB::transaction(function () use ($backup, $data) {
            $package = BackupPackage::query()->whereNull('removed_at')->where('state', 'verified')->lockForUpdate()->find($backup) ?? abort(404);
            $before = $package->copy_state;
            $rank = ['none' => 0, 'written' => 1, 'matched' => 2, 'confirmed' => 3];

            if ($data['state'] === 'written') {
                // A stream that was written completely; a picked file proves a match, never a write.
                abort_if($data['method'] !== 'stream', 422);
                if ($rank[$before] < 1) {
                    $package->forceFill(['copy_state' => 'written', 'copy_method' => 'stream', 'copy_written_at' => now()])->save();
                }
            } else {
                if (($data['sha256'] ?? null) === null || ! hash_equals((string) $package->sha256, (string) $data['sha256']) || (int) ($data['size'] ?? -1) !== (int) $package->size_bytes) {
                    throw new Refusal('COPY_MISMATCH');
                }
                // From a stream the write came first; a picked file is checked after the owner saved it by any means.
                abort_if($data['method'] === 'stream' && $rank[$before] < 1, 409);
                if ($rank[$before] < 2) {
                    $package->forceFill([
                        'copy_state' => 'matched',
                        'copy_method' => $package->copy_method ?? $data['method'],
                        'copy_written_at' => $package->copy_written_at ?? now(),
                        'copy_matched_at' => now(),
                    ])->save();
                }
            }

            return [$package, $before];
        });
        [$package, $before] = $result;
        if ($before !== $package->copy_state) {
            BackupCatalog::writeSidecar($package);
            Activity::log('A-BAK-06', $package, ['copy_state' => [$before, $package->copy_state]], $data['method']);
        }

        return response()->json(['copyState' => $package->copy_state, 'message' => $data['state'] === 'matched' ? Copy::action('A-BAK-06', 'success') : null]);
    }

    public function confirm(Request $request, int $backup): JsonResponse
    {
        [$package, $changed] = DB::transaction(function () use ($backup, $request) {
            $package = BackupPackage::query()->whereNull('removed_at')->where('state', 'verified')->lockForUpdate()->find($backup) ?? abort(404);
            if ($package->copy_state === 'confirmed') {
                return [$package, false];
            }
            abort_if($package->copy_state !== 'matched', 409, (string) __('actions.A-BAK-07.disabled_reason'));
            $package->forceFill(['copy_state' => 'confirmed', 'copy_confirmed_at' => now(), 'copy_confirmed_by' => $request->user()->id])->save();
            Activity::log('A-BAK-07', $package, ['copy_state' => ['matched', 'confirmed']], $package->file_name);

            return [$package, true];
        });
        if ($changed) {
            BackupCatalog::writeSidecar($package);
        }

        return response()->json(['copyState' => $package->copy_state, 'message' => Copy::action('A-BAK-07', 'success')]);
    }
}
