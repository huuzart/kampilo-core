<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#994636">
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
                    const choices = document.cookie.split(';').map(part => part.trim())
                        .filter(part => part.startsWith('kampilo_choice='));
                    const saved = choices.length === 1 && ['kampilo_choice=v1.preferences', 'kampilo_choice=v1.d', 'kampilo_choice=v1.dn', 'kampilo_choice=v1.di'].includes(choices[0])
                        ? localStorage.getItem('kampilo.palette')
                        : null;
                    const palette = saved === 'forest' ? 'gone-fishin' : saved === 'coast' ? 'seaside' : saved;
                    if (['campfire', 'gone-fishin', 'desert', 'mountain-air', 'canyon', 'sunrise', 'sequoia', 'garden', 'seaside'].includes(palette)) {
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
            html { background-color: var(--background, #efe5dc); }
            html.dark { background-color: var(--background, #1a1816); }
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
