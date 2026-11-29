<?php

use App\Models\User;
use PragmaRX\Google2FA\Google2FA;

function enableTwoFactor($test, User $user): string
{
    $secret = $test->actingAs($user, 'sanctum')->postJson('/api/v1/me/two-factor', ['password' => 'password'])
        ->assertOk()->assertJsonStructure(['qr_svg', 'secret'])->json('secret');

    $codes = $test->actingAs($user, 'sanctum')->postJson('/api/v1/me/two-factor/confirm', [
        'code' => (new Google2FA)->getCurrentOtp($secret),
    ])->assertOk()->json('recovery_codes');

    expect($codes)->toHaveCount(8);
    app('auth')->forgetGuards();
    // A code can't be used twice; forget the one used to confirm so the test can sign in now.
    Cache::flush();

    return $secret;
}

it('needs the password to turn on two-factor', function () {
    $user = userWithRole(User::ROLE_STUDENT);

    $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/two-factor', ['password' => 'wrong'])
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
});

it('asks for the code after the password, then issues the token', function () {
    $user = userWithRole(User::ROLE_STUDENT);
    $secret = enableTwoFactor($this, $user);

    $step1 = $this->postJson('/api/v1/auth/token', ['email' => $user->email, 'password' => 'password', 'device_name' => 'A', 'platform' => 'ios'])
        ->assertOk()->assertJsonPath('two_factor', true)->assertJsonMissingPath('token');

    $this->postJson('/api/v1/auth/two-factor', ['challenge' => $step1->json('challenge'), 'code' => '000000'])
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');

    $this->postJson('/api/v1/auth/two-factor', [
        'challenge' => $step1->json('challenge'), 'code' => (new Google2FA)->getCurrentOtp($secret),
    ])->assertOk()->assertJsonStructure(['token', 'user']);
});

it('accepts a recovery code once', function () {
    $user = userWithRole(User::ROLE_STUDENT);
    enableTwoFactor($this, $user);
    $code = $user->fresh()->recoveryCodes()[0];

    $challenge = fn () => $this->postJson('/api/v1/auth/token', ['email' => $user->email, 'password' => 'password', 'device_name' => 'A', 'platform' => 'ios'])->json('challenge');

    $this->postJson('/api/v1/auth/two-factor', ['challenge' => $challenge(), 'recovery_code' => $code])->assertOk();
    $this->postJson('/api/v1/auth/two-factor', ['challenge' => $challenge(), 'recovery_code' => $code])->assertStatus(422);
});

it('rejects an expired or forged challenge', function () {
    $user = userWithRole(User::ROLE_STUDENT);
    enableTwoFactor($this, $user);

    $challenge = $this->postJson('/api/v1/auth/token', ['email' => $user->email, 'password' => 'password', 'device_name' => 'A', 'platform' => 'ios'])->json('challenge');

    $this->postJson('/api/v1/auth/two-factor', ['challenge' => 'forged', 'code' => '123456'])
        ->assertStatus(422)->assertJsonPath('error.code', 'challenge_invalid');

    $this->travel(6)->minutes();
    $this->postJson('/api/v1/auth/two-factor', ['challenge' => $challenge, 'code' => '123456'])
        ->assertStatus(422)->assertJsonPath('error.code', 'challenge_expired');
});

it('shares the secret with the admin panel', function () {
    $user = userWithRole(User::ROLE_ADMIN);
    $secret = enableTwoFactor($this, $user);

    expect($user->fresh()->getAppAuthenticationSecret())->toBe($secret);
});
