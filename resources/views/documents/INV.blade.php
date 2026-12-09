@extends('documents.layout')
@section('title', 'Invoice')
@section('content')
@php($m = $s['meta'] ?? [])
@php($project = $s['project'] ?? [])
@php($inv = $s['invoice'] ?? [])
@php($o = $s['options'] ?? [])
@include('documents.partials.letterhead')
@include('documents.partials.title')

<table class="meta">
<tr><td>Tanggal</td><td>:</td><td>{{ $m['date_text'] ?? '' }}</td></tr>
<tr><td>Tagihan</td><td>:</td><td><strong>{{ $inv['label'] ?? '' }}</strong>@if (! empty($inv['termin_percent'])) ({{ $inv['termin_percent'] }}% dari nilai proyek)@endif</td></tr>
<tr><td>Pekerjaan</td><td>:</td><td>{{ $project['title'] ?? '' }}</td></tr>
@if (! empty($project['order']))
@php($order = $project['order'])
@php($orderParts = array_values(array_filter([
    $order['kind'] ?? null,
    empty($order['number']) ? null : 'nomor '.$order['number'],
    empty($order['date_text']) ? null : 'tanggal '.$order['date_text'],
])))
<tr><td>Pesanan klien</td><td>:</td><td>{{ implode(' ', $orderParts) }}</td></tr>
@endif
@if (! empty($project['siplah']['code']))
<tr><td>Kode pesanan SIPLAH</td><td>:</td><td>{{ $project['siplah']['code'] }}</td></tr>
@endif
@if (! empty($project['siplah']['va']))
<tr><td>Virtual account</td><td>:</td><td>{{ $project['siplah']['va'] }}</td></tr>
@endif
</table>

@include('documents.partials.recipient')

<p>Dengan hormat, bersama ini kami sampaikan tagihan untuk {{ $project['title'] ?? '' }} sebagai berikut:</p>

@include('documents.partials.items')
@include('documents.partials.totals')

@php($termLines = \App\Domain\Documents\Format::lines($o['terms'] ?? null))
@if (count($termLines) > 0)
<div class="terms">
<div class="terms-title">Syarat pembayaran:</div>
@foreach ($termLines as $line)
<p>{{ $line }}</p>
@endforeach
</div>
@endif
@if (! empty($o['due_days']))
<p>Jatuh tempo {{ $o['due_days'] }} hari setelah tagihan diterima.</p>
@endif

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
<p>Demikian tagihan ini kami sampaikan. Atas perhatian dan kerja sama Bapak/Ibu, kami ucapkan terima kasih.</p>

@include('documents.partials.signature')
</div>
@endsection
