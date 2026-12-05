<?php

namespace App\Domain\Documents;

use App\Models\Document;

/**
 * BR-46: a final document whose source data changed since finalization shows *Berbeda dengan data proyek* until it is
 * revised or the data is restored. The fresh source hash is built exactly as at finalization (same document date).
 */
final class DriftDetector
{
    public static function drifted(Document $document): bool
    {
        if ($document->status !== 'final' || $document->source_hash === null || ! $document->type()->isBuilt()) {
            return false;
        }

        return $document->type()->builder()->build($document)['source']['hash'] !== $document->source_hash;
    }
}
