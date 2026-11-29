{{-- Where the "Test" meeting account sends people: a stand-in for Zoom / Google Meet in demos. --}}
@extends('layouts.public', ['title' => __('Demo meeting')])

@push('head')
    <meta name="robots" content="noindex">
@endpush

@section('content')
<div class="mx-auto flex max-w-xl flex-col items-center gap-4 px-4 py-24 text-center">
    <p class="text-sm font-semibold text-primary">{{ $host ? __('Teacher link') : __('Student link') }}</p>
    <h1 class="text-2xl md:text-3xl">{{ __('Demo meeting') }}</h1>
    <p class="text-muted-foreground">{{ __('This class uses the test meeting account, so there is no real meeting behind it. Once the school connects a Zoom or Google account, this button opens the real class.') }}</p>
    <p class="font-mono text-sm text-muted-foreground" dir="ltr">{{ $id }}</p>
    @if ($student)
        <p class="text-sm text-muted-foreground">{{ __('Personal link of the student with reference :ref: with Zoom, each student has their own link that works on one device at a time.', ['ref' => $student]) }}</p>
    @endif
    <div class="mt-4 flex flex-wrap justify-center gap-3">
        <a href="{{ url('/app/live') }}" class="inline-flex min-h-11 items-center rounded-md bg-primary px-5 font-medium text-primary-foreground hover:bg-primary-hover">{{ __('Back to the app') }}</a>
    </div>
</div>
@endsection
