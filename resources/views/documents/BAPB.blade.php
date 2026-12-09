@extends('documents.layout')
@section('title', 'Berita Acara Pemeriksaan Barang')
@section('content')
@php($project = $s['project'] ?? [])
@php($order = $project['order'] ?? null)
@php($party = $s['party'] ?? [])
@php($team = $party['inspection_team'] ?? [])
@php($sig = $s['company']['signatory'] ?? null)
@php($o = $s['options'] ?? [])
@include('documents.partials.letterhead')
@include('documents.partials.title')

<p>Pada hari ini {{ $s['meta']['date_sentence'] ?? '' }}, kami yang bertanda tangan di bawah ini, selaku tim pemeriksa barang dari {{ $party['name'] ?? '' }}@if (! empty($party['unit'])), {{ $party['unit'] }}@endif, telah melakukan pemeriksaan terhadap barang yang diserahkan oleh {{ $s['company']['legal_name'] ?? '' }} <span style="white-space: nowrap;">(selanjutnya disebut <strong>Penyedia</strong>):</span></p>

<table class="items" style="margin-bottom: 3mm;">
<thead>
<tr>
<th style="width: 10mm">No.</th>
<th>Nama</th>
<th style="width: 45mm">NIP</th>
<th style="width: 50mm">Jabatan</th>
</tr>
</thead>
<tbody>
@foreach ($team as $member)
<tr>
<td class="center">{{ $loop->iteration }}</td>
<td>{{ $member['name'] ?? '' }}</td>
<td>{{ $member['nip'] ?? '' }}</td>
<td>{{ $member['position'] ?? '' }}</td>
</tr>
@endforeach
</tbody>
</table>

<table class="meta">
@if (! empty($project['title']))
<tr><td>Pekerjaan</td><td>:</td><td>{{ $project['title'] }}</td></tr>
@endif
@if ($order)
<tr><td>Pesanan</td><td>:</td><td>{{ $order['kind'] ?? '' }}@if (! empty($order['number'])) No. {{ $order['number'] }}@endif @if (! empty($order['date_text'])) tanggal {{ $order['date_text'] }}@endif</td></tr>
@endif
</table>

<p>Barang yang diperiksa adalah sebagai berikut:</p>

@include('documents.partials.joint-lines')

<p><strong>Hasil pemeriksaan:</strong> {{ $o['result_text'] ?? '' }}@if (! empty($o['result_note'])). {{ $o['result_note'] }}@endif</p>

@php($noteLines = \App\Domain\Documents\Format::lines($o['notes'] ?? null))
@if (count($noteLines) > 0)
<div class="terms">
<div class="terms-title">Catatan:</div>
@foreach ($noteLines as $line)
<p>{{ $line }}</p>
@endforeach
</div>
@endif

<p>Demikian berita acara ini dibuat dengan sebenarnya untuk dipergunakan sebagaimana mestinya.</p>

<div class="closing">
<table style="width: 100%; margin-top: 3mm; page-break-inside: avoid;">
<tr>
<td style="width: 50%; text-align: center; vertical-align: top;">
<div>&nbsp;</div>
<div>Tim Pemeriksa</div>
@foreach ($team as $member)
<div style="height: 12mm;"></div>
<div style="font-weight: bold; text-decoration: underline;">{{ $member['name'] ?? '' }}</div>
@if (! empty($member['position']))<div>{{ $member['position'] }}</div>@endif
@if (! empty($member['nip']))<div>NIP {{ $member['nip'] }}</div>@endif
@endforeach
</td>
<td style="width: 50%; text-align: center; vertical-align: top;">
<div>{{ $s['meta']['place_date'] ?? '' }}</div>
<div>Penyedia</div>
<div>{{ $s['company']['legal_name'] ?? '' }}</div>
<div style="height: 12mm;"></div>
@if ($sig)
<div style="font-weight: bold; text-decoration: underline;">{{ $sig['name'] ?? '' }}</div>
@if (! empty($sig['position']))<div>{{ $sig['position'] }}</div>@endif
@endif
</td>
</tr>
</table>
</div>
@endsection
