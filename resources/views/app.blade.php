<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        @inject('brandingService', 'App\Services\BrandingService')
        @php($branding = $brandingService->publicBranding())
        <title inertia>{{ $branding['name'] }}</title>
        <link rel="icon" href="{{ $branding['favicon_url'] }}">

        {{-- Set the theme before first paint, so dark mode does not flash white. --}}
        <script>
            try {
                const saved = localStorage.getItem('appearance');
                const dark = saved === 'dark' || (saved !== 'light' && matchMedia('(prefers-color-scheme: dark)').matches);
                document.documentElement.classList.toggle('dark', dark);
            } catch {}
        </script>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />

        @routes
        @viteReactRefresh
        @vite(['resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        {{-- Validated hex colors only, see BrandingService::themeCss(). --}}
        <style>{!! $brandingService->themeCss() !!}</style>
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
