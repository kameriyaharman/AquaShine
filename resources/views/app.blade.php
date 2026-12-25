<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0f2336">
    <meta name="robots" content="noindex">
    <title>AquaShine</title>
    <link rel="icon" href="/icons/icon-192.png">
    <link rel="apple-touch-icon" href="/icons/icon-192.png">
    @if (request()->is('staff', 'staff/*'))
        <link rel="manifest" href="/manifest.webmanifest">
    @endif
    @viteReactRefresh
    @vite('resources/js/main.jsx')
</head>
<body><div id="root"></div></body>
</html>
