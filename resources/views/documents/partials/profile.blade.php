@if (! empty($s['profile']))
    @php($profile = $s['profile'])
    @if (! empty($profile['letter']))
        <p class="small">{{ $profile['letter'] }}</p>
    @endif
    @foreach (\App\Domain\Documents\Format::lines($profile['body']) as $line)
        <p>{{ $line }}</p>
    @endforeach
    <table class="meta">
        @foreach ($profile['fields'] as $field)
            @if ($field['value'] !== null && $field['value'] !== '')
                <tr><td>{{ $field['label'] }}</td><td>:</td><td>{{ $field['value'] }}</td></tr>
            @endif
        @endforeach
        @if ($profile['amount'] !== null)
            <tr><td>{{ $profile['formula_label'] }}</td><td>:</td><td>{{ \App\Domain\Documents\Format::rupiah($profile['amount']) }}</td></tr>
        @endif
    </table>
@endif
