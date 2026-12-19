<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#984126">
        <meta name="application-name" content="Kampilo">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-title" content="Kampilo">
        <link rel="manifest" href="/manifest.webmanifest">
        <link rel="apple-touch-icon" href="/pwa/icon-192.png">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                try {
                    const palette = localStorage.getItem('kampilo.palette');
                    if (palette === 'forest' || palette === 'coast') {
                        document.documentElement.dataset.palette = palette;
                    }
                } catch {
                    // The default palette also works without storage.
                }

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: #f6efe3;
            }

            html.dark {
                background-color: #211b17;
            }

            html[data-palette="forest"] { background-color: #eef2e7; }
            html.dark[data-palette="forest"] { background-color: #111f18; }
            html[data-palette="coast"] { background-color: #edf3f4; }
            html.dark[data-palette="coast"] { background-color: #111d23; }
        </style>
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">



        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx'])
        <x-inertia::head>
            <title>{{ config('app.name') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
