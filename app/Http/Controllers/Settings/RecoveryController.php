<?php

namespace App\Http\Controllers\Settings;

use App\Backup\Recovery\RecoveryControl;
use App\Backup\Recovery\RecoveryIntake;
use App\Backup\Recovery\RecoveryRunner;
use App\Backup\Uploads;
use App\Http\Controllers\Controller;
use App\Support\Activity;
use App\Support\Copy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * A-BAK-14 Pulihkan dari cadangan and A-BAK-15 Tutup pemulihan. The web container only accepts and queues: the ops container
 * runs the fixed steps of docs/10 §9 under the operations lock. Confirmation is the password (this route's middleware), the
 * typed word PULIHKAN and the button; a rehearsal restores into the isolated copy only and needs no typed word.
 */
class RecoveryController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'upload' => ['required', 'regex:/^\d{1,18}$/'],
            'client_uuid' => ['required', 'uuid'],
            'mode' => ['required', 'in:recovery,rehearsal'],
            'confirmation' => ['nullable', 'string', 'max:40'],
        ]);
        if ($data['mode'] === 'recovery' && ($data['confirmation'] ?? '') !== 'PULIHKAN') {
            throw ValidationException::withMessages(['confirmation' => 'Ketik PULIHKAN untuk melanjutkan.']);
        }
        $upload = Uploads::find($data['upload']);
        abort_if($upload === null || ($upload['user_id'] ?? null) !== $request->user()->id, 404);

        $accepted = RecoveryIntake::accept($upload, $data['mode'], $request->user()->id, $data['client_uuid']);
        if (! $accepted['repeated']) {
            Activity::log('A-BAK-14', null, ['recovery' => [null, $accepted['id']], 'mode' => [null, $data['mode']]], 'accepted');
        }

        return response()->json([
            'recovery' => ['id' => $accepted['id'], 'requestId' => $accepted['request_id'], 'mode' => $data['mode']],
            'message' => $data['mode'] === 'rehearsal' ? 'Latihan pemulihan dimulai.' : 'Pemulihan dimulai. Aplikasi disiagakan sampai selesai.',
        ], $accepted['repeated'] ? 200 : 202);
    }

    public function close(Request $request, string $recovery, RecoveryRunner $runner): JsonResponse
    {
        $control = RecoveryControl::find($recovery);
        abort_if($control === null, 404);
        // Only a finished recovery that waits for the owner can be closed (the contract's disabled reason, as A-BAK-07).
        abort_if(($control->state()['status'] ?? null) !== 'awaiting_close', 409, (string) __('actions.A-BAK-15.disabled_reason'));
        $runner->close($recovery, $request->user()->id);

        return response()->json(['message' => Copy::action('A-BAK-15', 'success')]);
    }
}
