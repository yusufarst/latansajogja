<?php

namespace App\Http\Controllers;

use App\Domain\Documents\DocumentPdf;
use App\Domain\Documents\SignedFiles;
use App\Models\Document;
use App\Support\Activity;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A-DOC-08 *Unduh PDF*: a final returns its stored bytes named `{nomor} - {jenis}.pdf` (`BATAL-` first when voided,
 * BR-41) and is logged; a draft downloads with the DRAF watermark. A missing or altered stored file is an error with a
 * reference code, never a silent re-render.
 */
class DocumentDownloadController extends Controller
{
    public function __invoke(Document $document, DocumentPdf $pdf): Response
    {
        if (request()->has('signed')) {
            return SignedFiles::download($document, request()->integer('signed'), request()->boolean('inline'));
        }
        if ($document->isDraft()) {
            $bytes = $pdf->draft($document, $document->type()->builder()->build($document));
        } else {
            $bytes = DocumentPdf::stored($document);
            if ($bytes === null || hash('sha256', $bytes) !== $document->pdf_sha256) {
                Log::critical('Stored document PDF missing or altered', ['document' => $document->id]);

                throw new RuntimeException(__('documents.file_missing'));
            }
            Activity::log('A-DOC-08', $document, null, companyId: $document->company_id, projectId: $document->project_id);
        }

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.addcslashes(DocumentPdf::fileName($document), '"\\').'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
