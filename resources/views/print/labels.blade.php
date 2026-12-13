{{-- Print view of product labels (S-55 A-LBL-01, S-75 A-DEV-03; BR-107, BR-108, IS-21): A4 sheets of 24 or one label per page on a 58 or 80 mm roll. --}}
{{-- Names and codes are always escaped text; the only markup printed unescaped is the SVG that App\Domain\Stock\Labels\Barcodes builds. --}}
@php($rollWidth = $layout === \App\Domain\Stock\Labels\Layout::Roll58 ? '58mm' : '80mm')
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<title>Label barang</title>
<style>
    @page { size: {{ $layout->pageSize() }}; margin: 0; }
    * { box-sizing: border-box; }
    body { font-family: "Liberation Sans", Arial, sans-serif; color: #000; background: #fff; margin: 0; }
    .actions { padding: 8px 12px; background: #f3f3f3; border-bottom: 1px solid #ccc; }
    .label { position: relative; overflow: hidden; text-align: center; padding: 2mm; }
    .label-name { font-size: 8.5pt; font-weight: bold; line-height: 1.15; max-height: 2.3em; overflow: hidden; overflow-wrap: anywhere; }
    .label-barcode { display: block; margin: 1mm auto 0; shape-rendering: crispEdges; }
    .label-code { font-size: 8pt; line-height: 1.2; overflow-wrap: anywhere; }
    .label-digits { font-size: 8pt; letter-spacing: 0.08em; line-height: 1.2; }
    .label-skip { visibility: hidden; }

    /* A4: 3 columns by 8 rows of 70 x 37 mm, the common sticker sheet; one sheet per page. */
    .sheet { width: 210mm; height: 296mm; display: grid; grid-template-columns: repeat(3, 70mm); grid-template-rows: repeat(8, 37mm); overflow: hidden; break-after: page; }
    .sheet:last-child { break-after: auto; }
    .sheet .label { width: 70mm; height: 37mm; }

    /* Roll: one label per page, as wide as the roll. */
    .roll .label { width: {{ $rollWidth }}; height: 35mm; break-after: page; padding: 1.5mm 0; }
    .roll .label:last-child { break-after: auto; }

    @media screen {
        .sheet, .roll { margin: 12px auto; }
        .label { outline: 1px dashed #bbb; outline-offset: -1px; }
        .sheet { background: #fff; box-shadow: 0 0 0 1px #ddd; }
        .roll { width: {{ $rollWidth }}; box-shadow: 0 0 0 1px #ddd; }
        body { background: #eee; }
    }
    @media print { .actions { display: none; } .label { outline: 0; } }
</style>
</head>
<body data-layout="{{ $layout->value }}">
<div class="actions"><button type="button" onclick="window.print()">Cetak</button></div>
@if ($layout->isSheet())
@foreach ($sheets as $sheet)
<section class="sheet" data-test="label-sheet">
@foreach ($sheet as $label)
@if ($label === null)
<div class="label label-skip" data-test="label-skip" aria-hidden="true"></div>
@else
@include('print.label-cell', ['label' => $label])
@endif
@endforeach
</section>
@endforeach
@else
<section class="roll">
@foreach ($labels as $label)
@include('print.label-cell', ['label' => $label])
@endforeach
</section>
@endif
</body>
</html>
