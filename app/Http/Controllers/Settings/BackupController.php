<?php

namespace App\Http\Controllers\Settings;

use App\Backup\BackupPage;
use App\Backup\OpsQueue;
use App\Backup\PackageBuilder;
use App\Backup\Refusal;
use App\Http\Controllers\Controller;
use App\Models\BackupRecipient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** S-76 Backup & Pemulihan and A-BAK-03 Cadangkan sekarang. The web container only queues; the ops container builds the package. */
class BackupController extends Controller
{
    public function index(Request $request): Response
    {
        // Closures, so a partial reload (`only`) of the polling page computes just what it asks for.
        $props = BackupPage::props($request);

        return Inertia::render('settings/backups', $props);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['client_uuid' => ['required', 'uuid']]);
        if (BackupRecipient::active() === null) {
            throw new Refusal('BACKUP_NO_KEY');
        }
        PackageBuilder::guardDisk();
        $queued = OpsQueue::enqueue('backup', ['kind' => 'manual'], $request->user()->id, $data['client_uuid']);

        return response()->json(['request' => ['id' => $queued->id, 'status' => $queued->status, 'repeated' => $queued->repeated]], $queued->repeated ? 200 : 202);
    }
}
