<?php

namespace App\Services\Security;

use App\Models\ContentAccess;
use App\Models\SignIn;
use App\Models\User;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Security plan S5: when a leaked copy points to an account (reference code in the watermark
 * or PDF stamp), the office keeps the evidence: every sign-in and everything the account opened.
 */
class Evidence
{
    /** One CSV (UTF-8 with BOM for Excel). The export itself is logged. */
    public function download(User $user): StreamedResponse
    {
        activity('security')->causedBy(auth()->user())->performedOn($user)->event('evidence_exported')->log('security.evidence_exported');

        $tz = config('taalim.default_timezone');
        $at = fn ($date) => $date?->setTimezone($tz)->format('Y-m-d H:i:s');
        $name = 'evidence-'.$user->refCode().'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($user, $at) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [__('Date'), __('What'), __('Details'), __('IP address'), __('Device'), __('Ended')]);
            fputcsv($out, ['', __('Reference'), $user->ref_code, '', $user->name, $user->email]);

            SignIn::query()->where('user_id', $user->id)->orderBy('id')->each(function (SignIn $s) use ($out, $at) {
                fputcsv($out, [$at($s->created_at), __('Sign-in'), $s->kind, $s->ip, $s->name ?? $s->user_agent,
                    $s->ended_at ? $at($s->ended_at).' ('.__("sign_in_end.{$s->end_reason}").')' : '']);
            });
            ContentAccess::query()->where('user_id', $user->id)->with(['course', 'lesson', 'media'])->orderBy('id')
                ->each(function (ContentAccess $a) use ($out, $at) {
                    fputcsv($out, [$at($a->created_at), __("content_kind.{$a->kind}"),
                        trim(implode(' › ', array_filter([$a->course?->translate('title'), $a->lesson?->title, $a->media?->original_name]))), $a->ip, '', '']);
                });
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
