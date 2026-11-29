<?php

namespace App\Services\Auth;

use App\Events\SignInEnded;
use App\Exceptions\ApiError;
use App\Models\SignIn;
use App\Models\User;
use App\Notifications\NewDeviceSignIn;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Who is signed in where (security plan S1, decision 59).
 *
 * Students have one sign-in at a time: a new one ends the others ("newest wins"), and at most
 * N devices first used in 30 days (setting). Teachers, office staff and admins have no limit.
 * Every request checks that its sign-in is still current (EnsureCurrentSignIn): a website
 * session can't be destroyed from outside (it lives in Redis), so ending one marks it here.
 * App tokens are deleted when their sign-in ends.
 */
class SignIns
{
    /** Roles that may stay signed in on several devices. */
    public const UNLIMITED_ROLES = [User::ROLE_ADMIN, User::ROLE_STAFF, User::ROLE_TEACHER];

    public function isLimited(User $user): bool
    {
        return config('taalim.enforce_one_sign_in')
            && (bool) setting('security.one_sign_in', true)
            && ! $user->hasAnyRole(self::UNLIMITED_ROLES);
    }

    /** The app's random device id (X-Device-Id), hashed. Null when missing or malformed. */
    public function deviceKey(Request $request): ?string
    {
        $id = (string) $request->header('X-Device-Id', '');

        return preg_match('/^[A-Za-z0-9_-]{16,64}$/', $id) ? hash('sha256', 'device|'.$id) : null;
    }

    public function isKnownDevice(User $user, ?string $key): bool
    {
        return $key !== null && SignIn::query()->where('user_id', $user->id)->where('device_key', $key)->exists();
    }

    /** Devices first used within the last 30 days (and after the office's last reset). */
    public function newDevicesCount(User $user): int
    {
        $since = now()->subDays(30);
        if ($user->devices_reset_at && $user->devices_reset_at->gt($since)) {
            $since = $user->devices_reset_at;
        }

        return SignIn::query()->where('user_id', $user->id)
            ->groupBy('device_key')->havingRaw('MIN(created_at) > ?', [$since])
            ->pluck('device_key')->count();
    }

    public function deviceLimit(): int
    {
        return max(0, (int) setting('security.new_devices_per_30_days', 2));
    }

    /** Refuse a sign-in from a new device once the limit is reached. Called before the two-factor step too. */
    public function assertDeviceAllowed(User $user, Request $request): void
    {
        $limit = $this->deviceLimit();
        if ($limit === 0 || ! $this->isLimited($user) || $this->isKnownDevice($user, $this->deviceKey($request))) {
            return;
        }

        if ($this->newDevicesCount($user) >= $limit) {
            activity('security')->causedBy($user)->performedOn($user)
                ->withProperties(['ip' => $request->ip(), 'agent' => mb_substr((string) $request->userAgent(), 0, 255)])
                ->event('device_limit')->log('sign_in.device_limit');

            throw new ApiError('device_limit', __('This account was already used on :n new devices in the last 30 days. To use this device, contact the school office.', ['n' => $limit]), 403);
        }
    }

