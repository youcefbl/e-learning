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
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Zoom, through a Server-to-Server OAuth app (Zoom Marketplace → Develop → Build app).
 * Credentials: account_id, client_id, client_secret. Host: the Zoom user (email or id)
 * whose licence hosts the meetings; one licensed user hosts one meeting at a time.
 * Scopes: meeting:write:admin (or meeting:write:meeting:admin), meeting:read:admin,
 * report:read:admin (attendance; needs a Pro plan or higher), user:read:admin.
 */
class ZoomProvider implements MeetingProvider
{
    public const API = 'https://api.zoom.us/v2';

    public function key(): string
    {
        return 'zoom';
    }

    public function check(HostingAccount $account): void
    {
        $this->send(fn () => $this->api($account)->get('/users/'.rawurlencode($this->host($account))));
    }

    public function create(HostingAccount $account, LiveClass $class): MeetingDetails
    {
        // A previous attempt may have created the meeting even though its answer was lost
        // (timeout): reuse it instead of creating a second one.
        if ($class->provider_create_started_at !== null && ($existing = $this->findCreated($account, $class))) {
            return $existing;
        }

        $data = $this->send(fn () => $this->api($account)->post('/users/'.rawurlencode($this->host($account)).'/meetings', $this->payload($class) + [
            'type' => 2, // scheduled
        ]))->json();

        return new MeetingDetails((string) $data['id'], $data['join_url'] ?? null, $data['start_url'] ?? null, $data['password'] ?? null);
    }

    /**
     * The meeting this class created on an earlier attempt, if any. The host account runs one
     * meeting at a time (LiveClasses::assertAccountFree), so a meeting of this host with the
     * same topic and start time is this class's.
     */
    protected function findCreated(HostingAccount $account, LiveClass $class): ?MeetingDetails
    {
        $payload = $this->payload($class);
        $token = null;
        do {
            $page = $this->send(fn () => $this->api($account)->get('/users/'.rawurlencode($this->host($account)).'/meetings', array_filter([
                'type' => 'upcoming', 'page_size' => 300, 'next_page_token' => $token,
            ])))->json();
            foreach ($page['meetings'] ?? [] as $m) {
                if (($m['topic'] ?? null) === $payload['topic'] && ($m['start_time'] ?? null) === $payload['start_time']) {
                    $data = $this->send(fn () => $this->api($account)->get('/meetings/'.$m['id']))->json();

                    return new MeetingDetails((string) $data['id'], $data['join_url'] ?? null, $data['start_url'] ?? null, $data['password'] ?? null);
                }
            }
            $token = $page['next_page_token'] ?? null;
        } while ($token);

        return null;
    }

    public function update(HostingAccount $account, LiveClass $class): void
    {
        $this->send(fn () => $this->api($account)->patch('/meetings/'.$class->provider_meeting_id, $this->payload($class)));
    }

    public function delete(HostingAccount $account, LiveClass $class): void
    {
        $response = $this->api($account)->delete('/meetings/'.$class->provider_meeting_id, ['schedule_for_reminder' => 'false']);
        if ($response->failed() && $response->status() !== 404) {
            throw MeetingProviderException::fromResponse('Zoom', $response);
        }
    }

    public function hostUrl(HostingAccount $account, LiveClass $class): string
    {
        return $this->send(fn () => $this->api($account)->get('/meetings/'.$class->provider_meeting_id))->json('start_url');
    }

