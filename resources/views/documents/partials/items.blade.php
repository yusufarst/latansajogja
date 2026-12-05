<table class="items">
<thead>
<tr>
<th style="width: 8mm">No.</th>
<th>Uraian</th>
<th style="width: 16mm">Qty</th>
<th style="width: 16mm">Satuan</th>
<th style="width: 30mm">Harga Satuan</th>
<th style="width: 32mm">Jumlah</th>
</tr>
</thead>
<tbody>
@foreach (($s['lines'] ?? []) as $line)
<tr>
<td class="center">{{ $line['no'] ?? $loop->iteration }}</td>
<td>
<div>{{ $line['name'] ?? '' }}</div>
@if (! empty($line['specification']))<div class="spec">{{ $line['specification'] }}</div>@endif
</td>
<td class="num">{{ \App\Domain\Documents\Format::quantity((string) ($line['quantity'] ?? '0')) }}</td>
<td class="center">{{ $line['unit'] ?? '' }}</td>
<td class="num">{{ \App\Domain\Documents\Format::rupiah((int) ($line['unit_price'] ?? 0)) }}</td>
<td class="num">{{ \App\Domain\Documents\Format::rupiah((int) ($line['amount'] ?? 0)) }}</td>
</tr>
@endforeach
</tbody>
</table>
