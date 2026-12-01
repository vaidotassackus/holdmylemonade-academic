<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Hold My Lemonade</title>
    <style nonce="{{ $nonce }}">
        body { margin: 0; padding: 32px; font-family: system-ui, sans-serif; background: #fff; color: #111827; text-align: center; }
        main { max-width: 360px; margin: 20vh auto 0; }
        a { display: block; margin-top: 24px; padding: 16px; border-radius: 12px; background: #4f46e5; color: #fff; text-decoration: none; font-weight: 600; }
    </style>
</head>
<body>
    <main>
        <h1>Hold My Lemonade</h1>
        <p>{{ __('auth.google.returningToApp') }}</p>
        <a href="{{ $completionUrl }}" rel="noreferrer">{{ __('auth.google.openApp') }}</a>
    </main>
    <script nonce="{{ $nonce }}">
        window.location.replace(@json($completionUrl, JSON_UNESCAPED_SLASHES));
    </script>
</body>
</html>