    /**
     * Registers the student for the meeting (approved at once) and returns their own join link.
     * Meetings created before personal links were on have no registration: null, so the class's
     * link is used.
     */
    public function personalJoinUrl(HostingAccount $account, LiveClass $class, User $student): ?array
    {
        if (! config('taalim.live.zoom_personal_links')) {
            return null;
        }

        [$first, $last] = array_pad(preg_split('/\s+/u', trim($student->name), 2) ?: [], 2, null);
        $response = $this->api($account)->post('/meetings/'.$class->provider_meeting_id.'/registrants', array_filter([
            'email' => $student->email,
            'first_name' => mb_substr($first ?: $student->name, 0, 64),
            'last_name' => $last ? mb_substr($last, 0, 64) : null,
            'auto_approve' => true,
        ]));

        // 3000/3038-style answers: this meeting has no registration (created before) — use its link.
        if ($response->status() === 400 && str_contains(mb_strtolower((string) $response->json('message')), 'registration')) {
            return null;
        }
        if ($response->failed()) {
            throw MeetingProviderException::fromResponse('Zoom', $response);
        }

        $url = (string) $response->json('join_url');
        if ($url === '') {
            throw new MeetingProviderException('Zoom: no join link for the registrant.', retryable: true);
        }

        return [$url, $response->json('registrant_id') ? (string) $response->json('registrant_id') : null];
    }

    public function participants(HostingAccount $account, LiveClass $class): array
    {
        $rows = [];
        $token = null;
        do {
            $page = $this->send(fn () => $this->api($account)->get('/report/meetings/'.$class->provider_meeting_id.'/participants', array_filter([
                'page_size' => 300,
                'next_page_token' => $token,
            ])))->json();
            foreach ($page['participants'] ?? [] as $p) {
                $rows[] = [
                    'name' => $p['name'] ?? null,
                    'email' => $p['user_email'] ?? null,
                    'joined_at' => $p['join_time'] ?? null,
                    'left_at' => $p['leave_time'] ?? null,
                    'duration_seconds' => (int) ($p['duration'] ?? 0),
                ];
            }
            $token = $page['next_page_token'] ?? null;
        } while ($token);

        return $rows;
    }

    /** @return array<string, mixed> */
    protected function payload(LiveClass $class): array
    {
        return [
            'topic' => mb_substr($class->title, 0, 200),
            'agenda' => mb_substr((string) $class->description, 0, 2000),
            'start_time' => $class->starts_at->utc()->format('Y-m-d\TH:i:s\Z'),
            'duration' => $class->duration_minutes,
            'timezone' => config('taalim.default_timezone'),
            'settings' => [
                'join_before_host' => false,
                'waiting_room' => true,
                'mute_upon_entry' => true,
                'meeting_authentication' => false,
                'auto_recording' => 'none',
            ] + (config('taalim.live.zoom_personal_links') ? [
                // Security plan S4: students get their own link (personalJoinUrl). Anyone else who
                // opens the general link only reaches a registration form the host never approves.
                'approval_type' => 1, // manual: registrations not added by the school stay pending
                'registration_type' => 1,
                'registrants_restrict_number' => 1, // one device at a time per link
                'registrants_email_notification' => false,
                'registrants_confirmation_email' => false,
            ] : []),
        ];
    }

    protected function host(HostingAccount $account): string
    {
        return $account->host ?: 'me';
    }

    protected function api(HostingAccount $account): PendingRequest
    {
        return Http::baseUrl(self::API)->withToken($this->token($account))->acceptJson()->timeout(20);
    }

    protected function token(HostingAccount $account): string
    {
        return Cache::remember("zoom.token.{$account->id}.".md5((string) $account->credential('client_id')), now()->addMinutes(55), function () use ($account) {
            $response = $this->send(fn () => Http::asForm()
                ->withBasicAuth((string) $account->credential('client_id'), (string) $account->credential('client_secret'))
                ->timeout(20)
                ->post('https://zoom.us/oauth/token', ['grant_type' => 'account_credentials', 'account_id' => $account->credential('account_id')]));

            return $response->json('access_token');
        });
    }

    protected function send(callable $request): Response
    {
        try {
            $response = $request();
        } catch (ConnectionException $e) {
            throw new MeetingProviderException('Zoom: '.$e->getMessage(), retryable: true, previous: $e);
        }
        if ($response->failed()) {
            throw MeetingProviderException::fromResponse('Zoom', $response);
        }

        return $response;
    }
}
