<?php

use App\Models\SignIn;
use App\Models\User;

it('issues a token and records the device', function () {
    $user = userWithRole(User::ROLE_STUDENT, ['email' => 'a@test.dz']);

    $response = $this->postJson('/api/v1/auth/token', [
        'email' => 'A@test.dz', 'password' => 'password', 'device_name' => 'Pixel 8', 'platform' => 'android', 'app_version' => '1.0.0',
    ])->assertOk()->assertJsonPath('two_factor', false)->assertJsonPath('user.id', $user->id);

    $token = $response->json('token');
    expect($token)->toBeString();
    expect(SignIn::query()->active()->where('user_id', $user->id)->where('kind', 'app')->where('platform', 'android')->exists())->toBeTrue();

    $this->withToken($token)->getJson('/api/v1/me')
        ->assertOk()->assertJsonPath('email', 'a@test.dz')->assertJsonPath('roles', ['student'])->assertJsonPath('permissions', ['learn']);
});

it('rejects a wrong password with the standard error shape', function () {
    userWithRole(User::ROLE_STUDENT, ['email' => 'a@test.dz']);

    $this->postJson('/api/v1/auth/token', ['email' => 'a@test.dz', 'password' => 'nope', 'device_name' => 'x', 'platform' => 'ios'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure(['error' => ['code', 'message', 'fields' => ['email']]]);
});

it('refuses disabled accounts at sign-in and on later requests', function () {
    $user = userWithRole(User::ROLE_STUDENT, ['email' => 'a@test.dz']);
    $token = $user->createToken('x')->plainTextToken;

    $user->update(['is_active' => false]);

    $this->postJson('/api/v1/auth/token', ['email' => 'a@test.dz', 'password' => 'password', 'device_name' => 'x', 'platform' => 'ios'])
        ->assertForbidden()->assertJsonPath('error.code', 'account_disabled');

    $this->withToken($token)->getJson('/api/v1/me')->assertForbidden()->assertJsonPath('error.code', 'account_disabled');
    expect($user->tokens()->count())->toBe(0);
});

it('logs out by revoking only the current token', function () {
    // A teacher: students have one sign-in at a time (SignInTest).
    $user = userWithRole(User::ROLE_TEACHER);
    $a = $this->postJson('/api/v1/auth/token', ['email' => $user->email, 'password' => 'password', 'device_name' => 'A', 'platform' => 'ios'])->json('token');
    $b = $this->postJson('/api/v1/auth/token', ['email' => $user->email, 'password' => 'password', 'device_name' => 'B', 'platform' => 'android'])->json('token');

    $this->withToken($a)->postJson('/api/v1/auth/logout')->assertNoContent();
    app('auth')->forgetGuards();

    $this->withToken($a)->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
    app('auth')->forgetGuards();
    $this->withToken($b)->getJson('/api/v1/me')->assertOk();
    expect($user->signIns()->active()->count())->toBe(1);
});

it('lists devices, saves a push token and signs a device out', function () {
    $user = userWithRole(User::ROLE_TEACHER);
    $a = $this->postJson('/api/v1/auth/token', ['email' => $user->email, 'password' => 'password', 'device_name' => 'A', 'platform' => 'ios'])->json('token');
    $this->postJson('/api/v1/auth/token', ['email' => $user->email, 'password' => 'password', 'device_name' => 'B', 'platform' => 'android']);

    $this->withToken($a)->putJson('/api/v1/auth/devices/current', ['push_token' => 'fcm-123', 'app_version' => '1.2.0'])->assertOk();
    expect($user->signIns()->where('name', 'A')->value('push_token'))->toBe('fcm-123');

    $list = $this->withToken($a)->getJson('/api/v1/auth/devices')->assertOk()->json('data');
    expect($list)->toHaveCount(2);
    expect(collect($list)->firstWhere('name', 'A')['current'])->toBeTrue();
    expect(collect($list)->firstWhere('name', 'A'))->not->toHaveKey('push_token');

    $other = collect($list)->firstWhere('name', 'B')['id'];
    $this->withToken($a)->deleteJson("/api/v1/auth/devices/{$other}")->assertNoContent();
    expect($user->tokens()->count())->toBe(1);
});

it('does not let a user remove another user\'s device', function () {
    $owner = userWithRole(User::ROLE_STUDENT);
    $this->postJson('/api/v1/auth/token', ['email' => $owner->email, 'password' => 'password', 'device_name' => 'A', 'platform' => 'ios']);
    $device = $owner->signIns()->first();

    $intruder = userWithRole(User::ROLE_STUDENT);
    $this->actingAs($intruder, 'sanctum')->deleteJson("/api/v1/auth/devices/{$device->id}")->assertNotFound();
    expect($device->fresh()->isActive())->toBeTrue();
});

it('throttles repeated sign-in attempts', function () {
    userWithRole(User::ROLE_STUDENT, ['email' => 'a@test.dz']);

    foreach (range(1, 5) as $i) {
        $this->postJson('/api/v1/auth/token', ['email' => 'a@test.dz', 'password' => 'bad', 'device_name' => 'x', 'platform' => 'ios'])->assertStatus(422);
    }

    $this->postJson('/api/v1/auth/token', ['email' => 'a@test.dz', 'password' => 'bad', 'device_name' => 'x', 'platform' => 'ios'])
        ->assertStatus(429)->assertJsonPath('error.code', 'too_many_requests');
});
