@extends('documents.layout')
@section('title', 'Berita Acara Serah Terima')
@section('content')
@php($project = $s['project'] ?? [])
@php($order = $project['order'] ?? null)
@php($facts = $project['facts'] ?? [])
@php($party = $s['party'] ?? [])
@php($receiver = $party['receiver'] ?? null)
@php($sig = $s['company']['signatory'] ?? null)
@php($o = $s['options'] ?? [])
@include('documents.partials.letterhead')
@include('documents.partials.title')

<p>Pada hari ini {{ $s['meta']['date_sentence'] ?? '' }}, bertempat di {{ $facts['location'] ?? ($s['company']['city'] ?? '') }}, kami yang bertanda tangan di bawah ini:</p>

<table class="meta" style="width: 100%;">
<tr><td style="width: 7mm;">1.</td><td style="width: 30mm;">Nama</td><td style="width: 3mm;">:</td><td>{{ $sig['name'] ?? '' }}</td></tr>
<tr><td></td><td>Jabatan</td><td>:</td><td>{{ $sig['position'] ?? '' }}</td></tr>
<tr><td></td><td>Bertindak untuk</td><td>:</td><td>{{ $s['company']['legal_name'] ?? '' }}, selanjutnya disebut <strong>PIHAK PERTAMA</strong>.</td></tr>
<tr><td>2.</td><td>Nama</td><td>:</td><td>{{ $receiver['name'] ?? '' }}</td></tr>
@if (! empty($receiver['nip']))<tr><td></td><td>NIP</td><td>:</td><td>{{ $receiver['nip'] }}</td></tr>@endif
@if (! empty($receiver['position']))<tr><td></td><td>Jabatan</td><td>:</td><td>{{ $receiver['position'] }}</td></tr>@endif
<tr><td></td><td>Bertindak untuk</td><td>:</td><td>{{ $party['name'] ?? '' }}@if (! empty($party['unit'])), {{ $party['unit'] }}@endif, selanjutnya disebut <strong>PIHAK KEDUA</strong>.</td></tr>
</table>

<p>PIHAK PERTAMA menyerahkan kepada PIHAK KEDUA, dan PIHAK KEDUA menerima dari PIHAK PERTAMA, hasil pekerjaan sebagai berikut:</p>

<table class="meta">
@if (! empty($project['title']))
<tr><td>Pekerjaan</td><td>:</td><td>{{ $project['title'] }}</td></tr>
@endif
@if ($order)
<tr><td>Pesanan</td><td>:</td><td>{{ $order['kind'] ?? '' }}@if (! empty($order['number'])) No. {{ $order['number'] }}@endif @if (! empty($order['date_text'])) tanggal {{ $order['date_text'] }}@endif</td></tr>
@endif
@if (! empty($facts['funding_source']))
<tr><td>Sumber dana</td><td>:</td><td>{{ $facts['funding_source'] }}@if (! empty($facts['fiscal_year'])), tahun anggaran {{ $facts['fiscal_year'] }}@endif</td></tr>
@elseif (! empty($facts['fiscal_year']))
<tr><td>Tahun anggaran</td><td>:</td><td>{{ $facts['fiscal_year'] }}</td></tr>
@endif
@if (! empty($facts['ppk']['name']))
<tr><td>PPK</td><td>:</td><td>{{ $facts['ppk']['name'] }}@if (! empty($facts['ppk']['nip'])) (NIP {{ $facts['ppk']['nip'] }})@endif</td></tr>
@endif
</table>

@include('documents.partials.joint-lines')

<p>PIHAK KEDUA menyatakan telah menerima barang dan jasa tersebut di atas dari PIHAK PERTAMA dalam keadaan baik dan lengkap. Berita acara ini dibuat dengan sebenarnya untuk dipergunakan sebagaimana mestinya.</p>

@php($noteLines = \App\Domain\Documents\Format::lines($o['notes'] ?? null))
@if (count($noteLines) > 0)
<div class="terms">
<div class="terms-title">Catatan:</div>
@foreach ($noteLines as $line)
<p>{{ $line }}</p>
@endforeach
</div>
@endif

<div class="closing">
<table style="width: 100%; margin-top: 3mm; page-break-inside: avoid;">
<tr>
<td style="width: 50%; text-align: center; vertical-align: top;">
<div>&nbsp;</div>
<div>PIHAK KEDUA</div>
<div>{{ $party['name'] ?? '' }}</div>
<div style="height: 14mm;"></div>
<div style="font-weight: bold; text-decoration: underline;">{{ $receiver['name'] ?? '' }}</div>
@if (! empty($receiver['position']))<div>{{ $receiver['position'] }}</div>@endif
@if (! empty($receiver['nip']))<div>NIP {{ $receiver['nip'] }}</div>@endif
</td>
<td style="width: 50%; text-align: center; vertical-align: top;">
<div>{{ $s['meta']['place_date'] ?? '' }}</div>
<div>PIHAK PERTAMA</div>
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
