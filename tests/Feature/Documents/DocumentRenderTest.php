<?php

use App\Domain\Documents\DocumentRenderer;
use App\Domain\Documents\DompdfRenderer;
use App\Domain\Documents\Format;
use App\Domain\Documents\RenderFailed;
use Smalot\PdfParser\Parser;
use Tests\Support\DocumentFixtures;

function pnwSnapshot(array $overrides = [], int $lines = 3): array
{
    return DocumentFixtures::pnw($overrides, $lines);
}

/** Extracted PDF text with non-breaking spaces turned into plain ones. */
function pdfText(string $bytes): string
{
    $text = (new Parser)->parseContent($bytes)->getText();

    return preg_replace('/[\x{00A0}\s]+/u', ' ', $text);
}

/** @return list<string> text of each page */
function pdfPages(string $bytes): array
{
    return array_map(
        fn ($page) => preg_replace('/[\x{00A0}\s]+/u', ' ', $page->getText()),
        (new Parser)->parseContent($bytes)->getPages(),
    );
}

function renderPnw(array $snapshot, bool $draft = false, array $images = [])
{
    return app(DocumentRenderer::class)->render($snapshot, $draft, $images);
}

it('binds the renderer interface to dompdf', function () {
    expect(app(DocumentRenderer::class))->toBeInstanceOf(DompdfRenderer::class);
})->group('T-DOC-06');

it('renders a final PNW with number, parties, total, terbilang and page numbers', function () {
    $pdf = renderPnw(pnwSnapshot(['totals' => ['terbilang' => 'Seratus tiga belas ribu seratus dua puluh rupiah']], 1));
    $text = pdfText($pdf->bytes);

    expect($pdf->bytes)->toStartWith('%PDF')
        ->and($pdf->pages)->toBe(1)
        ->and($pdf->sha256)->toBe(hash('sha256', $pdf->bytes))
        ->and($text)->toContain('001/CS/PNW/XII/2026')
        ->and($text)->toContain('Contoh Sentosa')
        ->and($text)->toContain('Dinas Contoh Kota')
        ->and($text)->toContain('Rp 113.120')
        ->and($text)->toContain('Rp 12.120')
        ->and($text)->toContain('PPN 12%')
        ->and($text)->toContain('Seratus tiga belas ribu seratus dua puluh rupiah')
        ->and($text)->toContain('Halaman 1 dari 1')
        ->and($text)->toContain('Penawaran ini berlaku sampai 31 Desember 2026')
        ->and($text)->toContain('Pembayaran 30 hari setelah barang diterima.')
        ->and($text)->toContain('Yogyakarta, 05 Desember 2026')
        ->and($text)->toContain('Penanda Tangan Contoh')
        ->and($text)->not->toContain('DRAF')
        ->and($text)->not->toContain('diberikan saat difinalkan');
})->group('T-DOC-06');

it('renders a draft PNW with the watermark and without a number', function () {
    $pdf = renderPnw(pnwSnapshot(), true);
    $text = pdfText($pdf->bytes);

    expect($text)->toContain('DRAF')
        ->and($text)->toContain('diberikan saat difinalkan')
        ->and($text)->not->toContain('001/CS/PNW/XII/2026');
})->group('T-DOC-06');

it('omits PPN for a non-PKP company and shows DPP only when asked', function () {
    $plain = pdfText(renderPnw(pnwSnapshot(['tax' => ['is_pkp' => false, 'mode' => 'none']]))->bytes);
    $dpp = pdfText(renderPnw(pnwSnapshot(['totals' => ['shows_dpp' => true, 'dpp' => 563000]]))->bytes);

    expect($plain)->not->toContain('PPN')
        ->and($plain)->not->toContain('DPP nilai lain')
        ->and($dpp)->toContain('DPP nilai lain')
        ->and($dpp)->toContain('Rp 563.000');
})->group('T-DOC-06');

