<?php

namespace App\Domain\Documents;

use App\Models\Delivery;
use App\Models\Document;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The delivery scope of a BAST or BAPB (E-04, docs/03 §3.6 `document_deliveries`): which received deliveries and
 * service handovers one record covers. A draft's scope is replaced as a whole; a final's is frozen by a trigger, and a
 * revision draft gets its own copy of the rows.
 */
final class DocumentScope
{
    /** The types that carry a delivery scope. */
    public const TYPES = ['BAST', 'BAPB'];

    public static function has(string $type): bool
    {
        return in_array($type, self::TYPES, true);
    }

    /** @return list<int> the delivery ids of the document's scope, ascending */
    public static function ids(Document $document): array
    {
        return DB::table('document_deliveries')->where('document_id', $document->id)->orderBy('delivery_id')
            ->pluck('delivery_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Replaces the scope of a draft (the caller holds the document and project locks).
     *
     * @param  list<int>  $ids
     */
    public static function replace(Document $draft, array $ids): void
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);
        DB::table('document_deliveries')->where('document_id', $draft->id)->whereNotIn('delivery_id', $ids)->delete();
        $present = DB::table('document_deliveries')->where('document_id', $draft->id)->pluck('delivery_id')->map(fn ($id) => (int) $id)->all();
        $rows = array_map(fn (int $id) => ['document_id' => $draft->id, 'delivery_id' => $id], array_values(array_diff($ids, $present)));
        if ($rows !== []) {
            DB::table('document_deliveries')->insert($rows);
        }
    }

    /** A revision draft starts with the scope of the version it revises. */
    public static function copy(Document $from, Document $to): void
    {
        self::replace($to, self::ids($from));
    }

    /**
     * The deliveries a record of the project may cover: goods deliveries and service handovers that are *Diterima*,
     * oldest first.
     *
     * @return Collection<int, Delivery>
     */
    public static function received(int $projectId): Collection
    {
        return Delivery::query()->where('project_id', $projectId)->where('status', 'received')
            ->orderBy('received_date')->orderBy('id')->get();
    }

    /**
     * The scope a new record starts with: every received delivery no final record of the same type covers yet.
     *
     * @return list<int>
     */
    public static function defaultFor(int $projectId, string $type): array
    {
        $covered = DB::table('document_deliveries as dd')->join('documents as d', 'd.id', '=', 'dd.document_id')
            ->where('d.project_id', $projectId)->where('d.type', $type)->where('d.status', 'final')
            ->pluck('dd.delivery_id')->map(fn ($id) => (int) $id)->all();

        return self::received($projectId)->pluck('id')->map(fn ($id) => (int) $id)->reject(fn (int $id) => in_array($id, $covered, true))->values()->all();
    }

    /**
     * The final records of a type whose scope includes a delivery (BAST warning *already covered*, A-DLV-05/06 usage).
     *
     * @return Collection<int, Document>
     */
    public static function finalCovering(int $deliveryId, ?string $type = null, ?int $exceptDocumentId = null): Collection
    {
        $ids = DB::table('document_deliveries as dd')->join('documents as d', 'd.id', '=', 'dd.document_id')
            ->where('dd.delivery_id', $deliveryId)->where('d.status', 'final')
            ->when($type !== null, fn ($q) => $q->where('d.type', $type))
            ->when($exceptDocumentId !== null, fn ($q) => $q->where('d.id', '<>', $exceptDocumentId))
            ->orderBy('d.id')->pluck('d.id');

        return Document::query()->whereIn('id', $ids)->orderBy('id')->get();
    }
}
