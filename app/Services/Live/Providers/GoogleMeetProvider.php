<?php

namespace App\Services\Live\Providers;

use App\Models\HostingAccount;
use App\Models\LiveClass;
use App\Services\Live\MeetingDetails;
use App\Services\Live\MeetingProvider;
use App\Services\Live\MeetingProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Google Meet, created as a Google Calendar event with a Meet link.
 *
 * Uses a Google Cloud service account with domain-wide delegation in the school's
 * Google Workspace, acting as the organiser (host = organiser email). Credentials:
 * the service account JSON key (client_email, private_key). Scopes to allow in the
 * Workspace admin console: calendar.events and meetings.space.readonly (attendance).
 */
class GoogleMeetProvider implements MeetingProvider
{
    public const CALENDAR = 'https://www.googleapis.com/calendar/v3/calendars/primary/events';

    public const SCOPES = 'https://www.googleapis.com/auth/calendar.events https://www.googleapis.com/auth/meetings.space.readonly';

    public function key(): string
    {
        return 'google';
    }

    public function check(HostingAccount $account): void
    {
        $this->send(fn () => $this->api($account)->get(self::CALENDAR, ['maxResults' => 1]));
    }

    public function create(HostingAccount $account, LiveClass $class): MeetingDetails
    {
        $event = $this->send(fn () => $this->api($account)->post(self::CALENDAR.'?conferenceDataVersion=1&sendUpdates=none', $this->payload($class) + [
            'conferenceData' => ['createRequest' => [
                'requestId' => 'taalim-'.$class->id.'-'.Str::random(8),
                'conferenceSolutionKey' => ['type' => 'hangoutsMeet'],
            ]],
        ]))->json();

        // The Meet link is usually ready at once; if Google says "pending", the sync job asks again.
        $link = $this->meetLink($event);

        return new MeetingDetails($event['id'], $link, $link);
    }

    public function update(HostingAccount $account, LiveClass $class): void
    {
        $this->send(fn () => $this->api($account)->patch(self::CALENDAR.'/'.rawurlencode($class->provider_meeting_id).'?sendUpdates=none', $this->payload($class)));
    }

    public function delete(HostingAccount $account, LiveClass $class): void
    {
        $response = $this->api($account)->delete(self::CALENDAR.'/'.rawurlencode($class->provider_meeting_id).'?sendUpdates=none');
        if ($response->failed() && ! in_array($response->status(), [404, 410], true)) {
            throw MeetingProviderException::fromResponse('Google', $response);
        }
    }

    public function hostUrl(HostingAccount $account, LiveClass $class): string
    {
        return $class->join_url ?: $this->meetLink($this->send(fn () => $this->api($account)->get(self::CALENDAR.'/'.rawurlencode($class->provider_meeting_id)))->json()) ?? '';
    }

    /** Finds the Meet link of a pending event (called by the sync job). */
    public function refreshLink(HostingAccount $account, LiveClass $class): ?string
    {
        return $this->meetLink($this->send(fn () => $this->api($account)->get(self::CALENDAR.'/'.rawurlencode($class->provider_meeting_id)))->json());
    }

    public function participants(HostingAccount $account, LiveClass $class): array
    {
        $code = $class->join_url ? basename(parse_url($class->join_url, PHP_URL_PATH) ?? '') : null;
        if (! $code) {
            return [];
        }

        $records = $this->send(fn () => $this->api($account)->get('https://meet.googleapis.com/v2/conferenceRecords', [
            'filter' => sprintf('space.meeting_code = "%s"', $code),
        ]))->json('conferenceRecords') ?? [];

        $rows = [];
        foreach ($records as $record) {
            $participants = $this->send(fn () => $this->api($account)->get('https://meet.googleapis.com/v2/'.$record['name'].'/participants', ['pageSize' => 250]))->json('participants') ?? [];
            foreach ($participants as $p) {
                $start = $p['earliestStartTime'] ?? null;
                $end = $p['latestEndTime'] ?? null;
                $rows[] = [
                    'name' => $p['signedinUser']['displayName'] ?? $p['anonymousUser']['displayName'] ?? null,
                    'email' => null, // Meet returns a user id, not an email; matched by name.
                    'joined_at' => $start,
                    'left_at' => $end,
                    'duration_seconds' => $start && $end ? max(0, strtotime($end) - strtotime($start)) : 0,
                ];
            }
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    protected function payload(LiveClass $class): array
    {
        return [
            'summary' => $class->title,
            'description' => (string) $class->description,
            'start' => ['dateTime' => $class->starts_at->utc()->toIso8601ZuluString(), 'timeZone' => 'UTC'],
            'end' => ['dateTime' => $class->endsAt()->utc()->toIso8601ZuluString(), 'timeZone' => 'UTC'],
            'guestsCanInviteOthers' => false,
            'guestsCanSeeOtherGuests' => false,
        ];
    }

    /** @param  array<string, mixed>  $event */
    protected function meetLink(array $event): ?string
    {
        if (! empty($event['hangoutLink'])) {
            return $event['hangoutLink'];
        }
        foreach ($event['conferenceData']['entryPoints'] ?? [] as $entry) {
            if (($entry['entryPointType'] ?? null) === 'video') {
                return $entry['uri'];
            }
        }

        return null;
    }

    protected function api(HostingAccount $account): PendingRequest
    {
        return Http::withToken($this->token($account))->acceptJson()->timeout(20);
    }

    protected function token(HostingAccount $account): string
    {
        return Cache::remember("google.token.{$account->id}.".md5((string) $account->credential('client_email').$account->host), now()->addMinutes(55), function () use ($account) {
            $now = time();
            $segments = [
                $this->b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
                $this->b64(json_encode([
                    'iss' => $account->credential('client_email'),
                    'sub' => $account->host,
                    'scope' => self::SCOPES,
                    'aud' => 'https://oauth2.googleapis.com/token',
                    'iat' => $now,
                    'exp' => $now + 3600,
                ])),
            ];
            $key = openssl_pkey_get_private((string) $account->credential('private_key'));
            if (! $key || ! openssl_sign(implode('.', $segments), $signature, $key, OPENSSL_ALGO_SHA256)) {
                throw new MeetingProviderException('Google: the service account private key is not valid.');
            }
            $segments[] = $this->b64($signature);

            return $this->send(fn () => Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => implode('.', $segments),
            ]))->json('access_token');
        });
    }

    protected function b64(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    protected function send(callable $request): Response
    {
        try {
            $response = $request();
        } catch (ConnectionException $e) {
            throw new MeetingProviderException('Google: '.$e->getMessage(), retryable: true, previous: $e);
        }
        if ($response->failed()) {
            throw MeetingProviderException::fromResponse('Google', $response);
        }

        return $response;
    }
}
