@php
    // Serve the same product document and icons. Guest screens never boot a workspace or expose its props.
    $component = $page['component'];
    $props = $page['props'];
    $security = $component === 'settings/two-factor';
    $entry = [
        'view' => $component,
        'previousEmail' => $component === 'auth/login' && is_string(old('email')) ? old('email') : '',
        'error' => $errors->first(),
        'enabled' => $security && (bool) ($props['twoFactorEnabled'] ?? false),
        'pending' => $security && request()->user()?->two_factor_secret !== null && ! ($props['twoFactorEnabled'] ?? false),
        'required' => $security && (bool) request()->user()?->isOwner(),
    ];
    $entrySource = file_get_contents(resource_path('jogja/index.html'));
    $head = \Illuminate\Support\Str::before($entrySource, '<script');
    $mark = \App\Support\WorkspaceBrand::mark(false) ?? '/favicon.svg';
    $head = \App\Support\DirectHtml::assets(str_replace('__JOGJA_FAVICON__', e($mark), $head));
@endphp
{!! \Illuminate\Support\Str::before($head, '</head>') !!}
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="access-state" content="{{ json_encode($entry, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) }}">
  <meta name="latansa-mark-color" content="{{ $mark }}">
</head>{!! \Illuminate\Support\Str::after($head, '</head>') !!}
{!! \App\Support\DirectHtml::assets('<script src="foundation/native.js"></script>
<script src="access.js"></script>
<script src="foundation/bahasa.js"></script>') !!}
</body>
</html>
