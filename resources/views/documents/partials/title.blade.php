@php($m = $s['meta'] ?? [])
<div class="title">
<div class="doc-title">{{ $m['title'] ?? '' }}</div>
<div class="doc-number">
@if ($draft || empty($m['printed_number']))
Nomor: (diberikan saat difinalkan)
@else
Nomor: {{ $m['printed_number'] }}
@endif
</div>
</div>

@include('documents.partials.profile')
