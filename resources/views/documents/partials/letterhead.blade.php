@php($c = $s['company'] ?? [])
<table class="letterhead">
<tr>
<td class="logo">
@if (! empty($images['logo']))
<img src="{{ $images['logo'] }}" alt="">
@else
<span class="wordmark">{{ $c['legal_name'] ?? '' }}</span>
@endif
</td>
<td class="identity">
<div class="name">{{ $c['legal_name'] ?? '' }}</div>
@php($place = implode(', ', array_filter([$c['address'] ?? null, $c['city'] ?? null])))
@if ($place !== '')<div>{{ $place }}</div>@endif
@if (! empty($c['letter']))<div>{{ $c['letter'] }}</div>@endif
@php($contact = implode(' · ', array_filter([! empty($c['phone']) ? 'Telp. '.$c['phone'] : null, $c['email'] ?? null])))
@if ($contact !== '')<div>{{ $contact }}</div>@endif
@if (! empty($c['npwp']))<div>NPWP {{ $c['npwp'] }}</div>@endif
</td>
</tr>
</table>
