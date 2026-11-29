@extends('layouts.public', ['title' => __('Courses'), 'description' => __('Browse the courses: levels, languages and teachers.')])

@section('content')
<div class="mx-auto max-w-6xl px-4 py-8 md:px-8 md:py-12">
    <h1 class="text-2xl md:text-3xl">{{ __('Courses') }}</h1>

    <form method="get" action="{{ route('courses.index') }}" class="mt-6 grid grid-cols-1 gap-3 rounded-lg border border-border bg-card p-4 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_1fr_auto]" role="search">
        <div class="flex min-w-0 flex-col gap-1">
            <label for="q" class="text-sm font-medium">{{ __('Search') }}</label>
            <input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" class="h-11 w-full min-w-0 rounded-md border border-input bg-card px-3 text-base">
        </div>
        <div class="flex min-w-0 flex-col gap-1">
            <label for="level" class="text-sm font-medium">{{ __('Level') }}</label>
            <select id="level" name="level" class="h-11 w-full min-w-0 rounded-md border border-input bg-card px-3 text-base">
                <option value="">{{ __('All') }}</option>
                @foreach (\App\Enums\CourseLevel::cases() as $level)
                    <option value="{{ $level->value }}" @selected(($filters['level'] ?? '') === $level->value)>{{ $level->getLabel() }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex min-w-0 flex-col gap-1">
            <label for="language" class="text-sm font-medium">{{ __('Language') }}</label>
            <select id="language" name="language" class="h-11 w-full min-w-0 rounded-md border border-input bg-card px-3 text-base">
                <option value="">{{ __('All') }}</option>
                @foreach (config('taalim.locales') as $code => $l)
                    <option value="{{ $code }}" @selected(($filters['language'] ?? '') === $code)>{{ $l['name'] }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex min-w-0 flex-col gap-1">
            <label for="teacher" class="text-sm font-medium">{{ __('Teacher') }}</label>
            <select id="teacher" name="teacher" class="h-11 w-full min-w-0 rounded-md border border-input bg-card px-3 text-base">
                <option value="">{{ __('All') }}</option>
                @foreach ($teachers as $t)
                    <option value="{{ $t->id }}" @selected((int) ($filters['teacher'] ?? 0) === $t->id)>{{ $t->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex items-end">
            <button class="inline-flex h-11 w-full items-center justify-center rounded-md bg-primary px-5 font-medium text-primary-foreground hover:bg-primary-hover">{{ __('Filter') }}</button>
        </div>
    </form>

    @if ($courses->isEmpty())
        <div class="mt-10 rounded-lg border border-dashed border-border px-6 py-12 text-center">
            <p class="text-lg font-semibold">{{ __('No course matches these filters.') }}</p>
            <a href="{{ route('courses.index') }}" class="mt-3 inline-flex min-h-11 items-center font-medium text-primary hover:underline">{{ __('Show all courses') }}</a>
        </div>
    @else
        <h2 class="sr-only">{{ __('Results') }}</h2>
        <ul class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($courses as $course)
                @include('public.courses._card', ['course' => $course])
            @endforeach
        </ul>
        <div class="mt-8">{{ $courses->links() }}</div>
    @endif
</div>
@endsection
