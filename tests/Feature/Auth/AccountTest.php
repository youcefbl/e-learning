<?php

use App\Models\User;

it('updates profile fields and language', function () {
    $user = userWithRole(User::ROLE_STUDENT);

    $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me', ['name' => 'Nouveau', 'locale' => 'fr', 'timezone' => 'Europe/Paris', 'phone' => '0550123456'])
        ->assertOk()->assertJsonPath('name', 'Nouveau')->assertJsonPath('locale', 'fr')->assertJsonPath('timezone', 'Europe/Paris');
});

it('asks to confirm a changed email again', function () {
    Notification::fake();
    $user = userWithRole(User::ROLE_STUDENT);

    $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me', ['email' => 'changed@test.dz'])
        ->assertOk()->assertJsonPath('email_verified', false);
});

it('changes the password with the current one', function () {
    $user = userWithRole(User::ROLE_STUDENT);

    $this->actingAs($user, 'sanctum')->putJson('/api/v1/me/password', ['current_password' => 'wrong', 'password' => 'newpass123', 'password_confirmation' => 'newpass123'])
        ->assertStatus(422);
    $this->actingAs($user, 'sanctum')->putJson('/api/v1/me/password', ['current_password' => 'password', 'password' => 'newpass123', 'password_confirmation' => 'newpass123'])
        ->assertNoContent();
});

it('answers in the language the app asks for', function () {
    $this->getJson('/api/v1/me', ['Accept-Language' => 'fr-FR,fr;q=0.9'])
        ->assertUnauthorized()->assertHeader('Content-Language', 'fr');
    $this->getJson('/api/v1/me', ['Accept-Language' => 'de'])->assertHeader('Content-Language', 'ar');
});

it('uses the signed-in user\'s language over the header', function () {
    $user = userWithRole(User::ROLE_STUDENT, ['locale' => 'en']);

    $this->actingAs($user, 'sanctum')->getJson('/api/v1/me', ['Accept-Language' => 'fr'])->assertHeader('Content-Language', 'en');
});

it('returns 404 in the error shape', function () {
    $this->getJson('/api/v1/nothing-here')->assertNotFound()->assertJsonPath('error.code', 'not_found');
});

it('serves app config without sign-in', function () {
    $this->getJson('/api/v1/app-config')->assertOk()
        ->assertJsonPath('default_locale', 'ar')
        ->assertJsonPath('registration_open', true)
        ->assertJsonStructure(['locales' => [['code', 'name', 'dir']], 'mobile' => ['min_version'], 'realtime' => ['key', 'host', 'port', 'scheme']]);
});

it('allows the Capacitor origins through CORS', function (string $origin) {
    $this->call('OPTIONS', '/api/v1/app-config', server: [
        'HTTP_ORIGIN' => $origin, 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
    ])->assertHeader('Access-Control-Allow-Origin', $origin);
})->with(['capacitor://localhost', 'https://localhost']);

it('does not allow unknown origins', function () {
    $response = $this->call('OPTIONS', '/api/v1/app-config', server: [
        'HTTP_ORIGIN' => 'https://evil.example', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
    ]);
    expect($response->headers->get('Access-Control-Allow-Origin'))->not->toBe('https://evil.example');
});

it('serves the SPA shell for any /app path', function () {
    $this->get('/app/courses/12')->assertOk()->assertSee('id="root"', false)->assertHeader('Cache-Control', 'no-store, private');
});

it('reports health', function () {
    $this->getJson('/health')->assertOk()->assertJsonPath('status', 'ok');
});
