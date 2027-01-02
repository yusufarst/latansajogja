@if (str_starts_with($page['component'], 'auth/') || $page['component'] === 'settings/two-factor')
    @include('auth-jogja')
@else
    {!! \App\Support\DirectHtml::render($page) !!}
@endif
