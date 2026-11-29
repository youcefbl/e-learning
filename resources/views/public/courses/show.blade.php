@php
    $title = $course->translate('title');
    $summary = $course->translate('summary');
    $locale = app()->getLocale();
    $outcomes = array_values(array_filter((array) (($course->outcomes ?? [])[$locale] ?? ($course->outcomes ?? [])[$course->language] ?? [])));
@endphp
@extends('layouts.public', ['title' => $title, 'description' => $summary, 'image' => $course->coverUrl(), 'ogType' => 'article'])

@push('head')
<script type="application/ld+json">{!! json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'Course',
    'name' => $title,
    'description' => $summary,
    'inLanguage' => $course->language,
    'provider' => ['@type' => 'Organization', 'name' => setting('site.name'), 'url' => url('/')],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
@endpush

@section('content')
<div class="border-b border-border bg-card">
    <div class="mx-auto grid max-w-6xl gap-8 px-4 py-8 md:px-8 md:py-12 lg:grid-cols-[1fr_22rem]">
        <div>
            <nav aria-label="{{ __('Breadcrumb') }}" class="mb-4 text-sm text-muted-foreground">
                <a href="{{ route('courses.index') }}" class="inline-flex min-h-11 min-w-11 items-center hover:text-foreground">{{ __('Courses') }}</a>
            </nav>
            <h1 class="text-2xl md:text-3xl"><bdi>{{ $title }}</bdi></h1>
            @if ($summary)<p class="mt-3 max-w-[68ch] text-lg text-muted-foreground"><bdi>{{ $summary }}</bdi></p>@endif
            <dl class="mt-5 flex flex-wrap gap-x-6 gap-y-2 text-sm">
                <div><dt class="sr-only">{{ __('Teacher') }}</dt><dd class="font-medium">{{ $course->teachers->pluck('name')->whenEmpty(fn ($c) => $c->push($course->owner->name))->join('، ') }}</dd></div>
                <div><dt class="sr-only">{{ __('Level') }}</dt><dd>{{ $course->level->getLabel() }}</dd></div>
                <div><dt class="sr-only">{{ __('Language') }}</dt><dd>{{ config("taalim.locales.{$course->language}.name") }}</dd></div>
                <div><dt class="sr-only">{{ __('Length') }}</dt><dd>{{ trans_choice(':count lesson|:count lessons', $course->lessons_count, ['count' => $course->lessons_count]) }}@if ($course->duration_seconds) · {{ \App\Support\Duration::human($course->duration_seconds) }}@endif</dd></div>
            </dl>
        </div>
        <aside class="flex flex-col gap-4 rounded-lg border border-border p-4 lg:self-start">
            @if ($url = $course->coverUrl())
                <img src="{{ $url }}" alt="" width="640" height="360" class="aspect-video w-full rounded-md object-cover">
            @endif
            <a href="{{ url('/app/courses/'.$course->slug) }}" class="inline-flex min-h-12 items-center justify-center rounded-md bg-primary px-6 font-medium text-primary-foreground hover:bg-primary-hover">{{ __('Start learning') }}</a>
            <p class="text-sm text-muted-foreground">{{ __('Included with a subscription. Ask the school office to activate yours.') }} <a href="{{ route('plans') }}" class="underline hover:text-foreground">{{ __('See plans and prices') }}</a></p>
        </aside>
    </div>
</div>

<div class="mx-auto grid max-w-6xl gap-10 px-4 py-10 md:px-8 lg:grid-cols-[1fr_22rem]">
    <div class="flex flex-col gap-10">
        @if ($outcomes)
            <section aria-labelledby="h-outcomes">
                <h2 id="h-outcomes" class="text-xl">{{ __('What you will learn') }}</h2>
                <ul class="mt-4 grid gap-3 sm:grid-cols-2">
                    @foreach ($outcomes as $o)
                        <li class="flex gap-2"><span aria-hidden="true" class="mt-1 text-primary">✓</span><span dir="auto">{{ $o }}</span></li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section aria-labelledby="h-syllabus">
            <h2 id="h-syllabus" class="text-xl">{{ __('Syllabus') }}</h2>
            <ol class="mt-4 flex flex-col gap-3">
                @foreach ($course->modules as $module)
                    <li class="rounded-lg border border-border bg-card">
                        <details @if ($loop->first) open @endif>
                            <summary class="flex min-h-12 cursor-pointer items-center justify-between gap-3 px-4 py-3 font-medium">
                                <span><bdi>{{ $module->title }}</bdi></span>
                                <span class="shrink-0 text-sm font-normal text-muted-foreground">{{ trans_choice(':count lesson|:count lessons', $module->lessons->count(), ['count' => $module->lessons->count()]) }}</span>
                            </summary>
                            <ul class="border-t border-border">
                                @foreach ($module->lessons as $lesson)
                                    <li class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                                        <span><bdi>{{ $lesson->title }}</bdi></span>
                                        <span class="flex shrink-0 items-center gap-2 text-muted-foreground">
                                            @if ($lesson->is_preview)<span class="rounded-full bg-primary-soft px-2 py-0.5 text-xs font-medium text-primary">{{ __('Free preview') }}</span>@endif
                                            @if ($lesson->duration_seconds){{ \App\Support\Duration::human($lesson->duration_seconds) }}@endif
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        </details>
                    </li>
                @endforeach
            </ol>
        </section>

        @if ($description = $course->translate('description'))
            <section aria-labelledby="h-about">
                <h2 id="h-about" class="text-xl">{{ __('About this course') }}</h2>
                <div dir="auto" class="mt-4 max-w-[68ch] whitespace-pre-line">{{ $description }}</div>
            </section>
        @endif
    </div>
</div>
@endsection
