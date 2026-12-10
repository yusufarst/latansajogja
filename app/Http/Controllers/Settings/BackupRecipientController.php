<?php

namespace App\Http\Controllers\Settings;

use App\Backup\Age;
use App\Backup\Refusal;
use App\Http\Controllers\Controller;
use App\Models\BackupRecipient;
use App\Support\Activity;
use App\Support\Copy;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A-BAK-01 Buat kunci pemulihan and A-BAK-02 Ganti kunci pemulihan. The browser made the key pair; only the public recipient
 * arrives here. The server stores it with its fingerprint and never sees, stores, logs or flashes a private key.
 */
class BackupRecipientController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $recipient = $this->recipient($request);
        if (BackupRecipient::active() !== null) {
            throw new Refusal('RECIPIENT_EXISTS');
        }
        try {
            $row = BackupRecipient::query()->create(['recipient' => $recipient, 'fingerprint' => BackupRecipient::fingerprintOf($recipient), 'created_by' => $request->user()->id]);
        } catch (UniqueConstraintViolationException) {
            throw new Refusal('RECIPIENT_EXISTS');
        }
        Activity::log('A-BAK-01', $row, ['fingerprint' => [null, $row->fingerprint]]);

        return response()->json(['recipient' => ['fingerprint' => $row->fingerprint, 'createdAt' => $row->created_at->toIso8601String()], 'message' => Copy::action('A-BAK-01', 'success')], 201);
    }

    public function update(Request $request): JsonResponse
    {
        $recipient = $this->recipient($request);
        $row = DB::transaction(function () use ($recipient, $request) {
            $active = BackupRecipient::query()->whereNull('retired_at')->lockForUpdate()->first() ?? throw new Refusal('BACKUP_NO_KEY');
            if ($active->recipient === $recipient) {
                throw new Refusal('RECIPIENT_EXISTS');
            }
            $active->forceFill(['retired_at' => now()])->save();

            return [$active, BackupRecipient::query()->create(['recipient' => $recipient, 'fingerprint' => BackupRecipient::fingerprintOf($recipient), 'created_by' => $request->user()->id])];
        });
        [$old, $new] = $row;
        Activity::log('A-BAK-02', $new, ['fingerprint' => [$old->fingerprint, $new->fingerprint]]);

        return response()->json(['recipient' => ['fingerprint' => $new->fingerprint, 'createdAt' => $new->created_at->toIso8601String()], 'message' => Copy::action('A-BAK-02', 'success')]);
    }

    /** An age X25519 recipient that `age` itself accepts (bech32 checksum included). */
    private function recipient(Request $request): string
    {
        $recipient = trim((string) $request->input('recipient'));
        if (! BackupRecipient::isWellFormed($recipient) || ! Age::recipientWorks($recipient)) {
            throw ValidationException::withMessages(['recipient' => 'Kunci publik tidak valid.']);
        }

        return $recipient;
    }
}
