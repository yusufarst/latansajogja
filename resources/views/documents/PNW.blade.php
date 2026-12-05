@extends('documents.layout')
@section('title', 'Penawaran Harga')
@section('content')
@php($m = $s['meta'] ?? [])
@php($project = $s['project'] ?? [])
@php($facts = $project['facts'] ?? [])
@php($o = $s['options'] ?? [])
@include('documents.partials.letterhead')
@include('documents.partials.title')

<table class="meta">
<tr><td>Lampiran</td><td>:</td><td>-</td></tr>
<tr><td>Perihal</td><td>:</td><td><strong>Penawaran Harga {{ $project['title'] ?? '' }}</strong></td></tr>
</table>

@include('documents.partials.recipient')

@if (! empty($facts['request_ref']))
@php($ref = $facts['request_ref'])
@php($refParts = array_values(array_filter([
    empty($ref['number']) ? null : 'nomor '.$ref['number'],
    empty($ref['date_text']) ? null : 'tanggal '.$ref['date_text'],
])))
<p>Menindaklanjuti permintaan Bapak/Ibu {{ implode(' ', $refParts) }}.</p>
@endif

<p>Dengan hormat, bersama ini kami mengajukan penawaran harga untuk {{ $project['title'] ?? '' }} sebagai berikut:</p>

@include('documents.partials.items')
@include('documents.partials.totals')

@if (! empty($o['validity_text']))
<p>Penawaran ini berlaku sampai {{ $o['validity_text'] }}.</p>
@endif
@if (! empty($facts['delivery_period']))
<p>Jangka waktu pengiriman: {{ $facts['delivery_period'] }}.</p>
@endif

@php($termLines = \App\Domain\Documents\Format::lines($o['terms'] ?? null))
@if (count($termLines) > 0)
<div class="terms">
<div class="terms-title">Syarat dan ketentuan:</div>
@foreach ($termLines as $line)
<p>{{ $line }}</p>
@endforeach
</div>
@endif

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
<p>Demikian penawaran ini kami sampaikan. Atas perhatian dan kerja sama Bapak/Ibu, kami ucapkan terima kasih.</p>

@include('documents.partials.signature')
</div>
@endsection
