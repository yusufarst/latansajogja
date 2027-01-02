<?php

namespace App\Domain\Documents;

use Dompdf\Dompdf;
use Dompdf\Options;
use Throwable;

/** docs/02-ARCHITECTURE.md §6.4: local files only, no remote resources, no PHP, no JavaScript. */
class DompdfRenderer implements DocumentRenderer
{
    public function render(array $snapshot, bool $draft, array $images = []): RenderedPdf
    {
        try {
            $type = (string) ($snapshot['meta']['type'] ?? '');
            if (! preg_match('/^[A-Z]{2,8}$/', $type)) {
                throw new RenderFailed('Unknown document type.');
            }

            $html = view('documents.'.$type, ['s' => $snapshot, 'draft' => $draft, 'images' => $images])->render();

            $dompdf = new Dompdf(self::options());
            $dompdf->setPaper('a4', ($snapshot['profile']['orientation'] ?? '') === 'landscape' ? 'landscape' : 'portrait');
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->render();

            $this->drawPageFurniture($dompdf, $snapshot, $draft);

            $bytes = $dompdf->output();
            if ($bytes === null || $bytes === '') {
                throw new RenderFailed('Empty PDF.');
            }
            $pages = $dompdf->getCanvas()->get_page_count();

            return new RenderedPdf($bytes, $pages, hash('sha256', $bytes));
        } catch (RenderFailed $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new RenderFailed('PDF rendering failed: '.$e->getMessage(), 0, $e);
        }
    }

    /** The renderer's options: local files only, the PDF fonts of `resources/fonts`, installed into `storage/fonts`. */
    public static function options(): Options
    {
        $fontDir = storage_path('fonts');
        if (! is_dir($fontDir)) {
            mkdir($fontDir, 0775, true);
        }

        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setIsHtml5ParserEnabled(true);
        $options->setChroot([resource_path('views/documents'), resource_path('fonts')]);
        $options->setFontDir($fontDir);
        $options->setFontCache($fontDir);
        $options->setDefaultFont('Liberation Sans');
        $options->setDefaultPaperSize('a4');

        return $options;
    }

    /** Footer on every page; running header on pages 2 and later (docs/09 §3). */
    private function drawPageFurniture(Dompdf $dompdf, array $snapshot, bool $draft): void
    {
        $printed = $draft ? 'Draf' : (string) ($snapshot['meta']['printed_number'] ?? '');
        $company = (string) ($snapshot['company']['legal_name'] ?? '');
        $metrics = $dompdf->getFontMetrics();
        $font = $metrics->getFont('Liberation Sans', 'normal') ?: $metrics->getFont('DejaVu Sans', 'normal');
        $size = 8;
        $color = [0.35, 0.35, 0.35];

        $dompdf->getCanvas()->page_script(function (int $pageNumber, int $pageCount, $canvas, $fontMetrics) use ($printed, $company, $font, $size, $color): void {
            $width = $canvas->get_width();
            $height = $canvas->get_height();
            $left = 16 * 72 / 25.4;
            $right = $width - $left;

            $footerLeft = 'Halaman '.$pageNumber.' dari '.$pageCount;
            $footerY = $height - 12 * 72 / 25.4;
            $canvas->text($left, $footerY, $footerLeft, $font, $size, $color);
            if ($printed !== '') {
                $w = $fontMetrics->getTextWidth($printed, $font, $size);
                $canvas->text($right - $w, $footerY, $printed, $font, $size, $color);
            }

            if ($pageNumber >= 2) {
                $headerY = 10 * 72 / 25.4;
                $canvas->text($left, $headerY, $company, $font, $size, $color);
                if ($printed !== '') {
                    $w = $fontMetrics->getTextWidth($printed, $font, $size);
                    $canvas->text($right - $w, $headerY, $printed, $font, $size, $color);
                }
            }
        });
    }
}
