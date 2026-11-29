<?php

use App\Events\SignInEnded;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\RelationManagers\SignInsRelationManager;
use App\Models\SignIn;
use App\Models\User;
use App\Notifications\NewDeviceSignIn;
use App\Services\Auth\SignIns;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

/*
| Security plan S1 (decision 59): students have one sign-in at a time and at most 2 new
| devices per 30 days. Each "device" sends its own X-Device-Id; website sessions carry their
| own session cookie, and guards are reset between requests so nothing leaks across devices.
*/

function deviceId(string $name): array
{
    return ['X-Device-Id' => str_pad($name, 24, '0')];
}

/** A fresh client: no headers or session cookie left from the previous "device". */
function freshClient()
{
    app('auth')->forgetGuards();
    // The test app keeps one session store between requests (production starts each request clean).
    app('session')->driver()->flush();

    return test()->flushHeaders()->withCookie(config('session.cookie'), '');
}

function appSignIn(User $user, string $device, int $status = 200): ?string
{
    $response = freshClient()->withHeaders(deviceId($device))->postJson('/api/v1/auth/token', [
        'email' => $user->email, 'password' => 'password', 'device_name' => $device, 'platform' => 'android',
    ])->assertStatus($status);

    return $response->json('token');
}

/** Signs in on the website; returns the session id that stands for that browser. */
function webSignIn(User $user, string $device, bool $remember = false): string
{
    freshClient()->withHeaders(spaHeaders() + deviceId($device))
        ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password', 'remember' => $remember])
        ->assertOk();

    return app('session')->getId();
}

function asBrowser(string $sessionId, string $device)
{
    return freshClient()->withCredentials()->withCookie(config('session.cookie'), $sessionId)->withHeaders(spaHeaders() + deviceId($device));
}

function asApp(string $token)
{
    return freshClient()->withToken($token);
}

beforeEach(function () {
    // These tests sign in more often than the 5-a-minute sign-in limit allows.
    $this->withoutMiddleware(ThrottleRequests::class);
    Notification::fake();
    Event::fake([SignInEnded::class]);
});

it('signs the old app out when a student signs in on another device', function () {
    $student = userWithRole(User::ROLE_STUDENT);
    $a = appSignIn($student, 'phone-a');
    $b = appSignIn($student, 'phone-b');

    asApp($a)->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('error.code', 'signed_in_elsewhere');
    asApp($b)->getJson('/api/v1/me')->assertOk();
    asApp($a)->getJson('/api/v1/auth/session')->assertOk()
        ->assertJsonPath('user', null)->assertJsonPath('signed_out.code', 'signed_in_elsewhere');

    expect($student->signIns()->active()->count())->toBe(1);
    expect($student->signIns()->where('name', 'phone-a')->value('end_reason'))->toBe(SignIn::REPLACED);
    Event::assertDispatched(SignInEnded::class, fn ($e) => $e->userId === $student->id && $e->reason === SignIn::REPLACED);
});

it('signs the old website session out too', function () {
    $student = userWithRole(User::ROLE_STUDENT);
    $session = webSignIn($student, 'laptop');
    asBrowser($session, 'laptop')->getJson('/api/v1/me')->assertOk();

    appSignIn($student, 'phone');

    asBrowser($session, 'laptop')->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('error.code', 'signed_in_elsewhere');
    // The session is gone: the next check just says "not signed in".
    asBrowser($session, 'laptop')->getJson('/api/v1/auth/session')->assertOk()->assertJsonPath('user', null);
});

it('tells the website why it was signed out when it checks its session', function () {
    $student = userWithRole(User::ROLE_STUDENT);
    $session = webSignIn($student, 'laptop');
    appSignIn($student, 'phone');

    asBrowser($session, 'laptop')->getJson('/api/v1/auth/session')->assertOk()
        ->assertJsonPath('user', null)->assertJsonPath('signed_out.code', 'signed_in_elsewhere');
});

it('stops a remembered browser from signing itself back in after it was replaced', function () {
    $student = userWithRole(User::ROLE_STUDENT);
    webSignIn($student, 'laptop', remember: true);
    $rememberToken = $student->fresh()->getRememberToken();

    appSignIn($student, 'phone');

    expect($student->fresh()->getRememberToken())->not->toBe($rememberToken);
});

