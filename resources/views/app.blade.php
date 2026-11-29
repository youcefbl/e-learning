<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0d6e6e">
    @include('partials.theme')
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="icon" href="/favicon-32.png" sizes="32x32" type="image/png">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="robots" content="noindex">
    <title>{{ setting('site.name') }}</title>
    @viteReactRefresh
    @vite('resources/app/main.tsx')
</head>
<body>
    <div id="root"></div>
    <noscript>{{ __('This app needs JavaScript.') }}</noscript>
</body>
</html>
