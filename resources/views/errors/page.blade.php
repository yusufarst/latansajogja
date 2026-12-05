<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} · Latansa Jogja</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 16px;
            background: #f5f6f8; color: #1b2733; font-family: 'Inter Variable', system-ui, 'Segoe UI', Roboto, Arial, sans-serif; }
        main { width: 100%; max-width: 480px; background: #fff; border: 1px solid #dce3ea; border-radius: 12px; padding: 32px 24px; }
        .wordmark { font-weight: 600; font-size: 14px; margin: 0 0 24px; }
        h1 { font-size: 20px; line-height: 28px; font-weight: 600; letter-spacing: -0.01em; margin: 0 0 8px; }
        p { font-size: 16px; line-height: 24px; margin: 0 0 16px; }
        .ref { font-size: 14px; color: #526171; font-variant-numeric: tabular-nums; }
        a { display: inline-flex; align-items: center; min-height: 44px; padding: 0 16px; border-radius: 6px; background: #294a66; color: #fff;
            text-decoration: none; font-weight: 500; font-size: 14px; }
        a:focus-visible { outline: 2px solid #294a66; outline-offset: 2px; }
    </style>
</head>
<body>
<main>
    <p class="wordmark">Latansa Jogja</p>
    <h1>{{ $title }}</h1>
    <p>{{ $message }}</p>
    <p class="ref">{{ __('errors.reference') }}: <span data-reference>{{ $reference }}</span> ({{ $status }})</p>
    <a href="{{ $signedIn ? '/dashboard' : '/login' }}">{{ $signedIn ? __('errors.home') : __('errors.login') }}</a>
</main>
</body>
</html>
