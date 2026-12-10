<?php

namespace App\Console\Commands;

use App\Domain\Documents\DompdfRenderer;
use Dompdf\Dompdf;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Installs the PDF fonts into `storage/fonts` by rendering one page that uses every face (docs/02 §6.4). The image runs it
 * at build time, so the first document of a container does not pay for it; it never touches the database.
 */
#[Signature('app:warm-fonts')]
#[Description('Install the PDF fonts into the font cache by rendering one page (no database needed)')]
class WarmFonts extends Command
{
    public function handle(): int
    {
        $dompdf = new Dompdf(DompdfRenderer::options());
        $dompdf->setPaper('a4', 'portrait');
        $dompdf->loadHtml(view('ops.font-warmup', ['draft' => false])->render(), 'UTF-8');
        $dompdf->render();
        if (strlen((string) $dompdf->output()) < 500) {
            $this->error('The warm-up page did not render.');

            return self::FAILURE;
        }
        $installed = glob(storage_path('fonts').'/*.ufm') ?: [];
        $this->info('Fonts installed: '.count($installed).' metric file(s) in storage/fonts.');

        return count($installed) >= 6 ? self::SUCCESS : self::FAILURE;
    }
}
