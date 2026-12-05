@php($m = $s['meta'] ?? [])
<div class="title">
<div class="doc-title">{{ $m['title'] ?? '' }}</div>
<div class="doc-number">
@if ($draft || empty($m['printed_number']))
Nomor: (diberikan saat difinalkan)
@else
Nomor: {{ $m['printed_number'] }}@if (($m['revision'] ?? 0) > 0) (Revisi {{ $m['revision'] }})@endif
@endif
</div>
</div>
