@extends('documents.layout')
@section('title', 'Surat Jalan')
@section('content')
@php($project = $s['project'] ?? [])
@php($order = $project['order'] ?? null)
@php($delivery = $s['delivery'] ?? [])
@php($o = $s['options'] ?? [])
@include('documents.partials.letterhead')
@include('documents.partials.title')

@include('documents.partials.recipient')

<table class="meta">
@if (! empty($project['title']))
<tr><td>Pekerjaan</td><td>:</td><td>{{ $project['title'] }}</td></tr>
@endif
@if ($order)
<tr><td>Pesanan</td><td>:</td><td>{{ $order['kind'] ?? '' }}@if (! empty($order['number'])) No. {{ $order['number'] }}@endif @if (! empty($order['date_text'])) tanggal {{ $order['date_text'] }}@endif</td></tr>
@endif
@if (! empty($delivery['send_date_text']))
<tr><td>Tanggal kirim</td><td>:</td><td>{{ $delivery['send_date_text'] }}</td></tr>
@endif
</table>

<p>Bersama ini kami kirimkan barang-barang berikut:</p>

<table class="items">
<thead>
<tr>
<th style="width: 10mm">No.</th>
<th>Nama Barang</th>
<th style="width: 22mm">Qty</th>
<th style="width: 22mm">Satuan</th>
</tr>
</thead>
<tbody>
@foreach (($s['lines'] ?? []) as $line)
<tr>
<td class="center">{{ $line['no'] ?? $loop->iteration }}</td>
<td>
<div>{{ $line['name'] ?? '' }}</div>
@if (! empty($line['specification']))<div class="spec">{{ $line['specification'] }}</div>@endif
@if (! empty($line['serial_numbers']))<div class="spec">No. seri: {{ $line['serial_numbers'] }}</div>@endif
</td>
<td class="num">{{ \App\Domain\Documents\Format::quantity((string) ($line['quantity'] ?? '0')) }}</td>
<td class="center">{{ $line['unit'] ?? '' }}</td>
</tr>
@endforeach
</tbody>
</table>

@php($noteLines = \App\Domain\Documents\Format::lines($o['notes'] ?? null))
@if (count($noteLines) > 0)
<div class="terms">
<div class="terms-title">Catatan:</div>
@foreach ($noteLines as $line)
<p>{{ $line }}</p>
@endforeach
</div>
@endif

@php($sig = $s['company']['signatory'] ?? null)
<div class="closing">
<table style="width: 100%; margin-top: 3mm; page-break-inside: avoid;">
<tr>
<td style="width: 50%; text-align: center; vertical-align: top;">
<div>Barang telah diterima dalam keadaan baik dan lengkap</div>
<div>Penerima,</div>
<div style="height: 14mm;"></div>
<div style="font-weight: bold; text-decoration: underline;">{{ $delivery['recipient_name'] ?? '' }}</div>
</td>
<td style="width: 50%; text-align: center; vertical-align: top;">
<div>{{ $s['meta']['place_date'] ?? '' }}</div>
<div>Pengirim,</div>
<div>{{ $s['company']['legal_name'] ?? '' }}</div>
<div style="height: 14mm;"></div>
@if ($sig)
<div style="font-weight: bold; text-decoration: underline;">{{ $sig['name'] ?? '' }}</div>
@if (! empty($sig['position']))<div>{{ $sig['position'] }}</div>@endif
@endif
</td>
</tr>
</table>
</div>
@endsection
