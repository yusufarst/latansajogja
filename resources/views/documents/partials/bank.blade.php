@php($bank = $s['bank'] ?? null)
@if ($bank)
<div class="terms">
<div class="terms-title">Pembayaran dapat ditransfer ke:</div>
<table class="meta">
<tr><td>Bank</td><td>:</td><td>{{ $bank['bank_name'] }}@if (! empty($bank['branch'])) — {{ $bank['branch'] }}@endif</td></tr>
<tr><td>No. rekening</td><td>:</td><td><strong>{{ $bank['account_number'] }}</strong></td></tr>
<tr><td>Atas nama</td><td>:</td><td>{{ $bank['account_holder'] }}</td></tr>
</table>
</div>
@endif