it('survives null optional values', function () {
    $snapshot = pnwSnapshot([
        'company' => ['legal_form' => null, 'address' => null, 'city' => null, 'phone' => null, 'email' => null, 'npwp' => null, 'signatory' => null],
        'party' => ['unit' => null, 'address' => null, 'city' => null, 'pic' => null],
        'project' => ['facts' => ['request_ref' => null, 'delivery_period' => null]],
        'options' => ['validity_text' => null, 'notes' => null, 'terms' => null],
    ]);
    $snapshot['company']['signatory'] = null;

    $pdf = renderPnw($snapshot);

    expect(pdfText($pdf->bytes))->toContain('Dinas Contoh Kota');
})->group('T-DOC-06');

it('repeats the table header and the running header on later pages', function () {
    $pdf = renderPnw(pnwSnapshot([], 40));
    $pages = pdfPages($pdf->bytes);

    expect($pdf->pages)->toBeGreaterThanOrEqual(2)
        ->and($pages)->toHaveCount($pdf->pages)
        ->and($pages[1])->toContain('Uraian')
        ->and($pages[1])->toContain('Contoh Sentosa')
        ->and($pages[1])->toContain('001/CS/PNW/XII/2026')
        ->and($pages[0])->toContain('Halaman 1 dari '.$pdf->pages)
        ->and($pages[1])->toContain('Halaman 2 dari '.$pdf->pages);
})->group('T-DOC-06');

it('wraps a very long item name', function () {
    $name = trim(str_repeat('Penyedia peralatan contoh berukuran besar ', 8));
    $snapshot = pnwSnapshot();
    $snapshot['lines'][0]['name'] = $name;

    $pdf = renderPnw($snapshot);

    expect(strlen($name))->toBeGreaterThan(300)
        ->and($pdf->pages)->toBeLessThanOrEqual(2)
        ->and(pdfText($pdf->bytes))->toContain('Penyedia peralatan contoh berukuran besar');
})->group('T-DOC-06');

it('prints markup in fields as text and never fetches or reads anything', function () {
    $snapshot = pnwSnapshot([
        'party' => ['unit' => '<img src="http://example.test/x.png"> <script>alert(1)</script>'],
        'options' => ['notes' => 'file:///etc/passwd'],
    ]);
    $snapshot['lines'][0]['specification'] = '<img src="file:///etc/passwd">';

    $pdf = renderPnw($snapshot);
    $text = pdfText($pdf->bytes);

    expect($text)->toContain('<img src="http://example.test/x.png">')
        ->and($text)->toContain('<script>alert(1)</script>')
        ->and($text)->toContain('file:///etc/passwd')
        ->and($text)->not->toContain('root:');
})->group('T-DOC-06');

it('embeds a data-URI logo without file access', function () {
    $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    $pdf = renderPnw(pnwSnapshot([], 1), false, ['logo' => $png]);

    expect($pdf->bytes)->toStartWith('%PDF')->and($pdf->pages)->toBe(1);
})->group('T-DOC-06');

it('fails with RenderFailed for an unknown document type', function () {
    renderPnw(pnwSnapshot(['meta' => ['type' => 'ZZZ']]));
})->throws(RenderFailed::class)->group('T-DOC-06');

it('formats rupiah, quantities and rates the Indonesian way', function () {
    expect(Format::rupiah(31302000))->toBe("Rp\u{00A0}31.302.000")
        ->and(Format::rupiah(0))->toBe("Rp\u{00A0}0")
        ->and(Format::quantity('2.000'))->toBe('2')
        ->and(Format::quantity('1.500'))->toBe('1,5')
        ->and(Format::quantity('0.125'))->toBe('0,125')
        ->and(Format::quantity('1250.000'))->toBe('1.250')
        ->and(Format::rate('12.00'))->toBe('12')
        ->and(Format::rate('11.50'))->toBe('11,5');
})->group('T-DOC-06');
