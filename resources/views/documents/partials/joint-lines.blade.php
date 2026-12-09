@php($showValues = (bool) ($s['options']['show_values'] ?? false))
@php($byDelivery = array_column($s['deliveries'] ?? [], null, 'id'))
@php($columns = $showValues ? 6 : 4)
<table class="items">
<thead>
<tr>
<th style="width: 10mm">No.</th>
<th>Nama Barang</th>
<th style="width: 20mm">Qty</th>
<th style="width: 20mm">Satuan</th>
@if ($showValues)
<th style="width: 28mm">Harga Satuan</th>
<th style="width: 30mm">Jumlah</th>
@endif
</tr>
</thead>
<tbody>
@php($last = null)
@foreach (($s['lines'] ?? []) as $line)
@if (($line['delivery_id'] ?? null) !== $last)
@php($last = $line['delivery_id'] ?? null)
@php($group = $byDelivery[$last] ?? [])
<tr>
<td colspan="{{ $columns }}" style="background-color: #f4f4f4; font-weight: bold;">{{ $group['reference'] ?? '' }}@if (! empty($group['send_date_text'])) · dikirim {{ $group['send_date_text'] }}@endif @if (! empty($group['received_date_text'])) · diterima {{ $group['received_date_text'] }}@endif</td>
</tr>
@endif
<tr>
<td class="center">{{ $line['no'] ?? $loop->iteration }}</td>
<td>
<div>{{ $line['name'] ?? '' }}</div>
@if (! empty($line['specification']))<div class="spec">{{ $line['specification'] }}</div>@endif
@if (! empty($line['serial_numbers']))<div class="spec">No. seri: {{ $line['serial_numbers'] }}</div>@endif
</td>
<td class="num">{{ \App\Domain\Documents\Format::quantity((string) ($line['quantity'] ?? '0')) }}</td>
<td class="center">{{ $line['unit'] ?? '' }}</td>
@if ($showValues)
<td class="num">{{ \App\Domain\Documents\Format::rupiah((int) ($line['unit_price'] ?? 0)) }}</td>
<td class="num">{{ \App\Domain\Documents\Format::rupiah((int) ($line['amount'] ?? 0)) }}</td>
@endif
</tr>
@endforeach
</tbody>
</table>
@if ($showValues && ! empty($s['totals']))
<table class="totals">
<tr class="grand">
<td class="label">Jumlah nilai</td>
<td class="value">{{ \App\Domain\Documents\Format::rupiah((int) ($s['totals']['total'] ?? 0)) }}</td>
</tr>
</table>
<div class="terbilang">Terbilang: <i>{{ $s['totals']['terbilang'] ?? '' }}</i></div>
@endif
