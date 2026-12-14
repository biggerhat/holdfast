<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark" style="color-scheme: dark">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title inertia>{{ config('app.name', 'Holdfast') }}</title>
        <meta name="description" content="Games set on Moor, a broken world held together by machines nobody remembers building: a card duel, an auto-battler, tactics, a roguelike and a tower defence, with one cast of eight Champions." inertia="description">
        <meta name="theme-color" content="#020617">
        <meta property="og:site_name" content="{{ config('app.name', 'Holdfast') }}">
        <meta property="og:type" content="website">
        <meta property="og:title" content="{{ config('app.name', 'Holdfast') }}: the games of Moor" inertia="og:title">
        <meta property="og:description" content="A card duel, an auto-battler, tactics, a roguelike and a tower defence, with one cast of eight Champions." inertia="og:description">
        <link rel="icon" href="/favicon.ico" sizes="any">

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600|rajdhani:500,600,700|share-tech-mono:400&display=swap" rel="stylesheet" />

        @routes
        @vite(['resources/js/app.ts'])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
