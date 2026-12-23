<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Down for maintenance - {{ $name }}</title>
        {{-- Self-contained, so it still shows when built assets are being replaced. --}}
        <style>
            :root { color-scheme: light dark; }
            body { display: grid; min-height: 100vh; margin: 0; place-items: center; font: 1rem/1.6 ui-sans-serif, system-ui, sans-serif; }
            main { max-width: 26rem; padding: 1.5rem; text-align: center; }
            h1 { font-size: 1.5rem; line-height: 1.3; }
        </style>
    </head>
    <body>
        <main>
            <h1>{{ $name }} is down for maintenance</h1>
            <p>We are working on it and will be back soon. Please try again in a few minutes.</p>
        </main>
    </body>
</html>
