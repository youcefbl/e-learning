<?php

use App\Models\User;
use App\Services\Messaging\Messaging;
use Illuminate\Support\Str;

/*
 * With the back-office 2FA rule on, admin and office staff without two-step verification can
 * sign in and set it up, but reach nothing else: no API data, no real-time channel.
 */

beforeEach(function () {
    config(['taalim.require_back_office_2fa' => true]);
    $student = userWithRole(User::ROLE_STUDENT);
    $this->support = app(Messaging::class)->supportFor($student);
    app(Messaging::class)->send($student, $this->support, (string) Str::uuid(), 'Bonjour');
});

it('keeps an admin without two-step verification out of student messages, by cookie or token', function () {
    $admin = userWithRole(User::ROLE_ADMIN);

    $this->actingAs($admin, 'sanctum')->getJson("/api/v1/conversations/{$this->support->id}/messages")
        ->assertForbidden()->assertJsonPath('error.code', 'two_factor_setup_required');
    $this->actingAs($admin, 'sanctum')->getJson('/api/v1/conversations?tab=support')->assertForbidden();
    // Still allowed: reading the account and setting up two-step verification.
    $this->actingAs($admin, 'sanctum')->getJson('/api/v1/me')->assertOk();
    $this->actingAs($admin, 'sanctum')->postJson('/api/v1/me/two-factor', ['password' => 'password'])->assertOk();

    // A bearer token issued before the rule changes nothing.
    $token = $admin->createToken('old phone')->plainTextToken;
    app('auth')->forgetGuards();
    $this->withToken($token)->getJson("/api/v1/conversations/{$this->support->id}/messages")->assertForbidden();
});

it('refuses real-time channels until two-step verification is set up', function () {
    $staff = userWithRole(User::ROLE_STAFF);

    $this->actingAs($staff, 'sanctum')->postJson('/api/v1/broadcasting/auth', ['socket_id' => '1.2', 'channel_name' => 'private-support.inbox'])
        ->assertForbidden();
});

it('lets the same admin in once two-step verification is confirmed', function () {
    $admin = userWithRole(User::ROLE_ADMIN);
    $admin->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('x')])->save();

    $this->actingAs($admin, 'sanctum')->getJson("/api/v1/conversations/{$this->support->id}/messages")->assertOk();
});

it('does not apply to teachers and students, or when the rule is off', function () {
    $this->actingAs(userWithRole(User::ROLE_TEACHER), 'sanctum')->getJson('/api/v1/home')->assertOk();
    config(['taalim.require_back_office_2fa' => false]);
    $this->actingAs(userWithRole(User::ROLE_ADMIN), 'sanctum')->getJson("/api/v1/conversations/{$this->support->id}/messages")->assertOk();
});
