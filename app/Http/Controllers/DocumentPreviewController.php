<?php

namespace App\Http\Controllers;

use App\Domain\Documents\DocumentPdf;
use App\Models\Document;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A-DOC-04 *Pratinjau*: a draft renders from current data with the DRAF watermark, from the preview cache when its
 * snapshot is unchanged; a final streams its stored PDF. Never writes business data.
 */
class DocumentPreviewController extends Controller
{
    public function __invoke(Document $document, DocumentPdf $pdf): Response
    {
        if ($document->isDraft()) {
            $bytes = $pdf->draft($document, $document->type()->builder()->build($document));
        } else {
            $bytes = DocumentPdf::stored($document) ?? throw new RuntimeException(__('documents.file_missing'));
        }

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.addcslashes(DocumentPdf::fileName($document), '"\\').'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
