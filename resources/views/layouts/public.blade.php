@php($locale = app()->getLocale())
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ config("taalim.locales.{$locale}.dir", 'rtl') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($title) ? $title.' · '.setting('site.name') : setting('site.name') }}</title>
    <meta name="description" content="{{ $description ?? setting('site.tagline') ?? __('Learn online with live classes and guided courses.') }}">
    <meta property="og:site_name" content="{{ setting('site.name') }}">
    <meta property="og:title" content="{{ $title ?? setting('site.name') }}">
    <meta property="og:description" content="{{ $description ?? setting('site.tagline') ?? __('Learn online with live classes and guided courses.') }}">
    <meta property="og:type" content="{{ $ogType ?? 'website' }}">
    <meta property="og:url" content="{{ url()->current() }}">
    @isset($image)<meta property="og:image" content="{{ $image }}">@endisset
    <meta name="twitter:card" content="{{ isset($image) ? 'summary_large_image' : 'summary' }}">
    <link rel="canonical" href="{{ url()->current() }}">
    @foreach (config('taalim.locales') as $code => $l)
        <link rel="alternate" hreflang="{{ $code }}" href="{{ url()->current() }}?lang={{ $code }}">
    @endforeach
    <meta name="theme-color" content="#0d6e6e">
    @include('partials.theme')
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="icon" href="/favicon-32.png" sizes="32x32" type="image/png">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <link rel="manifest" href="/manifest.webmanifest">
    @vite('resources/css/public.css')
    @stack('head')
</head>
<body class="flex min-h-dvh flex-col">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:start-2 focus:top-2 focus:z-50 focus:rounded-md focus:bg-card focus:px-4 focus:py-3">{{ __('Skip to content') }}</a>
    <header class="border-b border-border bg-card">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-2 px-4 py-2 md:px-8">
            <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center gap-2 text-lg font-semibold">
                <span aria-hidden="true" class="grid size-8 place-items-center rounded-md bg-primary font-bold text-primary-foreground">{{ mb_substr(setting('site.name'), 0, 1) }}</span>
                {{ setting('site.name') }}
            </a>
            <nav aria-label="{{ __('Main') }}" class="flex flex-wrap items-center gap-1">
                <a href="{{ route('courses.index') }}" class="inline-flex min-h-11 items-center rounded-md px-3 font-medium hover:bg-muted">{{ __('Courses') }}</a>
                <a href="{{ route('plans') }}" class="inline-flex min-h-11 items-center rounded-md px-3 font-medium hover:bg-muted">{{ __('Plans') }}</a>
                @foreach (config('taalim.locales') as $code => $l)
                    @continue($code === $locale)
                    <a href="?{{ http_build_query(array_merge(request()->except('lang'), ['lang' => $code])) }}" lang="{{ $code }}" hreflang="{{ $code }}" class="inline-flex min-h-11 items-center rounded-md px-3 text-sm text-muted-foreground hover:bg-muted">{{ $l['name'] }}</a>
                @endforeach
                <a href="{{ url('/app') }}" class="inline-flex min-h-11 items-center rounded-md bg-primary px-4 font-medium text-primary-foreground hover:bg-primary-hover">{{ __('Sign in') }}</a>
            </nav>
        </div>
    </header>
    <main id="main" class="flex-1">
        {{ $slot ?? '' }}
        @yield('content')
    </main>
    <footer class="border-t border-border">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-2 px-4 py-6 text-sm text-muted-foreground md:px-8">
            <span>© {{ now()->year }} {{ setting('site.name') }}</span>
            <nav aria-label="{{ __('Legal') }}" class="flex flex-wrap gap-x-4">
                <a class="inline-flex min-h-11 items-center hover:text-foreground" href="{{ route('privacy') }}">{{ __('Privacy policy') }}</a>
                <a class="inline-flex min-h-11 items-center hover:text-foreground" href="{{ route('terms') }}">{{ __('Terms of use') }}</a>
            </nav>
            @if (setting('site.support_email'))
                <a class="inline-flex min-h-11 items-center hover:text-foreground" href="mailto:{{ setting('site.support_email') }}">{{ setting('site.support_email') }}</a>
            @endif
            <div role="group" aria-label="{{ __('Appearance') }}" class="flex gap-1 rounded-md bg-muted p-1">
                @foreach (['system' => __('Auto (device setting)'), 'light' => __('Light'), 'dark' => __('Dark')] as $mode => $label)
                    <button type="button" data-theme-mode="{{ $mode }}" aria-pressed="false" title="{{ $label }}" class="grid size-11 place-items-center rounded-sm text-muted-foreground hover:text-foreground aria-pressed:bg-card aria-pressed:text-foreground aria-pressed:shadow-sm">
                        <span class="sr-only">{{ $label }}</span>
                        @if ($mode === 'system')
                            <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="14" x="2" y="3" rx="2"/><line x1="8" x2="16" y1="21" y2="21"/><line x1="12" x2="12" y1="17" y2="21"/></svg>
                        @elseif ($mode === 'light')
                            <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
                        @else
                            <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>
                        @endif
                    </button>
                @endforeach
            </div>
        </div>
    </footer>
</body>
</html>
