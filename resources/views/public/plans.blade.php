{{-- Plans and prices, what each includes, and how to pay (manual payment at the school office for now). --}}
@extends('layouts.public', ['title' => __('Plans and prices'), 'description' => __('Subscription plans in DZD, the courses they include and how to pay.')])

@section('content')
<div class="mx-auto max-w-6xl px-4 py-8 md:px-8 md:py-12">
    <h1 class="text-2xl md:text-3xl">{{ __('Plans and prices') }}</h1>
    <p class="mt-2 max-w-[68ch] text-muted-foreground">{{ __('One subscription opens the courses of its plan and their live classes. Prices are in Algerian dinars.') }}</p>

    @if ($plans->isEmpty())
        <p class="mt-8 rounded-lg border border-border bg-card p-6 text-muted-foreground">{{ __('Plans will be published soon. Contact the school office for prices.') }}</p>
    @else
        <ul class="mt-8 grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($plans as $plan)
                <li class="flex min-w-0 flex-col gap-3 rounded-lg border border-border bg-card p-5">
                    <h2 class="text-lg font-semibold"><bdi>{{ $plan->translate('name') }}</bdi></h2>
                    <p>
                        <span class="text-2xl font-bold" dir="ltr">{{ number_format($plan->price, 0, ',', ' ') }} DA</span>
                        <span class="text-muted-foreground">/ {{ trans_choice(':count month|:count months', $plan->duration_months, ['count' => $plan->duration_months]) }}</span>
                    </p>
                    @if ($plan->duration_months > 1)
                        <p class="text-sm text-muted-foreground">{{ __(':amount DA a month', ['amount' => number_format((int) round($plan->price / $plan->duration_months), 0, ',', ' ')]) }}</p>
                    @endif
                    @if ($description = $plan->translate('description'))
                        <p dir="auto">{{ $description }}</p>
                    @endif
                    <div class="text-sm">
                        @if ($plan->scope === \App\Models\Plan::SCOPE_ALL)
                            <p class="font-medium">{{ trans_choice('All courses (:count today)|All courses (:count today)', $courseCount, ['count' => $courseCount]) }}</p>
                        @else
                            <p class="font-medium">{{ __('Includes') }}</p>
                            <ul class="mt-1 list-disc ps-5 text-muted-foreground">
                                @foreach ($plan->courses as $course)
                                    <li><a href="{{ route('courses.show', $course->slug) }}" class="hover:text-foreground"><bdi>{{ $course->translate('title') }}</bdi></a></li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                    <a href="{{ url('/app/subscription') }}" class="mt-auto inline-flex min-h-11 items-center justify-center rounded-md bg-primary px-5 font-medium text-primary-foreground hover:bg-primary-hover">{{ __('Choose this plan') }}</a>
                </li>
            @endforeach
        </ul>
    @endif

    <section aria-labelledby="h-pay" class="mt-12 grid grid-cols-1 gap-6 lg:grid-cols-2">
        <div class="min-w-0 rounded-lg border border-border bg-card p-5">
            <h2 id="h-pay" class="text-xl">{{ __('How to pay') }}</h2>
            @if ($instructions)
                <p dir="auto" class="mt-3 whitespace-pre-line">{{ $instructions }}</p>
            @else
                <p class="mt-3">{{ __('Payment is made at the school office, in cash or by transfer. Online payment (Edahabia, CIB) will come later.') }}</p>
            @endif
            @if (setting('site.support_phone') || setting('site.support_email'))
                <p class="mt-3 text-sm text-muted-foreground">
                    {{ __('Questions:') }}
                    @if (setting('site.support_phone'))<a dir="ltr" class="underline" href="tel:{{ setting('site.support_phone') }}">{{ setting('site.support_phone') }}</a>@endif
                    @if (setting('site.support_phone') && setting('site.support_email')) · @endif
                    @if (setting('site.support_email'))<a class="underline" href="mailto:{{ setting('site.support_email') }}">{{ setting('site.support_email') }}</a>@endif
                </p>
            @endif
        </div>
        <div class="min-w-0 rounded-lg border border-border bg-card p-5">
            <h2 class="text-xl">{{ __('What happens next') }}</h2>
            <ol class="mt-3 flex list-decimal flex-col gap-2 ps-5">
                <li>{{ __('Create your account and choose a plan in the app. The office sees your request.') }}</li>
                <li>{{ __('Pay at the office. Keep the receipt number.') }}</li>
                <li>{{ __('The office records the payment: your courses open at once and you get an email.') }}</li>
                <li>{{ __('Before the end of the period, the app reminds you to renew.') }}</li>
            </ol>
        </div>
    </section>
</div>
@endsection
