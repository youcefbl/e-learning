{{-- "This wasn't me" from the new-device email: sign out everywhere and reset the password. --}}
@extends('layouts.public', ['title' => __('Secure your account')])

@push('head')
    <meta name="robots" content="noindex">
@endpush

@section('content')
<div class="mx-auto flex max-w-xl flex-col items-center gap-4 px-4 py-24 text-center">
    @if ($done)
        <h1 class="text-2xl md:text-3xl">{{ __('Your account is signed out everywhere') }}</h1>
        <p class="text-muted-foreground">{{ __('We sent you an email with a link to choose a new password. Until then, nobody can use the account with the old sign-ins.') }}</p>
        <a href="{{ url('/app/login') }}" class="mt-4 inline-flex min-h-11 items-center rounded-md bg-primary px-5 font-medium text-primary-foreground hover:bg-primary-hover">{{ __('Back to the app') }}</a>
    @else
        <h1 class="text-2xl md:text-3xl">{{ __('Secure your account') }}</h1>
        <p class="text-muted-foreground">{{ __('Your account was opened on :device. If this was not you, sign out every device now. We will then email you a link to choose a new password.', ['device' => $signIn->name ?? __('Browser')]) }}</p>
        <form method="post" action="{{ request()->fullUrl() }}" class="mt-4">
            @csrf
            <button type="submit" class="inline-flex min-h-11 items-center rounded-md bg-primary px-5 font-medium text-primary-foreground hover:bg-primary-hover">{{ __('Sign out everywhere') }}</button>
        </form>
        <a href="{{ url('/app') }}" class="inline-flex min-h-11 items-center text-sm text-muted-foreground underline underline-offset-4">{{ __('It was me, go back') }}</a>
    @endif
</div>
@endsection
