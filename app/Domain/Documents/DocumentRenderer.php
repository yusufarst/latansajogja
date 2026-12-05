<?php

namespace App\Domain\Documents;

interface DocumentRenderer
{
    /**
     * Renders a document snapshot (docs/09 §8) to a PDF.
     *
     * @param  array<string, mixed>  $snapshot  The snapshot; templates read nothing else.
     * @param  bool  $draft  A draft carries the DRAF watermark and no number.
     * @param  array<string, ?string>  $images  Data URIs by key (`logo`; later signature and stamp); templates never read files.
     *
     * @throws RenderFailed
     */
    public function render(array $snapshot, bool $draft, array $images = []): RenderedPdf;
}
