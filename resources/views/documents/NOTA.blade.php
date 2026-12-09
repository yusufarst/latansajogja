@extends('documents.layout')
@section('title', 'Nota')
@section('content')
@php($m = $s['meta'] ?? [])
@php($p = $s['party'] ?? [])
@php($inv = $s['invoice'] ?? [])
@php($o = $s['options'] ?? [])
@include('documents.partials.letterhead')
@include('documents.partials.title')

<table class="meta">
<tr><td>Tanggal</td><td>:</td><td>{{ $m['date_text'] ?? '' }}</td></tr>
<tr><td>Kepada</td><td>:</td><td><strong>{{ $p['name'] ?? '' }}</strong>@if (! empty($p['unit'])), {{ $p['unit'] }}@endif</td></tr>
<tr><td>Tagihan</td><td>:</td><td>{{ $inv['label'] ?? '' }}@if (! empty($inv['termin_percent'])) ({{ $inv['termin_percent'] }}%)@endif</td></tr>
</table>

@include('documents.partials.items')
@include('documents.partials.totals')

@include('documents.partials.bank')

@php($noteLines = \App\Domain\Documents\Format::lines($o['notes'] ?? null))
@if (count($noteLines) > 0)
<div class="terms">
@foreach ($noteLines as $line)
<p>{{ $line }}</p>
@endforeach
</div>
@endif

<div class="closing">
@include('documents.partials.signature')
</div>
@endsection
