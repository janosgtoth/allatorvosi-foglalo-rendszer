<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Sötét mód nincs (világos rendelő, nappali tabletek): a lap mindig világos. --}}
        <style>
            html {
                background-color: #ffffff;
                color-scheme: light;
            }
        </style>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @fonts

        @viteReactRefresh
        {{-- Az oldalkomponenst az Inertia tölti be. A manifestben nem minden oldalnak van saját kulcsa (a Sorszam/Kiosk közös chunk, mert a Sorszam/Preview is importálja), ezért itt nem soroljuk fel: build módban 500-at adna. --}}
        @vite(['resources/css/app.css', 'resources/js/app.tsx'])
        <x-inertia::head>
            <title>{{ config('app.name', 'Laravel') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
