@extends('documents.layout')
@section('title', $s['purchase']['title'] ?? 'Purchase Order')
@section('content')
@php($purchase = $s['purchase'] ?? [])
@php($project = $s['project'] ?? null)
@php($o = $s['options'] ?? [])
@include('documents.partials.letterhead')
@include('documents.partials.title')

@include('documents.partials.recipient')

@if ($project || ! empty($purchase['requested_delivery_text']) || ! empty($purchase['delivery_address']))
<table class="meta">
@if ($project)
<tr><td>Untuk proyek</td><td>:</td><td>{{ $project['number'] ?? '' }} · {{ $project['title'] ?? '' }}</td></tr>
@endif
@if (! empty($purchase['requested_delivery_text']))
<tr><td>Tanggal kirim</td><td>:</td><td>{{ $purchase['requested_delivery_text'] }}</td></tr>
@endif
@if (! empty($purchase['delivery_address']))
<tr><td>Alamat kirim</td><td>:</td><td>{{ $purchase['delivery_address'] }}</td></tr>
@endif
</table>
@endif

<p>Dengan hormat, bersama ini kami memesan barang dan/atau jasa berikut:</p>

@include('documents.partials.items')
@include('documents.partials.totals')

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
<p>Mohon barang dikirim sesuai pesanan ini dan nomor pesanan dicantumkan pada surat jalan dan tagihan. Atas kerja sama Bapak/Ibu, kami ucapkan terima kasih.</p>

@include('documents.partials.signature')
</div>
@endsection
