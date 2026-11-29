{{-- Used when the database or cache may be down (500, 503): no settings, no routes. --}}
@php($locale = app()->getLocale())
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $locale === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    @include('partials.theme')
    <style>
        body { margin: 0; min-height: 100dvh; display: grid; place-items: center; background: #fbfaf8; color: #1c1f23; font-family: 'IBM Plex Sans Arabic', 'IBM Plex Sans', system-ui, sans-serif; line-height: 1.6; }
        main { max-width: 32rem; padding: 2rem 1rem; text-align: center; }
        p.code { color: #0d6e6e; font-weight: 600; margin: 0; }
        h1 { font-size: 1.5625rem; line-height: 1.25; margin: .5rem 0; }
        p { color: #5b6169; }
        a { display: inline-flex; align-items: center; min-height: 44px; padding: 0 1.25rem; border-radius: 8px; background: #0d6e6e; color: #fff; text-decoration: none; font-weight: 500; }
        .dark { color-scheme: dark; }
        .dark body { background: #121417; color: #eceae6; }
        .dark p { color: #a3a8ae; }
        .dark p.code { color: #4fb3ad; }
        .dark a { background: #4fb3ad; color: #0b1f1e; }
    </style>
</head>
<body>
    <main>
        <p class="code">{{ $code }}</p>
        <h1>{{ $title }}</h1>
        <p>{{ $body }}</p>
        <a href="/">{{ __('Home page') }}</a>
    </main>
</body>
</html>
