@extends('layouts.public', ['title' => $title])

@section('content')
<div class="mx-auto flex max-w-xl flex-col items-center gap-4 px-4 py-24 text-center">
    <p class="text-sm font-semibold text-primary">{{ $code }}</p>
    <h1 class="text-2xl md:text-3xl">{{ $title }}</h1>
    <p class="text-muted-foreground">{{ $body }}</p>
    <div class="mt-4 flex flex-wrap justify-center gap-3">
        <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center rounded-md bg-primary px-5 font-medium text-primary-foreground hover:bg-primary-hover">{{ __('Home page') }}</a>
        <a href="{{ route('courses.index') }}" class="inline-flex min-h-11 items-center rounded-md border border-border bg-card px-5 font-medium hover:bg-muted">{{ __('Courses') }}</a>
    </div>
</div>
@endsection
