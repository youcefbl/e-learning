{{-- Payment receipt with a QR code to this page, where anyone can check it (security plan S4). --}}
@extends('layouts.public', ['title' => __('Receipt').' '.$payment->receiptNumber()])

@push('head')
    <meta name="robots" content="noindex">
    <style>@media print { header, footer, .no-print { display: none !important; } body { background: #fff; } }</style>
@endpush

@php($money = fn ($n) => number_format($n, 0, ',', ' ').' '.__('DA'))
@php($date = fn ($d) => $d->locale(app()->getLocale())->isoFormat('LL'))

@section('content')
<div class="mx-auto flex max-w-xl flex-col gap-6 px-4 py-12">
    <div @class(['rounded-md px-4 py-3 text-sm font-medium', 'bg-primary-soft text-primary' => ! $payment->refunded_at, 'bg-muted text-foreground' => $payment->refunded_at]) role="status">
        @if ($payment->refunded_at)
            {{ __('This receipt is real, but the payment was refunded on :date. It no longer gives access.', ['date' => $date($payment->refunded_at)]) }}
        @else
            {{ __('This receipt is real: the school recorded this payment.') }}
        @endif
    </div>

    <article class="flex flex-col gap-5 rounded-lg border bg-card p-6">
        <header class="flex items-start justify-between gap-4">
            <div>
                <p class="text-sm text-muted-foreground">{{ setting('site.name') }}</p>
                <h1 class="text-2xl">{{ __('Receipt') }} <span dir="ltr" class="tabular-nums">{{ $payment->receiptNumber() }}</span></h1>
            </div>
            <div class="shrink-0 rounded bg-white p-1 [&_svg]:size-24" role="img" aria-label="{{ __('QR code to check this receipt') }}">{!! $qr !!}</div>
        </header>

        <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
            <dt class="text-muted-foreground">{{ __('Student') }}</dt><dd><bdi>{{ $student }}</bdi></dd>
            <dt class="text-muted-foreground">{{ __('Plan') }}</dt><dd><bdi>{{ $payment->subscription?->plan?->translate('name') }}</bdi></dd>
            <dt class="text-muted-foreground">{{ __('Amount') }}</dt><dd class="font-semibold tabular-nums">{{ $money($payment->amount) }}</dd>
            <dt class="text-muted-foreground">{{ __('Method') }}</dt><dd>{{ __("payment_method.{$payment->method}") }}</dd>
            <dt class="text-muted-foreground">{{ __('Paid on') }}</dt><dd>{{ $date($payment->paid_on ?? $payment->created_at->setTimezone(config('taalim.default_timezone'))) }}</dd>
            <dt class="text-muted-foreground">{{ __('Period') }}</dt><dd>{{ $date($payment->period_start) }} – {{ $date($payment->period_end) }}</dd>
        </dl>

        <p class="text-xs text-muted-foreground">{{ __('Scan the code or open this page to check the receipt. A receipt that does not open here was not issued by the school.') }}</p>
    </article>

    <div class="no-print flex justify-center">
        <button type="button" onclick="window.print()" class="inline-flex min-h-11 items-center rounded-md bg-primary px-5 font-medium text-primary-foreground hover:bg-primary-hover">{{ __('Print') }}</button>
    </div>
</div>
@endsection
