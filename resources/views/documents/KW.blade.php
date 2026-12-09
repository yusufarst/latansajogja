@extends('documents.layout')
@section('title', 'Kuitansi')
@section('content')
@php($m = $s['meta'] ?? [])
@php($project = $s['project'] ?? [])
@php($inv = $s['invoice'] ?? [])
@php($payer = $s['payer'] ?? [])
@php($amount = $s['amount'] ?? [])
@php($o = $s['options'] ?? [])
@include('documents.partials.letterhead')
@include('documents.partials.title')
@if (! empty($o['pre_payment']))
<p style="text-align: center; font-style: italic; margin-bottom: 3mm;">{{ $o['pre_payment_text'] ?? '' }}</p>
@endif

<table class="meta" style="width: 100%">
<tr><td style="width: 38mm">Sudah terima dari</td><td style="width: 3mm">:</td><td><strong>{{ $payer['name'] ?? '' }}</strong>@if (! empty($payer['position'])), {{ $payer['position'] }}@endif</td></tr>
<tr><td>Uang sejumlah</td><td>:</td><td><i>{{ $amount['terbilang'] ?? '' }}</i></td></tr>
@php($purpose = 'Pembayaran '.($project['title'] ?? ''))
<tr><td>Untuk pembayaran</td><td>:</td><td>{{ $purpose }}@if (! empty($inv['number'])), sesuai invoice nomor {{ $inv['number'] }}@if (! empty($inv['date_text'])) tanggal {{ $inv['date_text'] }}@endif @endif</td></tr>
@if (! empty($project['order']))
@php($order = $project['order'])
@php($orderParts = array_values(array_filter([
    $order['kind'] ?? null,
    empty($order['number']) ? null : 'nomor '.$order['number'],
    empty($order['date_text']) ? null : 'tanggal '.$order['date_text'],
])))
<tr><td>Dasar pesanan</td><td>:</td><td>{{ implode(' ', $orderParts) }}</td></tr>
@endif
@if (! empty($project['account_code']))
<tr><td>Kode rekening</td><td>:</td><td>{{ $project['account_code'] }}</td></tr>
@endif
@if (! empty($project['siplah']['code']))
<tr><td>Kode pesanan SIPLAH</td><td>:</td><td>{{ $project['siplah']['code'] }}</td></tr>
@endif
@if (! empty($project['siplah']['va']))
<tr><td>Virtual account</td><td>:</td><td>{{ $project['siplah']['va'] }}</td></tr>
@endif
</table>

<table style="width: 100%; margin: 3mm 0;">
<tr>
<td style="border: 0.5mm solid #111111; padding: 2mm 4mm; font-size: 14pt; font-weight: bold; width: 80mm;">{{ \App\Domain\Documents\Format::rupiah((int) ($amount['total'] ?? 0)) }}</td>
<td></td>
</tr>
</table>

@php($approver = $s['approver'] ?? null)
@php($treasurer = $s['treasurer'] ?? null)
@if ($approver || $treasurer)
<table style="width: 100%; margin: 2mm 0 4mm 0;">
<tr>
@if ($approver)
<td style="width: 50%; vertical-align: top;">
<div>Setuju dibayar</div>
@if (! empty($approver['position']))<div>{{ $approver['position'] }}</div>@endif
<div style="height: 14mm"></div>
<div style="font-weight: bold; text-decoration: underline;">{{ $approver['name'] }}</div>
@if (! empty($approver['nip']))<div>NIP {{ $approver['nip'] }}</div>@endif
</td>
@endif
@if ($treasurer)
<td style="width: 50%; vertical-align: top;">
<div>Lunas dibayar</div>
<div>Bendahara</div>
<div style="height: 14mm"></div>
<div style="font-weight: bold; text-decoration: underline;">{{ $treasurer['name'] }}</div>
@if (! empty($treasurer['nip']))<div>NIP {{ $treasurer['nip'] }}</div>@endif
</td>
@endif
</tr>
</table>
@endif

@php($noteLines = \App\Domain\Documents\Format::lines($o['notes'] ?? null))
@if (count($noteLines) > 0)
<div class="terms">
@foreach ($noteLines as $line)
<p>{{ $line }}</p>
@endforeach
</div>
@endif

<div class="closing">
@if (! empty($amount['stamp']))
<table style="width: 100%;"><tr><td style="width: 108mm"></td><td style="border: 0.3mm dashed #555555; width: 22mm; height: 16mm; text-align: center; vertical-align: middle; font-size: 8pt; color: #555555;">Meterai</td></tr></table>
@endif
@include('documents.partials.signature')
</div>
@endsection
