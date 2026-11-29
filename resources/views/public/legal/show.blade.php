@extends('layouts.public', ['title' => $title])

@section('content')
<article class="mx-auto max-w-3xl px-4 py-10 md:px-8 md:py-16">
    <h1 class="text-2xl md:text-3xl">{{ $title }}</h1>
    <p class="mt-2 text-sm text-muted-foreground">{{ __('Last updated: :date', ['date' => $updated]) }}</p>
    <div class="mt-8 flex max-w-[68ch] flex-col gap-6 [&_h2]:text-xl [&_li]:ms-5 [&_li]:list-disc [&_ul]:flex [&_ul]:flex-col [&_ul]:gap-1">
        @include("public.legal.{$page}.".(in_array(app()->getLocale(), ['ar', 'fr', 'en'], true) ? app()->getLocale() : 'fr'))
    </div>
</article>
@endsection