it('keeps teachers and staff signed in on several devices', function (string $role) {
    $user = userWithRole($role);
    $a = appSignIn($user, 'phone');
    $b = appSignIn($user, 'laptop');
    $c = appSignIn($user, 'tablet');

    foreach ([$a, $b, $c] as $token) {
        asApp($token)->getJson('/api/v1/me')->assertOk();
    }
})->with([User::ROLE_TEACHER, User::ROLE_STAFF, User::ROLE_ADMIN]);

it('refuses a third new device in 30 days until the office resets the limit', function () {
    $student = userWithRole(User::ROLE_STUDENT);
    appSignIn($student, 'phone');
    appSignIn($student, 'laptop');

    appSignIn($student, 'friend', 403);
    expect(freshClient()->withHeaders(deviceId('friend'))->postJson('/api/v1/auth/token', [
        'email' => $student->email, 'password' => 'password', 'device_name' => 'x', 'platform' => 'ios',
    ])->json('error.code'))->toBe('device_limit');

    // Known devices still work.
    expect(appSignIn($student, 'phone'))->toBeString();

    $this->travel(1)->minute();
    $student->forceFill(['devices_reset_at' => now()])->save();
    expect(appSignIn($student, 'friend'))->toBeString();
});

it('counts a device again once its first use is older than 30 days', function () {
    $student = userWithRole(User::ROLE_STUDENT);
    $this->travel(-40)->days();
    appSignIn($student, 'old-phone');
    appSignIn($student, 'old-laptop');
    $this->travelBack();

    appSignIn($student, 'new-phone');
    appSignIn($student, 'new-laptop');
    appSignIn($student, 'third', 403);
});

it('refuses the device before asking for the two-factor code', function () {
    $student = userWithRole(User::ROLE_STUDENT);
    appSignIn($student, 'phone');
    appSignIn($student, 'laptop');
    $student->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();

    appSignIn($student, 'friend', 403);
});

it('counts a missing device id as a new device each time', function () {
    $student = userWithRole(User::ROLE_STUDENT);
    foreach ([200, 200, 403] as $status) {
        freshClient()->postJson('/api/v1/auth/token', ['email' => $student->email, 'password' => 'password', 'device_name' => 'x', 'platform' => 'ios'])
            ->assertStatus($status);
    }
});

it('uses the limit from the settings', function () {
    setting_set(['security.new_devices_per_30_days' => 0]);
    $student = userWithRole(User::ROLE_STUDENT);
    foreach (['a', 'b', 'c', 'd'] as $device) {
        appSignIn($student, $device);
    }

    setting_set(['security.one_sign_in' => false]);
    $e = appSignIn($student, 'e');
    $f = appSignIn($student, 'f');
    asApp($e)->getJson('/api/v1/me')->assertOk();
    asApp($f)->getJson('/api/v1/me')->assertOk();
});

it('alerts the owner when a new device signs in, not for a known one', function () {
    $student = userWithRole(User::ROLE_STUDENT);
    appSignIn($student, 'phone');
    Notification::assertNothingSentTo($student, NewDeviceSignIn::class);

    appSignIn($student, 'laptop');
    Notification::assertSentToTimes($student, NewDeviceSignIn::class, 1);

    appSignIn($student, 'phone');
    Notification::assertSentToTimes($student, NewDeviceSignIn::class, 1);
});

it('signs out everywhere from the "This wasn\'t me" link', function () {
    $student = userWithRole(User::ROLE_STUDENT);
    $a = appSignIn($student, 'phone');
    $signIn = $student->signIns()->firstOrFail();
    $url = URL::temporarySignedRoute('security.not-me', now()->addDays(7), ['signIn' => $signIn->id]);

    freshClient();
    $this->get($url)->assertOk()->assertSee(e(__('Secure your account')), false);
    $this->get(str_replace('signature=', 'signature=x', $url))->assertForbidden();

    $this->post($url)->assertOk()->assertSee(e(__('Your account is signed out everywhere')), false);

    expect($student->signIns()->active()->count())->toBe(0);
    asApp($a)->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('error.code', 'signed_out_everywhere');
    Notification::assertSentTo($student, ResetPassword::class);
});

