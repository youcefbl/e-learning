<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;

it('signs in the website with a session cookie', function () {
    $user = userWithRole(User::ROLE_STUDENT, ['email' => 'a@test.dz']);

    $this->withHeaders(spaHeaders())->postJson('/api/v1/auth/login', ['email' => 'a@test.dz', 'password' => 'password'])
        ->assertOk()->assertJsonPath('user.id', $user->id)->assertJsonMissingPath('token');

    $this->assertAuthenticatedAs($user, 'web');
    $this->withHeaders(spaHeaders())->getJson('/api/v1/me')->assertOk();
});

it('refuses cookie sign-in from a non-website client', function () {
    userWithRole(User::ROLE_STUDENT, ['email' => 'a@test.dz']);

    $this->postJson('/api/v1/auth/login', ['email' => 'a@test.dz', 'password' => 'password'])
        ->assertStatus(400)->assertJsonPath('error.code', 'session_unavailable');
});

it('registers a student and sends the verification email', function () {
    Notification::fake();

    $this->withHeaders(spaHeaders())->postJson('/api/v1/auth/register', [
        'name' => 'New Student', 'email' => 'New@Test.dz', 'password' => 'secret123', 'password_confirmation' => 'secret123', 'locale' => 'fr',
    ])->assertCreated()->assertJsonPath('user.email', 'new@test.dz')->assertJsonPath('user.email_verified', false);

    $user = User::query()->where('email', 'new@test.dz')->firstOrFail();
    expect($user->hasRole('student'))->toBeTrue();
    expect($user->locale)->toBe('fr');
    Notification::assertSentTo($user, VerifyEmail::class);
});

it('can register from the app and get a token', function () {
    $this->postJson('/api/v1/auth/register', [
        'name' => 'App Student', 'email' => 'app@test.dz', 'password' => 'secret123', 'password_confirmation' => 'secret123',
        'mode' => 'token', 'device_name' => 'iPhone', 'platform' => 'ios',
    ])->assertCreated()->assertJsonStructure(['token', 'user']);
});

it('blocks registration when it is closed in settings', function () {
    setting_set(['registration.open' => false]);

    $this->withHeaders(spaHeaders())->postJson('/api/v1/auth/register', [
        'name' => 'X', 'email' => 'x@test.dz', 'password' => 'secret123', 'password_confirmation' => 'secret123',
    ])->assertForbidden()->assertJsonPath('error.code', 'registration_closed');
});

it('verifies the email through the signed link', function () {
    $user = userWithRole(User::ROLE_STUDENT, ['email_verified_at' => null]);

    $url = URL::temporarySignedRoute('api.v1.auth.verify-email', now()->addHour(), [
        'id' => $user->id, 'hash' => sha1($user->email),
    ], absolute: false);

    $this->postJson($url)->assertOk()->assertJsonPath('verified', true);
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('rejects a tampered verification link', function () {
    $user = userWithRole(User::ROLE_STUDENT, ['email_verified_at' => null]);
    $url = URL::temporarySignedRoute('api.v1.auth.verify-email', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)], absolute: false);

    $this->postJson(str_replace("/{$user->id}/", '/999/', $url))->assertForbidden()->assertJsonPath('error.code', 'link_invalid');
});

it('sends a reset link that opens the app, and resets the password', function () {
    Notification::fake();
    $user = userWithRole(User::ROLE_STUDENT, ['email' => 'a@test.dz']);
    $user->createToken('old phone');

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'a@test.dz'])->assertStatus(202);
    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@test.dz'])->assertStatus(202);

    $token = null;
    Notification::assertSentTo($user, ResetPassword::class, function ($n) use (&$token, $user) {
        $token = $n->token;
        $mail = $n->toMail($user);

        return str_contains($mail->actionUrl, '/app/reset-password?token=');
    });

    $this->postJson('/api/v1/auth/reset-password', [
        'token' => $token, 'email' => 'a@test.dz', 'password' => 'newpass123', 'password_confirmation' => 'newpass123',
    ])->assertOk();

    expect(Hash::check('newpass123', $user->fresh()->password))->toBeTrue();
    expect($user->tokens()->count())->toBe(0);
});
