@php($dir = config('taalim.locales.'.app()->getLocale().'.dir', 'rtl'))
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ setting('site.name') }}</title>
    <meta name="description" content="{{ setting('site.tagline') ?? __('Learn online with live classes and guided courses.') }}">
    <meta property="og:title" content="{{ setting('site.name') }}">
    <meta property="og:type" content="website">
    <meta name="theme-color" content="#0d6e6e">
    @vite('resources/css/public.css')
</head>
<body>
    <header class="mx-auto flex max-w-6xl items-center justify-between px-4 py-4 md:px-8">
        <a href="{{ url('/') }}" class="inline-flex min-h-11 items-center gap-2 text-lg font-semibold">
            <span aria-hidden="true" class="grid size-8 place-items-center rounded-md bg-primary text-primary-foreground font-bold">{{ mb_substr(setting('site.name'), 0, 1) }}</span>
            {{ setting('site.name') }}
        </a>
        <nav aria-label="{{ __('Languages') }}" class="flex gap-1">
            @foreach (config('taalim.locales') as $code => $l)
                @continue($code === app()->getLocale())
                <a href="?lang={{ $code }}" lang="{{ $code }}" class="inline-flex min-h-11 items-center rounded-md px-3 text-sm text-muted-foreground hover:bg-muted">{{ $l['name'] }}</a>
            @endforeach
        </nav>
    </header>
    <main id="main" class="mx-auto max-w-6xl px-4 py-16 md:px-8 md:py-24">
        <div class="max-w-2xl">
            <h1 class="text-3xl md:text-[2.441rem]">{{ setting('site.tagline') ?? __('Learn online with live classes and guided courses.') }}</h1>
            <p class="mt-4 text-lg text-muted-foreground">{{ __('Courses from your teachers, live classes on Zoom or Google Meet, and your progress in one place.') }}</p>
            <div class="mt-8 flex flex-wrap gap-3">
                <a href="{{ url('/app') }}" class="inline-flex min-h-12 items-center rounded-md bg-primary px-6 font-medium text-primary-foreground hover:bg-primary-hover">{{ __('Open the app') }}</a>
                @if (setting('registration.open'))
                    <a href="{{ url('/app/register') }}" class="inline-flex min-h-12 items-center rounded-md border border-border bg-card px-6 font-medium hover:bg-muted">{{ __('Create an account') }}</a>
                @endif
            </div>
        </div>
    </main>
</body>
</html>
