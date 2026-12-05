@php($p = $s['party'] ?? [])
<div class="recipient">
<div>Kepada Yth.</div>
<div><strong>{{ $p['name'] ?? '' }}</strong></div>
@if (! empty($p['unit']))<div>{{ $p['unit'] }}</div>@endif
@if (! empty($p['pic']['name']))<div>u.p. {{ $p['pic']['name'] }}@if (! empty($p['pic']['position'])), {{ $p['pic']['position'] }}@endif</div>@endif
@if (! empty($p['address']))<div>{{ $p['address'] }}</div>@endif
@if (! empty($p['city']))<div>{{ $p['city'] }}</div>@endif
</div>
