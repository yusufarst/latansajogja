{{-- One label. `$label` is built by App\Domain\Stock\Labels\Printing: name and code are plain text, the SVG is our own markup. --}}
<div class="label" data-test="label-cell"@if ($label['product'] !== null) data-product="{{ $label['product'] }}"@endif>
<div class="label-name">{{ $label['name'] }}</div>
{!! $label['svg'] !!}
@if ($label['digits'] !== null)
<div class="label-digits">{{ $label['digits'] }}</div>
@endif
<div class="label-code">{{ $label['code'] }}</div>
</div>
