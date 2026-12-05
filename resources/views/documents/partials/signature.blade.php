@php($sig = $s['company']['signatory'] ?? null)
<div class="signature">
<div>{{ $s['meta']['place_date'] ?? '' }}</div>
<div>{{ $role ?? ($s['company']['legal_name'] ?? '') }}</div>
<div class="space"></div>
@if ($sig)
<div class="name">{{ $sig['name'] ?? '' }}</div>
@if (! empty($sig['position']))<div>{{ $sig['position'] }}</div>@endif
@endif
</div>
