<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title inertia>{{ config('app.name', 'Aroma System') }}</title>

        {{-- Applies the theme before first paint. Without this, reloading
             in dark mode shows a white flash while React boots. Must stay
             inline and render-blocking. --}}
        <script>
            (function () {
                try {
                    var stored = localStorage.getItem('aroma-theme');
                    var prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                    var dark = stored === 'dark' || ((!stored || stored === 'system') && prefersDark);
                    document.documentElement.classList.toggle('dark', dark);
                    document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
                } catch (e) {
                    // localStorage unavailable (private mode): fall back to light.
                }
            })();
        </script>

        @routes
        @viteReactRefresh
        @vite(['resources/js/app.jsx', "resources/js/Pages/{$page['component']}.jsx"])
        @inertiaHead
    </head>
    <body class="min-h-dvh bg-background text-foreground antialiased">
        @inertia
    </body>
</html>
