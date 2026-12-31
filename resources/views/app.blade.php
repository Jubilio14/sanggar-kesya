<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"  @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <script src="{{ asset('js/session-history-guard.js') }}?v=1"></script>
    <meta name="kesya-session-context" content="{{ session(\App\Support\SessionLifecycle::KEY.'.context', '') }}">
    <meta name="kesya-session-status" content="{{ route('session.status', [], false) }}">
    <script src="{{ asset('js/session-lifecycle.js') }}?v=1" defer></script>

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script nonce="{{ Vite::cspNonce() }}">
            (function() {
                const appearance = @json($appearance ?? 'system', JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);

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
                background-color: #f7f4f0;
            }

            html.dark {
                background-color: #211b20;
            }
        </style>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="apple-touch-icon" href="/icons/kesya-192.png">
        <link rel="manifest" href="/manifest.webmanifest">
        <meta name="theme-color" content="#784356">

        <link rel="stylesheet" href="{{ asset('css/receipt.css') }}?v=2">
        <link rel="stylesheet" href="{{ asset('css/receipt-print.css') }}?v=1">

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        <x-inertia::head>
            <title>{{ config('app.name', 'Laravel') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
