<?php

namespace App\Http\Controllers;

use App\Domain\Imports\ImportFile;
use App\Domain\Imports\ImportKind;
use App\Domain\Imports\ImportRefused;
use App\Models\ImportPreview;
use App\Support\Activity;
use App\Support\Availability;
use App\Support\Copy;
use App\Support\Tx;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S-54 Impor data; A-IMP-02 (the preview) and A-IMP-03 (the apply). The preview is private to the user who uploaded the file:
 * for anybody else its token is a 404. Only the validated rows are kept, for 30 minutes, in `import_previews`.
 */
class ImportController extends Controller
{
    public function index(Request $request): Response
    {
        $token = $request->query('token');
        $expired = false;
        $preview = null;
        if ($token !== null) {
            $record = is_string($token) && Str::isUuid($token)
                ? ImportPreview::query()->whereKey($token)->where('user_id', $request->user()->id)->first()
                : null;
            abort_if($record === null, 404);
            $expired = $record->isExpired();
            $preview = $expired ? null : self::present($record);
        }

        return Inertia::render('imports/index', [
            'kinds' => ImportKind::labels(),
            'preview' => $preview,
            'expired' => $expired,
            'limits' => ['bytes' => ImportFile::MAX_BYTES, 'rows' => ImportFile::MAX_ROWS],
            'availability' => [
                'A-IMP-03' => $preview === null || $preview['applied']
                    ? Availability::hidden()
                    : Availability::for('A-IMP-03', true, $preview['counts']['created'] + $preview['counts']['updated'] > 0),
            ],
        ]);
    }

    public function preview(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(ImportKind::values())],
            'file' => ['required', 'file'],
        ], [
            'kind.required' => __('imports.kind_missing'),
            'kind.in' => __('imports.kind_missing'),
            'file.required' => __('imports.file_missing'),
            // The upload itself failed, nearly always because it is above the size the server accepts.
            'file.file' => __('imports.file_size'),
        ]);
        $kind = ImportKind::from($data['kind']);
        $path = (string) $request->file('file')->getRealPath();

        try {
            $rows = ImportFile::rows($path, $kind, (int) $request->file('file')->getSize());
        } catch (ImportRefused $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }
        $planned = $kind->importer()->plan($rows);

        $counts = array_count_values(array_column($planned, 'status'));
        $created = now();
        $preview = ImportPreview::query()->create([
            'token' => (string) Str::uuid(),
            'user_id' => $request->user()->id,
            'kind' => $kind->value,
            'file_sha256' => (string) hash_file('sha256', $path),
            // The rows the page shows, and the cells of the valid ones: the apply plans them again against the data of that moment.
            'rows' => array_map(fn (array $row) => [
                ...Arr::only($row, ['row', 'status', 'name', 'code', 'reasons']),
                'cells' => $row['status'] === 'error' ? [] : $row['cells'],
            ], $planned),
            'summary' => ['created' => $counts['new'] ?? 0, 'updated' => $counts['updated'] ?? 0, 'errors' => $counts['error'] ?? 0],
            'created_at' => $created,
            'expires_at' => $created->copy()->addMinutes(ImportPreview::MINUTES),
        ]);

        return to_route('imports.index', ['token' => $preview->token]);
    }

    public function apply(Request $request, string $token): RedirectResponse
    {
        // The token is a UUID: anything else names no preview.
        abort_unless(Str::isUuid($token), 404);
        $userId = (int) $request->user()->id;

        try {
            $result = Tx::run(function () use ($token, $userId) {
                // The lock makes the claim: of two applies of one token, the second waits and then replays the first result.
                $preview = ImportPreview::query()->whereKey($token)->where('user_id', $userId)->lockForUpdate()->first();
                abort_if($preview === null, 404);
                if ($preview->isExpired()) {
                    throw ImportRefused::because('expired');
                }
                if ($preview->applied_at !== null) {
                    return $preview->summary['result'];
                }

                $kind = ImportKind::from($preview->kind);
                $importer = $kind->importer();
                $input = [];
                foreach ($preview->rows as $row) {
                    if ($row['status'] !== 'error') {
                        $input[] = ['row' => $row['row'], 'cells' => $row['cells']];
                    }
                }
                // Every row is validated again against the data as it is now, with the records it changes locked.
                $planned = array_values(array_filter($importer->plan($input, lock: true), fn (array $row) => $row['status'] !== 'error'));
                if ($planned === []) {
                    throw ImportRefused::because('nothing_valid');
                }

                $created = 0;
                $updated = 0;
                foreach ($planned as $row) {
                    $importer->write($row, $userId);
                    $row['status'] === 'new' ? $created++ : $updated++;
                }
                $result = ['created' => $created, 'updated' => $updated, 'skipped' => count($preview->rows) - $created - $updated];

                $preview->forceFill(['applied_at' => now(), 'summary' => [...$preview->summary, 'result' => $result]])->save();
                // One summary for the whole import; the records carry no entry of their own.
                Activity::log('A-IMP-03', null, [
                    'kind' => [null, $kind->value], 'created' => [null, $created], 'updated' => [null, $updated], 'skipped' => [null, $result['skipped']],
                ]);

                return $result;
            });
        } catch (ImportRefused $e) {
            throw ValidationException::withMessages(['token' => $e->getMessage()]);
        } catch (QueryException $e) {
            // A code or barcode taken between the check and the write: nothing was saved, the preview can be uploaded again.
            if (Tx::sqlState($e) === '23505') {
                throw ValidationException::withMessages(['token' => __('imports.conflict')]);
            }
            throw $e;
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-IMP-03', 'success', ['a' => $result['created'], 'b' => $result['updated']])]);

        return to_route('imports.index', ['token' => $token]);
    }

    /** @return array<string, mixed> */
    private static function present(ImportPreview $preview): array
    {
        $kind = ImportKind::from($preview->kind);
        $summary = $preview->summary;

        return [
            'token' => $preview->token,
            'kind' => $kind->value,
            'kind_label' => $kind->label(),
            'counts' => Arr::only($summary, ['created', 'updated', 'errors']),
            'rows' => array_map(fn (array $row) => Arr::only($row, ['row', 'status', 'name', 'code', 'reasons']), $preview->rows),
            'expires_at' => $preview->expires_at->toIso8601String(),
            'applied' => $preview->applied_at !== null,
            'result' => $summary['result'] ?? null,
        ];
    }
}
