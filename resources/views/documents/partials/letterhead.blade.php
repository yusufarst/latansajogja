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
<div class="name">{{ trim(($c['legal_form'] ?? '').' '.($c['legal_name'] ?? '')) }}</div>
@if (! empty($c['address']))<div>{{ $c['address'] }}</div>@endif
@if (! empty($c['city']))<div>{{ $c['city'] }}</div>@endif
@if (! empty($c['phone']))<div>Telp. {{ $c['phone'] }}</div>@endif
@if (! empty($c['email']))<div>{{ $c['email'] }}</div>@endif
@if (! empty($c['npwp']))<div>NPWP {{ $c['npwp'] }}</div>@endif
</td>
</tr>
</table>
