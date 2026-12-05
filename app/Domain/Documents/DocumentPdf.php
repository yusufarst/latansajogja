<?php

namespace App\Domain\Documents;

use App\Models\Company;
use App\Models\Document;
use App\Support\CompanyImages;
use Illuminate\Support\Facades\Storage;

/**
 * Where PDFs live on the private volume (docs/02 §6.2, §6.3): final files under
 * `documents/{company}/{issue year}/{sequence}-{document}-{sha256}.pdf`, never re-rendered; draft previews in a cache
 * keyed by the canonical snapshot, the template version and the mode (pruned after 7 days by `app:prune`).
 */
final class DocumentPdf
{
    public const CACHE_DIR = 'preview-cache';

    public function __construct(private readonly DocumentRenderer $renderer) {}

    /** The draft preview: from the cache when the snapshot is unchanged, else rendered and cached. */
    public function draft(Document $document, array $snapshot): string
    {
        $key = hash('sha256', CanonicalJson::encode($snapshot).'|'.$snapshot['meta']['template_version'].'|draft');
        $path = self::CACHE_DIR."/{$key}.pdf";
        $disk = Storage::disk('local');
        if ($disk->exists($path)) {
            return (string) $disk->get($path);
        }
        $pdf = $this->renderer->render($snapshot, true, self::images($document, $snapshot));
        $disk->put($path, $pdf->bytes);

        return $pdf->bytes;
    }

    public function final(Document $document, array $snapshot): RenderedPdf
    {
        return $this->renderer->render($snapshot, false, self::images($document, $snapshot));
    }

    public static function finalPath(Document $document, string $sha256): string
    {
        return sprintf('documents/%d/%d/%d-%d-%s.pdf', $document->company_id, $document->issue_year, $document->sequence, $document->id, $sha256);
    }

    /** The stored bytes of a final document, or null when the file is missing (never re-rendered, A-DOC-08). */
    public static function stored(Document $document): ?string
    {
        $disk = Storage::disk('local');

        return $document->pdf_path !== null && $disk->exists($document->pdf_path) ? (string) $disk->get($document->pdf_path) : null;
    }

    /**
     * The download name `{nomor} - {jenis}.pdf`, `BATAL-` first when voided (BR-41). A number's slashes become
     * hyphens because a file name cannot hold them.
     */
    public static function fileName(Document $document): string
    {
        $number = $document->printedNumber() ?? 'Draf';
        $name = str_replace('/', '-', $number).' - '.$document->type()->label.'.pdf';

        return $document->status === 'void' ? 'BATAL-'.$name : $name;
    }

    /**
     * Images as data URIs from private storage, so the renderer reads no file and no network (docs/02 §6.4). The
     * logo pinned by the snapshot is used; signature and stamp images stay off (BR-38, Q-08 default).
     *
     * @return array{logo: string|null}
     */
    public static function images(Document $document, array $snapshot): array
    {
        $company = Company::query()->find($document->company_id);

        return ['logo' => $company ? CompanyImages::previewDataUri($company, $snapshot['company']['logo_sha256'] ?? null, 600) : null];
    }
}
