@extends('layouts.public')

@section('content')
<div class="mx-auto max-w-6xl px-4 py-16 md:px-8 md:py-24">
    <div class="max-w-2xl">
        <h1 class="text-3xl md:text-[2.441rem]">{{ setting('site.tagline') ?? __('Learn online with live classes and guided courses.') }}</h1>
        <p class="mt-4 text-lg text-muted-foreground">{{ __('Courses from your teachers, live classes on Zoom or Google Meet, and your progress in one place.') }}</p>
        <div class="mt-8 flex flex-wrap gap-3">
            <a href="{{ route('courses.index') }}" class="inline-flex min-h-12 items-center rounded-md bg-primary px-6 font-medium text-primary-foreground hover:bg-primary-hover">{{ __('Browse the courses') }}</a>
            @if (setting('registration.open'))
                <a href="{{ url('/app/register') }}" class="inline-flex min-h-12 items-center rounded-md border border-border bg-card px-6 font-medium hover:bg-muted">{{ __('Create an account') }}</a>
            @endif
        </div>
    </div>
</div>
@endsection
