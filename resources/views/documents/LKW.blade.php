@extends('documents.layout')
@section('title', 'Lampiran Kuitansi')
@section('content')
@php($project = $s['project'] ?? [])
@php($inv = $s['invoice'] ?? [])
@include('documents.partials.letterhead')
@include('documents.partials.title')

<table class="meta">
<tr><td>Pekerjaan</td><td>:</td><td>{{ $project['title'] ?? '' }}</td></tr>
@if (! empty($inv['number']))
<tr><td>Invoice</td><td>:</td><td>{{ $inv['number'] }}</td></tr>
@endif
</table>

@include('documents.partials.items')
@include('documents.partials.totals')

<div class="closing">
@include('documents.partials.signature')
</div>
@endsection
