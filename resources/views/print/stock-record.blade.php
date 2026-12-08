{{-- Print view of a TB, BK or SO record (BR-101, S-48): an internal record, not a document of the document engine. --}}
@php($q = fn ($v) => $v === null ? '' : \App\Support\Quantity::format((string) $v))
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $summary['type_label'] }} {{ $record->number }}</title>
<style>
    @page { size: A4; margin: 15mm; }
    body { font-family: "Liberation Sans", Arial, sans-serif; font-size: 11pt; color: #111; margin: 0; padding: 16px; }
    h1 { font-size: 15pt; margin: 0 0 2px; }
    .company { font-weight: bold; margin-bottom: 12px; }
    .meta { border-collapse: collapse; margin: 8px 0 16px; }
    .meta td { padding: 2px 12px 2px 0; vertical-align: top; }
    table.lines { width: 100%; border-collapse: collapse; }
    table.lines th, table.lines td { border: 1px solid #999; padding: 4px 6px; text-align: left; vertical-align: top; }
    table.lines th { background: #eee; }
    .num { text-align: right !important; white-space: nowrap; }
    .status { font-weight: bold; }
    .actions { margin-bottom: 12px; }
    @media print { .actions { display: none; } body { padding: 0; } }
</style>
</head>
<body>
<div class="actions"><button type="button" onclick="window.print()">Cetak</button></div>
<div class="company">{{ $record->company->legal_name }}</div>
<h1>{{ $summary['type_label'] }} {{ $record->number }}</h1>
<table class="meta">
<tr><td>Tanggal</td><td>{{ \App\Domain\Money\DateInWords::long($summary['record_date']) }}</td></tr>
<tr><td>Status</td><td class="status">{{ $summary['status_label'] }}</td></tr>
@if ($summary['source_label'])
<tr><td>Sumber</td><td>{{ $summary['source_label'] }}</td></tr>
@endif
@if ($summary['reason_label'])
<tr><td>Alasan</td><td>{{ $summary['reason_label'] }}</td></tr>
@endif
@if ($record->supplier)
<tr><td>Supplier</td><td>{{ $record->supplier->name }}</td></tr>
@endif
@if ($record->supplier_reference)
<tr><td>No. surat jalan supplier</td><td>{{ $record->supplier_reference }}</td></tr>
@endif
@if ($record->project)
<tr><td>Proyek</td><td>{{ $record->project->number }} · {{ $record->project->title }}</td></tr>
@endif
@if ($record->note)
<tr><td>Catatan</td><td>{{ $record->note }}</td></tr>
@endif
@if ($record->cancel_reason)
<tr><td>Alasan batal</td><td>{{ $record->cancel_reason }}</td></tr>
@endif
<tr><td>Dicatat oleh</td><td>{{ $record->poster?->name }}</td></tr>
</table>
<table class="lines">
<thead>
<tr>
<th class="num">No.</th><th>Kode</th><th>Barang</th><th class="num">Jumlah</th><th>Satuan</th>
@if ($costs)<th class="num">Biaya per satuan</th>@endif
</tr>
</thead>
<tbody>
@foreach ($lines as $line)
<tr>
<td class="num">{{ $line['no'] }}</td>
<td>{{ $line['product']['code'] ?? '' }}</td>
<td>{{ $line['name'] }}@if (! $line['into_stock']) (tidak masuk stok)@endif @if ($line['cost_incomplete']) · HPP belum lengkap @endif</td>
<td class="num">{{ $q($line['quantity'] ?? $line['counted_quantity']) }}</td>
<td>{{ $line['unit'] }}</td>
@if ($costs)<td class="num">{{ $line['unit_cost'] === null ? '—' : \App\Domain\Documents\Format::rupiah($line['unit_cost']) }}</td>@endif
</tr>
@endforeach
</tbody>
</table>
</body>
</html>
