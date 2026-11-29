<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0d6e6e">
    <meta name="robots" content="noindex">
    <title>{{ setting('site.name') }}</title>
    <link rel="icon" href="/favicon.ico">
    @viteReactRefresh
    @vite('resources/app/main.tsx')
</head>
<body>
    <div id="root"></div>
    <noscript>{{ __('This app needs JavaScript.') }}</noscript>
</body>
</html>