it('lists web and app sign-ins and signs the others out', function () {
    $teacher = userWithRole(User::ROLE_TEACHER);
    $session = webSignIn($teacher, 'laptop');
    $a = appSignIn($teacher, 'phone');
    appSignIn($teacher, 'tablet');

    $list = asApp($a)->getJson('/api/v1/auth/devices')->assertOk()->assertJsonPath('one_sign_in', false)->json('data');
    expect(collect($list)->pluck('kind')->sort()->values()->all())->toBe(['app', 'app', 'web']);
    expect(collect($list)->firstWhere('current', true)['name'])->toBe('phone');

    asApp($a)->postJson('/api/v1/auth/devices/sign-out-others')->assertOk()->assertJsonPath('signed_out', 2);
    asApp($a)->getJson('/api/v1/me')->assertOk();
    asBrowser($session, 'laptop')->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('error.code', 'signed_out');
});

it('shows a student how many new devices they used', function () {
    $student = userWithRole(User::ROLE_STUDENT);
    $token = appSignIn($student, 'phone');

    asApp($token)->getJson('/api/v1/auth/devices')->assertOk()
        ->assertJsonPath('one_sign_in', true)
        ->assertJsonPath('device_limit', ['used' => 1, 'max' => 2]);
});

it('signs a disabled account out everywhere at once', function () {
    $student = userWithRole(User::ROLE_STUDENT);
    appSignIn($student, 'phone');

    $student->update(['is_active' => false]);

    expect($student->signIns()->active()->count())->toBe(0);
    expect($student->tokens()->count())->toBe(0);
});

it('signs other devices out after a password change', function () {
    $teacher = userWithRole(User::ROLE_TEACHER);
    $a = appSignIn($teacher, 'phone');
    $b = appSignIn($teacher, 'laptop');

    asApp($a)->putJson('/api/v1/me/password', ['current_password' => 'password', 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1'])
        ->assertNoContent();

    asApp($a)->getJson('/api/v1/me')->assertOk();
    asApp($b)->getJson('/api/v1/me')->assertUnauthorized();
});

it('ends website sign-ins whose session expired, but not remembered ones', function () {
    $student = userWithRole(User::ROLE_TEACHER);
    webSignIn($student, 'laptop');
    webSignIn($student, 'desktop', remember: true);
    SignIn::query()->update(['last_seen_at' => now()->subHours(5)]);

    $this->artisan('taalim:expire-sign-ins')->assertSuccessful();

    expect($student->signIns()->active()->pluck('remember')->all())->toBe([true]);
});

it('records sign-ins of sessions from before this change without signing anyone out', function () {
    $student = userWithRole(User::ROLE_STUDENT);
    $old = appSignIn($student, 'phone');
    $legacy = $student->createToken('old app')->plainTextToken;

    asApp($legacy)->getJson('/api/v1/me')->assertOk();
    asApp($old)->getJson('/api/v1/me')->assertOk();
    expect($student->signIns()->active()->count())->toBe(2);
});

it('lets the office see sign-ins, sign a user out everywhere and reset the device limit', function () {
    $student = userWithRole(User::ROLE_STUDENT);
    $token = appSignIn($student, 'phone');
    appSignIn($student, 'laptop');
    $this->travel(1)->minute();
    freshClient();
    $this->actingAs(userWithRole(User::ROLE_ADMIN));

    Livewire::test(SignInsRelationManager::class, ['ownerRecord' => $student, 'pageClass' => EditUser::class])
        ->assertCanSeeTableRecords($student->signIns)
        ->callTableAction('resetDevices')
        ->callTableAction('signOutEverywhere');

    expect($student->fresh()->devices_reset_at)->not->toBeNull();
    expect(app(SignIns::class)->newDevicesCount($student->fresh()))->toBe(0);
    expect($student->signIns()->active()->count())->toBe(0);
});

it('hides sign-ins from office staff without user management', function () {
    $student = userWithRole(User::ROLE_STUDENT);
    expect(SignInsRelationManager::canViewForRecord($student, EditUser::class))->toBeFalse();
    $this->actingAs(userWithRole(User::ROLE_STAFF));
    expect(SignInsRelationManager::canViewForRecord($student, EditUser::class))->toBeFalse();
});
