<?php

namespace App\Services\Live\Providers;

use App\Models\HostingAccount;
use App\Models\LiveClass;
use App\Models\User;
use App\Services\Live\MeetingDetails;
use App\Services\Live\MeetingProvider;
use App\Services\Live\MeetingProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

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
        // A fixed event id per class: if an earlier attempt created the event but its answer was
        // lost, Google answers 409 and the existing event is used instead of a duplicate.
        $id = self::eventId($class);
        try {
            $response = $this->api($account)->post(self::CALENDAR.'?conferenceDataVersion=1&sendUpdates=none', ['id' => $id] + $this->payload($class) + [
                'conferenceData' => ['createRequest' => [
                    'requestId' => 'taalim-'.$id,
                    'conferenceSolutionKey' => ['type' => 'hangoutsMeet'],
                ]],
            ]);
        } catch (ConnectionException $e) {
            throw new MeetingProviderException('Google: '.$e->getMessage(), retryable: true, previous: $e);
        }
        if ($response->status() === 409) {
            // The event from an earlier attempt may carry older details (the class was moved since):
            // bring it up to date before its link is used.
            $this->update($account, tap(clone $class, fn ($c) => $c->provider_meeting_id = $id));
            $event = $this->send(fn () => $this->api($account)->get(self::CALENDAR.'/'.$id))->json();
        } else {
            $event = $this->send(fn () => $response)->json();
        }

        // The Meet link is usually ready at once; if Google says "pending", the sync job asks again.
        $link = $this->meetLink($event);

        return new MeetingDetails($event['id'], $link, $link);
    }

    /** Calendar event ids use base32hex (a–v, 0–9), 5 to 1024 characters; unique per install and class. */
    public static function eventId(LiveClass $class): string
    {
        return 'taalim'.substr(hash('sha256', config('app.key').'|live-class|'.$class->id), 0, 26);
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

    /**
     * Everyone who joined, across all conference records of the meeting code. Time present is
     * the sum of each participant's sessions, so gaps between reconnects don't count.
     */
    /**
     * Meet has no per-person links. Who may join without knocking is a Workspace setting
     * (DEPLOY.md: Meet access "Trusted"), so the class's link is used.
     */
    public function personalJoinUrl(HostingAccount $account, LiveClass $class, User $student): ?array
    {
        return null;
    }

    public function participants(HostingAccount $account, LiveClass $class): array
    {
        $code = $class->join_url ? basename(parse_url($class->join_url, PHP_URL_PATH) ?? '') : null;
        if (! $code) {
            return [];
        }

        $participants = [];
        foreach ($this->pages($account, 'https://meet.googleapis.com/v2/conferenceRecords', 'conferenceRecords', ['filter' => sprintf('space.meeting_code = "%s"', $code)]) as $record) {
            foreach ($this->pages($account, 'https://meet.googleapis.com/v2/'.$record['name'].'/participants', 'participants', ['pageSize' => 250]) as $p) {
                $participants[] = $p;
            }
        }

        // One session list per participant: fetched 25 at a time in parallel, not one by one.
        $rows = [];
        $token = $this->token($account);
        foreach (array_chunk($participants, 25) as $chunk) {
            $responses = Http::pool(fn (Pool $pool) => array_map(
                fn (array $p) => $pool->as($p['name'])->withToken($token)->acceptJson()->timeout(20)
                    ->get('https://meet.googleapis.com/v2/'.$p['name'].'/participantSessions', ['pageSize' => 250]),
                $chunk,
            ));
            foreach ($chunk as $p) {
                $response = $responses[$p['name']];
                if (! $response instanceof Response) {
                    throw new MeetingProviderException('Google: '.($response instanceof \Throwable ? $response->getMessage() : 'no answer'), retryable: true);
                }
                $page = $this->send(fn () => $response)->json();
                $sessions = $page['participantSessions'] ?? [];
                if (! empty($page['nextPageToken'])) { // rare: hundreds of reconnects
                    foreach ($this->pages($account, 'https://meet.googleapis.com/v2/'.$p['name'].'/participantSessions', 'participantSessions', ['pageSize' => 250, 'pageToken' => $page['nextPageToken']]) as $more) {
                        $sessions[] = $more;
                    }
                }
                $rows[] = $this->participantRow($p, $sessions);
            }
        }

        return $rows;
    }

    /**
     * Time present is the sum of the participant's sessions, so gaps between reconnects don't count.
     *
     * @param  array<string, mixed>  $p
     * @param  list<array<string, mixed>>  $sessions
     * @return array{name: ?string, email: null, joined_at: ?string, left_at: ?string, duration_seconds: int}
     */
    protected function participantRow(array $p, array $sessions): array
    {
        $seconds = 0;
        $first = $last = null;
        foreach ($sessions as $session) {
            $start = $session['startTime'] ?? null;
            $end = $session['endTime'] ?? null;
            if ($start && $end) {
                $seconds += max(0, strtotime($end) - strtotime($start));
            }
            $first = $start && (! $first || $start < $first) ? $start : $first;
            $last = $end && (! $last || $end > $last) ? $end : $last;
        }

        return [
            'name' => $p['signedinUser']['displayName'] ?? $p['anonymousUser']['displayName'] ?? $p['phoneUser']['displayName'] ?? null,
            'email' => null, // Meet returns a user id, not an email; matched by name when unambiguous.
            'joined_at' => $first ?? $p['earliestStartTime'] ?? null,
            'left_at' => $last ?? $p['latestEndTime'] ?? null,
            'duration_seconds' => $seconds,
        ];
    }

    /**
     * Every item of a paginated Meet API list.
     *
     * @param  array<string, mixed>  $query
     * @return \Generator<int, array<string, mixed>>
     */
    protected function pages(HostingAccount $account, string $url, string $key, array $query = []): \Generator
    {
        $token = null;
        do {
            $page = $this->send(fn () => $this->api($account)->get($url, array_filter($query + ['pageToken' => $token])))->json();
            yield from $page[$key] ?? [];
            $token = $page['nextPageToken'] ?? null;
        } while ($token);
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