    /**
     * Record a sign-in. $fresh is false for a session or token from before sign-ins were
     * recorded: it is written down without ending others or sending an alert.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function start(User $user, Request $request, string $kind, array $attributes = [], bool $fresh = true): SignIn
    {
        $key = $this->deviceKey($request);
        $newDevice = ! $this->isKnownDevice($user, $key);
        $firstEver = ! SignIn::query()->where('user_id', $user->id)->exists();
        $rememberToken = $user->getRememberToken();

        $signIn = SignIn::query()->create(array_merge([
            'user_id' => $user->id,
            'kind' => $kind,
            'device_key' => $key ?? hash('sha256', 'none|'.Str::random(40)),
            'name' => $kind === SignIn::WEB ? $this->describeAgent((string) $request->userAgent()) : null,
            'platform' => 'web',
            'locale' => app()->getLocale(),
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255) ?: null,
            'last_seen_at' => now(),
        ], array_filter($attributes, fn ($v) => $v !== null)));

        if (! $fresh) {
            return $signIn;
        }

        if ($this->isLimited($user)) {
            $this->endAll($user, SignIn::REPLACED, except: $signIn->id);

            // Ending a remembered browser changed the remember token; give this browser the new one.
            if ($signIn->kind === SignIn::WEB && $signIn->remember && $user->getRememberToken() !== $rememberToken) {
                $this->queueRememberCookie($user);
            }
        }

        activity('security')->causedBy($user)->performedOn($signIn)
            ->withProperties(['kind' => $kind, 'device' => $signIn->name, 'ip' => $signIn->ip, 'new_device' => $newDevice])
            ->event('signed_in')->log('sign_in.started');

        // Off locally with the rest (ENFORCE_ONE_SIGN_IN): test browsers are all "new devices".
        if ($newDevice && ! $firstEver && config('taalim.enforce_one_sign_in')) {
            $user->notify(new NewDeviceSignIn($signIn));
        }

        return $signIn;
    }

    public function end(SignIn $signIn, string $reason, bool $broadcast = true): void
    {
        if ($signIn->ended_at !== null) {
            return;
        }

        $signIn->forceFill(['ended_at' => now(), 'end_reason' => $reason, 'push_token' => null])->save();
        Cache::forget($this->stateKey($signIn->id));

        if ($signIn->personal_access_token_id) {
            Cache::forget($this->tokenKey($signIn->personal_access_token_id));
            $token = PersonalAccessToken::query()->find($signIn->personal_access_token_id);
            if ($token) {
                // Remember why, so the app's next request can say so instead of a bare 401.
                if ($reason !== SignIn::SIGNED_OUT) {
                    Cache::put($this->endedTokenKey($token->token), $reason, now()->addDays(30));
                }
                $token->delete();
            }
        }

        // A "remember me" cookie would sign this browser straight back in: replace the remember token.
        if ($signIn->kind === SignIn::WEB && $signIn->remember && $reason !== SignIn::EXPIRED) {
            $user = $signIn->relationLoaded('user') ? $signIn->user : User::query()->find($signIn->user_id);
            if ($user) {
                $user->setRememberToken(Str::random(60));
                $user->saveQuietly();
            }
        }

        if ($broadcast) {
            rescue(fn () => event(new SignInEnded($signIn->user_id, $signIn->id, $reason)), report: false);
        }
    }

    public function endAll(User $user, string $reason, ?int $except = null): int
    {
        $signIns = SignIn::query()->active()->where('user_id', $user->id)
            ->when($except, fn ($query) => $query->whereKeyNot($except))
            ->get();

        foreach ($signIns as $signIn) {
            $signIn->setRelation('user', $user);
            $this->end($signIn, $reason);
        }

        return $signIns->count();
    }

    /** The sign-in this request uses, if it is still current. */
    public function current(Request $request): ?SignIn
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            return SignIn::query()->active()->where('personal_access_token_id', $token->getKey())->first();
        }

        $id = $request->hasSession() ? $request->session()->get('sign_in_id') : null;

        return $id ? SignIn::query()->active()->whereKey($id)->where('user_id', $user?->id)->first() : null;
    }

    /**
     * Check the request's sign-in. Returns why it ended (and signs the session out), or null
     * when it is current. Requests without a token or session (tests acting as a user) pass.
     */
    public function verify(Request $request, User $user): ?string
    {
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            // Ended sign-ins delete their token, so Sanctum has already refused those.
            $id = Cache::remember($this->tokenKey($token->getKey()), now()->addDay(), fn () => SignIn::query()
                ->active()->where('personal_access_token_id', $token->getKey())->value('id')
                ?? $this->start($user, $request, SignIn::APP, ['personal_access_token_id' => $token->getKey(), 'name' => $token->name], fresh: false)->id);
            $this->touch($id);

            return null;
        }

        if (! $request->hasSession() || ! Auth::guard('web')->check()) {
            return null;
        }

        $id = $request->session()->get('sign_in_id');
        if (! $id) {
            $id = $this->start($user, $request, SignIn::WEB, fresh: false)->id;
            $request->session()->put('sign_in_id', $id);

            return null;
        }

        $state = Cache::remember($this->stateKey($id), now()->addMinutes(10), function () use ($id) {
            $row = SignIn::query()->whereKey($id)->first(['id', 'user_id', 'ended_at', 'end_reason']);

            return $row ? ['user_id' => $row->user_id, 'reason' => $row->ended_at ? ($row->end_reason ?? SignIn::REVOKED) : null] : null;
        });

        $reason = match (true) {
            $state === null, $state['user_id'] !== $user->id => SignIn::REVOKED,
            default => $state['reason'],
        };

        if ($reason !== null) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $reason;
        }

        $this->touch($id);

        return null;
    }

    /** Why the app token in this Authorization header was ended, if it was. */
    public function endedTokenReason(?string $bearer): ?string
    {
        if (! $bearer || ! str_contains($bearer, '|')) {
            return null;
        }

        return Cache::get($this->endedTokenKey(hash('sha256', explode('|', $bearer, 2)[1])));
    }

    /** @return array{code: string, message: string} what the app shows after a sign-in ended */
    public function signedOutError(string $reason): array
    {
        return match ($reason) {
            SignIn::REPLACED => ['code' => 'signed_in_elsewhere', 'message' => __('Your account was opened on another device, so you were signed out here. An account is for one person only.')],
            SignIn::SECURED, SignIn::PASSWORD_RESET => ['code' => 'signed_out_everywhere', 'message' => __('For your security, your account was signed out on every device. Sign in again with your new password.')],
            default => ['code' => 'signed_out', 'message' => __('You were signed out. Sign in again.')],
        };
    }

    /** "Chrome · Android" from a browser's user agent. */
    public function describeAgent(string $agent): string
    {
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') || str_contains($agent, 'Opera') => 'Opera',
            str_contains($agent, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($agent, 'Firefox/') || str_contains($agent, 'FxiOS') => 'Firefox',
            str_contains($agent, 'Chrome/') || str_contains($agent, 'CriOS') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => __('Browser'),
        };
        $system = match (true) {
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone') => 'iPhone',
            str_contains($agent, 'iPad') => 'iPad',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS X') || str_contains($agent, 'Macintosh') => 'macOS',
            str_contains($agent, 'CrOS') => 'ChromeOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        return $system ? "{$browser} · {$system}" : $browser;
    }

    /** last_seen_at at most every 5 minutes per sign-in. */
    protected function touch(int $id): void
    {
        if (Cache::add("sign-in-seen:{$id}", 1, 300)) {
            SignIn::query()->whereKey($id)->update(['last_seen_at' => now()]);
        }
    }

    /** The guard's own remember cookie, made again with the new remember token (the method is protected). */
    protected function queueRememberCookie(User $user): void
    {
        $guard = Auth::guard('web');
        (fn () => $this->queueRecallerCookie($user))->call($guard);
    }

    protected function stateKey(int $id): string
    {
        return "sign-in:{$id}";
    }

    protected function tokenKey(int $tokenId): string
    {
        return "sign-in-token:{$tokenId}";
    }

    protected function endedTokenKey(string $tokenHash): string
    {
        return "sign-in-ended-token:{$tokenHash}";
    }
}
