<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>@yield('title')</title>
<style>
@font-face { font-family: 'Liberation Sans'; font-weight: normal; font-style: normal; src: url('{{ resource_path('fonts/LiberationSans-Regular.ttf') }}') format('truetype'); }
@font-face { font-family: 'Liberation Sans'; font-weight: bold; font-style: normal; src: url('{{ resource_path('fonts/LiberationSans-Bold.ttf') }}') format('truetype'); }
@font-face { font-family: 'Liberation Sans'; font-weight: normal; font-style: italic; src: url('{{ resource_path('fonts/LiberationSans-Italic.ttf') }}') format('truetype'); }
@font-face { font-family: 'Liberation Sans'; font-weight: bold; font-style: italic; src: url('{{ resource_path('fonts/LiberationSans-BoldItalic.ttf') }}') format('truetype'); }
@font-face { font-family: 'DejaVu Sans'; font-weight: normal; font-style: normal; src: url('{{ resource_path('fonts/DejaVuSans.ttf') }}') format('truetype'); }
@font-face { font-family: 'DejaVu Sans'; font-weight: bold; font-style: normal; src: url('{{ resource_path('fonts/DejaVuSans-Bold.ttf') }}') format('truetype'); }

@page { margin: 18mm 16mm 20mm 16mm; }
body { font-family: 'Liberation Sans', 'DejaVu Sans', sans-serif; font-size: 10pt; line-height: 1.2; color: #111111; margin: 0; }
p { margin: 0 0 2mm 0; }
table { border-collapse: collapse; }

.watermark { position: fixed; top: 95mm; left: 10mm; width: 170mm; text-align: center; font-size: 150pt; font-weight: bold; color: #e4e4e4; transform: rotate(-40deg); transform-origin: center center; z-index: -1; }

.letterhead { width: 100%; margin-bottom: 3mm; border-bottom: 0.6mm solid #111111; }
.letterhead td { vertical-align: top; padding: 0 0 2mm 0; }
.letterhead .logo { width: 50%; }
.letterhead .logo img { max-height: 14mm; }
.letterhead .wordmark { font-size: 14pt; font-weight: bold; }
.letterhead .identity { width: 50%; text-align: right; font-size: 9pt; line-height: 1.3; }
.letterhead .identity .name { font-size: 11pt; font-weight: bold; }

.title { text-align: center; margin: 1mm 0 3mm 0; }
.title .doc-title { font-size: 13pt; font-weight: bold; text-transform: uppercase; text-decoration: underline; }
.title .doc-number { margin-top: 1mm; }

.meta { margin-bottom: 3mm; }
.meta td { vertical-align: top; padding: 0 2mm 0.5mm 0; }

.recipient { margin-bottom: 3mm; }

.items { width: 100%; margin: 2mm 0 3mm 0; }
.items thead { display: table-header-group; }
.items tr { page-break-inside: avoid; }
.items th { border: 0.3mm solid #111111; background-color: #eeeeee; padding: 1mm; font-weight: bold; text-align: center; }
.items td { border: 0.3mm solid #111111; padding: 1mm 1.5mm; vertical-align: top; }
.items .num { text-align: right; white-space: nowrap; }
.items .center { text-align: center; }
.items .spec { font-size: 8.5pt; color: #444444; }

.totals { width: 100%; margin-bottom: 3mm; page-break-inside: avoid; }
.totals td { padding: 0.8mm 1.5mm; }
.totals .label { text-align: right; }
.totals .value { text-align: right; width: 38mm; white-space: nowrap; }
.totals .grand td { font-weight: bold; border-top: 0.3mm solid #111111; }
.terbilang { margin-bottom: 3mm; }

.terms { page-break-inside: avoid; }
.terms-title { font-weight: bold; margin-bottom: 1mm; }
.terms p { margin-bottom: 1mm; }

.closing { page-break-inside: avoid; }
.signature { margin-top: 3mm; width: 70mm; margin-left: 108mm; text-align: center; page-break-inside: avoid; }
.signature .space { height: 14mm; }
.signature .name { font-weight: bold; text-decoration: underline; }
</style>
</head>
<body>
@if ($draft)
<div class="watermark">DRAF</div>
@endif
@yield('content')
</body>
</html>
