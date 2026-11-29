<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * A payment receipt, printable, with a QR code to this same page (security plan S4). Anyone
 * with the link can check that a receipt is real and not refunded; the student's full name
 * is shown only to the student and to office staff, others see initials.
 */
class ReceiptController extends Controller
{
    public function show(string $code): View
    {
        $payment = Payment::query()->where('receipt_code', $code)->with(['user', 'subscription.plan', 'recorder'])->firstOrFail();
        $viewer = auth('web')->user();
        $full = $viewer && ($viewer->id === $payment->user_id || $viewer->can('payments.view'));

        $name = (string) $payment->user?->name;
        $initials = collect(preg_split('/\s+/u', trim($name)) ?: [])->filter()->map(fn ($part) => mb_substr($part, 0, 1).'.')->implode(' ');

        $qr = (new Writer(new ImageRenderer(new RendererStyle(132, 1), new SvgImageBackEnd)))->writeString($payment->receiptUrl());

        return view('public.receipt', [
            'payment' => $payment,
            'student' => $full ? $name : $initials,
            'qr' => trim(Str::after($qr, "\n")),
        ]);
    }
}
