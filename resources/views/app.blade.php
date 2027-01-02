<!DOCTYPE html>
<html lang="id" class="ringkas" data-product="jogja">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="theme-color" content="#f5f6f8">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">

        @if ($colorMark = \App\Support\WorkspaceBrand::mark(false))
            <meta name="latansa-mark-color" content="{{ $colorMark }}">
        @endif
        @if ($mark = \App\Support\WorkspaceBrand::mark())
            <meta name="latansa-mark" content="{{ $mark }}">
        @endif
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>Latansa Jogja</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        @include('workspace-symbols')
        <x-inertia::app />
    </body>
</html>
