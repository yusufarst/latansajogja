<?php

namespace App\Http\Controllers\Settings;

use App\Backup\Age;
use App\Backup\Recoveries;
use App\Backup\Recovery\RecoveryIntake;
use App\Backup\Refusal;
use App\Backup\Uploads;
use App\Http\Controllers\Controller;
use App\Support\Copy;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * A-BAK-09 … A-BAK-13: the owner's resumable upload of an external package and its check with the private key (docs/10 §9
 * steps 1–3). Everything is JSON; chunks are raw bodies with their SHA-256 in a header. The key of A-BAK-13 is read from the
 * request body into memory, handed to `age` on standard input and dropped: it is never stored, logged, flashed or returned.
 */
class BackupUploadController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'file_name' => ['required', 'string', 'max:255'],
            'size' => ['required', 'integer', 'min:1', 'max:'.(64 * 1024 ** 3)],
            'client_uuid' => ['required', 'uuid'],
        ]);
        $meta = Uploads::create($request->user()->id, $data['file_name'], (int) $data['size'], $data['client_uuid']);

        return response()->json(['upload' => self::present($meta), 'message' => Copy::action('A-BAK-09', 'success')], 201);
    }

    public function chunk(Request $request, string $upload, int $index): JsonResponse
    {
        $meta = $this->own($request, $upload);
        abort_unless(($meta['status'] ?? '') === 'receiving', 409);
        Uploads::storeChunk($meta, $index, $request->getContent(), strtolower((string) $request->header('X-Chunk-SHA256')));

        return response()->json(['received' => Uploads::received($upload)]);
    }

    public function complete(Request $request, string $upload): JsonResponse
    {
        $meta = $this->own($request, $upload);
        $meta = ($meta['status'] ?? '') === 'receiving' ? Uploads::complete($meta) : $meta;

        return response()->json(['upload' => self::present($meta), 'message' => Copy::action('A-BAK-11', 'success')]);
    }

    public function destroy(Request $request, string $upload): JsonResponse
    {
        $meta = $this->own($request, $upload);
        foreach (Recoveries::open() as $recovery) {
            if (($recovery['upload_id'] ?? null) === $meta['id']) {
                throw new Refusal('RECOVERY_OPEN');
            }
        }
        Uploads::discard($meta['id']);

        return response()->json(['message' => Copy::action('A-BAK-12', 'success')]);
    }

    public function check(Request $request, string $upload): JsonResponse
    {
        $meta = $this->own($request, $upload);
        $identity = Age::extractIdentity((string) $request->input('key', ''));
        if ($identity === null) {
            // Not a private recovery key at all: the same refusal as a key that does not fit the package.
            throw new Refusal('PACKAGE_WRONG_KEY');
        }
        $summary = RecoveryIntake::check($meta, $identity);
        unset($identity);
        $meta = Uploads::find($meta['id']) ?? $meta;

        return response()->json([
            'upload' => self::present($meta),
            'summary' => $summary,
            'message' => Copy::action('A-BAK-13', 'success', ['tanggal' => self::packageDate($summary)]),
        ]);
    }

    /** `DD-MM-YYYY` in WIB, the day the package was made (the contract's {tanggal}). @param  array<string, mixed>  $summary */
    private static function packageDate(array $summary): string
    {
        try {
            return CarbonImmutable::parse((string) ($summary['created_at']['utc'] ?? ''))->setTimezone('Asia/Jakarta')->format('d-m-Y');
        } catch (Throwable) {
            return '';
        }
    }

    /** The upload of the signed-in owner; any other id is 404. @return array<string, mixed> */
    private function own(Request $request, string $upload): array
    {
        $meta = Uploads::find($upload);
        abort_if($meta === null || ($meta['user_id'] ?? null) !== $request->user()->id, 404);

        return $meta;
    }

    /** @return array<string, mixed> */
    public static function present(array $meta): array
    {
        return [
            'id' => (string) $meta['id'],
            'fileName' => $meta['file_name'],
            'size' => (int) $meta['size'],
            'chunkBytes' => (int) $meta['chunk_bytes'],
            'totalChunks' => (int) $meta['total_chunks'],
            'received' => $meta['received'] ?? [],
            'status' => $meta['status'],
            'summary' => $meta['summary'] ?? null,
            'clientUuid' => $meta['client_uuid'],
        ];
    }
}
