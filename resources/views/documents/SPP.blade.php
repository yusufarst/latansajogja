@extends('documents.layout')
@section('title', 'Surat Permintaan Pembayaran')
@section('content')
@php($m = $s['meta'] ?? [])
@php($project = $s['project'] ?? [])
@php($p = $s['party'] ?? [])
@php($inv = $s['invoice'] ?? [])
@php($amount = $s['amount'] ?? [])
@php($funding = $s['funding'] ?? [])
@php($addressee = $s['addressee'] ?? null)
@php($o = $s['options'] ?? [])
@include('documents.partials.letterhead')
@include('documents.partials.title')

<table class="meta">
<tr><td>Lampiran</td><td>:</td><td>-</td></tr>
<tr><td>Perihal</td><td>:</td><td><strong>Permintaan Pembayaran</strong></td></tr>
</table>

<div class="recipient">
<div>Kepada Yth.</div>
@if ($addressee)
<div><strong>{{ $addressee['name'] }}</strong></div>
@if (! empty($addressee['position']))<div>{{ $addressee['position'] }}</div>@endif
@if (! empty($addressee['nip']))<div>NIP {{ $addressee['nip'] }}</div>@endif
<div>{{ $p['name'] ?? '' }}@if (! empty($p['unit'])), {{ $p['unit'] }}@endif</div>
@else
<div><strong>Pimpinan {{ $p['name'] ?? '' }}</strong></div>
@if (! empty($p['unit']))<div>{{ $p['unit'] }}</div>@endif
@endif
@if (! empty($p['address']))<div>{{ $p['address'] }}</div>@endif
@if (! empty($p['city']))<div>{{ $p['city'] }}</div>@endif
</div>

@php($orderParts = [])
@if (! empty($project['order']))
@php($order = $project['order'])
@php($orderParts = array_values(array_filter([
    $order['kind'] ?? null,
    empty($order['number']) ? null : 'nomor '.$order['number'],
    empty($order['date_text']) ? null : 'tanggal '.$order['date_text'],
])))
@endif
<p>Dengan hormat, sehubungan dengan pekerjaan {{ $project['title'] ?? '' }}@if ($orderParts !== []) ({{ implode(' ', $orderParts) }})@endif, kami mohon agar pembayaran atas invoice berikut dapat diproses:</p>

<table class="meta">
<tr><td>Invoice</td><td>:</td><td>{{ $inv['number'] ?? '' }}@if (! empty($inv['date_text'])), tanggal {{ $inv['date_text'] }}@endif</td></tr>
<tr><td>Jenis tagihan</td><td>:</td><td>{{ $inv['label'] ?? '' }}</td></tr>
@if (! empty($funding['source']))
<tr><td>Sumber dana</td><td>:</td><td>{{ $funding['source'] }}</td></tr>
@endif
@if (! empty($funding['fiscal_year']))
<tr><td>Tahun anggaran</td><td>:</td><td>{{ $funding['fiscal_year'] }}</td></tr>
@endif
@if (! empty($funding['account_code']))
<tr><td>Kode rekening</td><td>:</td><td>{{ $funding['account_code'] }}</td></tr>
@endif
<tr><td>Jumlah yang diminta</td><td>:</td><td><strong>{{ \App\Domain\Documents\Format::rupiah((int) ($amount['total'] ?? 0)) }}</strong></td></tr>
<tr><td>Terbilang</td><td>:</td><td><i>{{ $amount['terbilang'] ?? '' }}</i></td></tr>
</table>

@include('documents.partials.bank')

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
<p>Demikian permintaan ini kami sampaikan. Atas perhatian dan kerja sama Bapak/Ibu, kami ucapkan terima kasih.</p>

@include('documents.partials.signature')
</div>
@endsection
