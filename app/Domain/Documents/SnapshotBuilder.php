<?php

namespace App\Domain\Documents;

use App\Models\Document;

/**
 * Builds the snapshot of one document type (docs/09-DOCUMENTS.md §8) from its source and the document's own fields.
 * A pure read: it never writes. Drafts render from the same shape, built from live data.
 */
interface SnapshotBuilder
{
    /** The snapshot without `render`; `meta` carries the document's number fields as they stand. */
    public function build(Document $document): array;

    /** Missing required data and warnings for the *Kelengkapan* checklist (BR-36). */
    public function readiness(Document $document, array $snapshot): Readiness;

    /** Whether the source exists so a draft may be created (docs/09 §6.1); null when it may, else the reason. */
    public function sourceMissing(Document $document): ?string;
}
