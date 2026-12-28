<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0f2336">
    <meta name="robots" content="noindex">
    @if (request()->is('b/*', 'book'))
        {{-- WhatsApp builds the picture and title above the message from these tags. --}}
        @php($shop = \App\Models\Setting::get('business_name'))
        <title>{{ $shop }}</title>
        <meta property="og:type" content="website">
        <meta property="og:site_name" content="{{ $shop }}">
        <meta property="og:title" content="{{ $shop }}">
        <meta property="og:description" content="{{ request()->is('book') ? 'Book your car wash' : 'Live status, photos and bill of your vehicle' }}">
        <meta property="og:url" content="{{ url()->current() }}">
        @if ($image = \App\Services\ShopImage::preview())
            <meta property="og:image" content="{{ $image }}">
            <meta property="og:image:type" content="image/jpeg">
            <meta property="og:image:width" content="1200">
            <meta property="og:image:height" content="630">
        @else
            <meta property="og:image" content="{{ url('/icons/icon-512.png') }}">
        @endif
    @else
        <title>BeuniqueS2</title>
    @endif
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
