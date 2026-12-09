<?php

namespace App\Domain\Documents;

use App\Domain\Numbering\NumberingLocked;
use App\Exceptions\Busy;
use App\Exceptions\InsufficientStock;
use App\Exceptions\StaleVersion;
use App\Models\Document;
use App\Models\Project;
use App\Models\User;
use App\Support\Copy;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;
use Throwable;

/**
 * A-DOC-07 *Finalkan terpilih* (docs/05 §5.3): finalizes the selected drafts one by one, each through the same
 * {@see FinalizeDocument} as A-DOC-06 and in its own transaction, so a failure never undoes a document that already
 * has its number. Every id must belong to the project (otherwise 404, decided by the caller before the first
 * document). The result lists each document: finalized, skipped (already final, so a retry is safe) or failed with the
 * reason. The per-document `finalize_uuid` derives from the batch's `client_uuid`, so a repeat of the same request
 * returns the first results and never draws a second number.
 */
final class BulkFinalize
{
    public function __construct(private readonly FinalizeDocument $finalize) {}

    /**
     * @param  list<array{id: int, version: int}>  $items  in the order to finalize
     * @return list<array{id: int, type: string, label: string, status: 'finalized'|'skipped'|'failed', number: string|null, reason: string|null, download_url: string|null}>
     */
    public function run(Project $project, array $items, string $uuid, User $user): array
    {
        $documents = $this->documents($project, $items, $user);
        if ($project->status->value === 'cancelled') {
            throw ValidationException::withMessages(['documents' => __('projects.closed')]);
        }

        $results = [];
        foreach ($items as $item) {
            $document = $documents[$item['id']];
            $own = Uuid::uuid5($uuid, 'finalize:'.$document->id)->toString();
            $base = ['id' => $document->id, 'type' => $document->type, 'label' => $document->type()->title];

            if ($document->status !== 'draft') {
                // Finalized by this very batch earlier (a retry) or by someone else: nothing is drawn again.
                $mine = $document->finalize_uuid === $own;
                $results[] = [...$base, 'status' => $mine ? 'finalized' : 'skipped', 'number' => $document->printedNumber(),
                    'reason' => $mine ? null : __('documents.bulk_already_final'), 'download_url' => $document->status === 'final' ? route('documents.download', $document, false) : null];

                continue;
            }
            try {
                $final = $this->finalize->run($document, $item['version'], $own, $user);
                $results[] = [...$base, 'status' => 'finalized', 'number' => $final->printedNumber(), 'reason' => null,
                    'download_url' => route('documents.download', $final, false)];
            } catch (Throwable $e) {
                $results[] = [...$base, 'status' => 'failed', 'number' => null, 'reason' => self::reason($e), 'download_url' => null];
            }
        }

        return $results;
    }

    /**
     * The documents of the request, all of them inside the project and visible to the user; one outside is a 404 and
     * nothing is finalized.
     *
     * @param  list<array{id: int, version: int}>  $items
     * @return array<int, Document>
     */
    private function documents(Project $project, array $items, User $user): array
    {
        $ids = array_column($items, 'id');
        $found = Document::query()->visibleTo($user)->where('documents.project_id', $project->id)->whereIn('documents.id', $ids)->get()->keyBy('id');
        abort_unless($found->count() === count(array_unique($ids)), 404);

        return $found->all();
    }

    /** The one line a person reads next to a failed document. */
    private static function reason(Throwable $e): string
    {
        if ($e instanceof ValidationException) {
            return (string) collect($e->errors())->flatten()->first();
        }
        if ($e instanceof StaleVersion) {
            return Copy::fill((string) __('actions.errors.STALE_VERSION'), ['nama' => $e->editorName ?? __('errors.someone')]);
        }
        if ($e instanceof InsufficientStock) {
            return $e->messages()[0] ?? (string) __('actions.errors.INSUFFICIENT_STOCK');
        }
        if ($e instanceof NumberingLocked) {
            return (string) __('actions.errors.NUMBERING_LOCKED');
        }
        if ($e instanceof Busy) {
            return (string) __('actions.errors.BUSY');
        }
        report($e);

        return __('documents.bulk_failed');
    }
}
