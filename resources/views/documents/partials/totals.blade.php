@php($t = $s['totals'] ?? [])
@php($tax = $s['tax'] ?? [])
<table class="totals">
<tr>
<td class="label">Subtotal</td>
<td class="value">{{ \App\Domain\Documents\Format::rupiah((int) ($t['subtotal'] ?? 0)) }}</td>
</tr>
@if (! empty($t['shows_dpp']) && isset($t['dpp']))
<tr>
<td class="label">DPP nilai lain</td>
<td class="value">{{ \App\Domain\Documents\Format::rupiah((int) $t['dpp']) }}</td>
</tr>
@endif
@if (! empty($tax['is_pkp']) && ($tax['mode'] ?? 'none') !== 'none')
<tr>
<td class="label">PPN {{ \App\Domain\Documents\Format::rate((string) ($tax['ppn_rate'] ?? '0')) }}%</td>
<td class="value">{{ \App\Domain\Documents\Format::rupiah((int) ($t['ppn'] ?? 0)) }}</td>
</tr>
@endif
<tr class="grand">
<td class="label">Total</td>
<td class="value">{{ \App\Domain\Documents\Format::rupiah((int) ($t['total'] ?? 0)) }}</td>
</tr>
</table>
<div class="terbilang">Terbilang: <i>{{ $t['terbilang'] ?? '' }}</i></div>
