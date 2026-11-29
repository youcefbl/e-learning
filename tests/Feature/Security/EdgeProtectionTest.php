<?php

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

/*
| Security plan S4: Cloudflare Turnstile, throwaway emails, trusted proxies (real visitor IP)
| and the student app's content security policy.
*/

function registration(array $extra = []): array
{
    return array_merge(['name' => 'New Student', 'email' => 'new@test.dz', 'password' => 'secret123', 'password_confirmation' => 'secret123'], $extra);
}

it('asks for the Turnstile check on sign-up and forgotten password once the keys are set', function () {
    config(['services.turnstile.site_key' => 'site-key', 'services.turnstile.secret_key' => 'secret']);
    Http::fake(['challenges.cloudflare.com/*' => Http::sequence()
        ->push(['success' => false])
        ->push(['success' => true, 'action' => 'register'])
        ->push(['success' => true, 'action' => 'register']), // wrong action for forgot-password
    ]);

    $this->getJson('/api/v1/app-config')->assertJsonPath('turnstile_site_key', 'site-key');

    $this->withHeaders(spaHeaders())->postJson('/api/v1/auth/register', registration())
        ->assertStatus(422)->assertJsonValidationErrors('turnstile_token', 'error.fields');
    $this->withHeaders(spaHeaders())->postJson('/api/v1/auth/register', registration(['turnstile_token' => 'bad']))
        ->assertStatus(422);
    $this->withHeaders(spaHeaders())->postJson('/api/v1/auth/register', registration(['turnstile_token' => 'good']))
        ->assertCreated();

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'new@test.dz', 'turnstile_token' => 'reused'])->assertStatus(422);
    Http::assertSent(fn ($r) => $r['secret'] === 'secret' && $r['response'] === 'good');
});

it('lets people through when Cloudflare cannot be reached', function () {
    config(['services.turnstile.site_key' => 'site-key', 'services.turnstile.secret_key' => 'secret']);
    Http::fake(['challenges.cloudflare.com/*' => Http::response('', 503)]);

    $this->withHeaders(spaHeaders())->postJson('/api/v1/auth/register', registration(['turnstile_token' => 'any']))->assertCreated();
});

it('has no bot check while the keys are empty', function () {
    $this->getJson('/api/v1/app-config')->assertJsonPath('turnstile_site_key', null);
    $this->withHeaders(spaHeaders())->postJson('/api/v1/auth/register', registration())->assertCreated();
});

it('refuses throwaway email services', function (string $email) {
    $this->withHeaders(spaHeaders())->postJson('/api/v1/auth/register', registration(['email' => $email]))
        ->assertStatus(422)->assertJsonValidationErrors('email', 'error.fields');
})->with(['a@yopmail.com', 'a@mohmal.com', 'a@sub.mailinator.com']);

it('ignores X-Forwarded-For unless the proxy is trusted', function () {
    Route::get('/test-ip', fn () => request()->ip());

    TrustProxies::at([]);
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->withHeader('X-Forwarded-For', '1.2.3.4')->get('/test-ip')->assertSee('203.0.113.9');

    TrustProxies::at(['203.0.113.0/24']);
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->withHeader('X-Forwarded-For', '1.2.3.4')->get('/test-ip')->assertSee('1.2.3.4');
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->withHeader('X-Forwarded-For', '1.2.3.4')->get('/test-ip')->assertSee('198.51.100.7');

    TrustProxies::at([]);
});

it('sends a content security policy with a nonce on the student app', function (string $mode, string $header) {
    config(['taalim.csp_mode' => $mode]);

    $response = $this->get('/app/login')->assertOk();
    $policy = $response->headers->get($header);

    expect($policy)->toContain("default-src 'self'")->toContain("object-src 'none'")->toContain('https://challenges.cloudflare.com');
    preg_match("/'nonce-([^']+)'/", $policy, $m);
    expect($m[1] ?? '')->not->toBe('')
        ->and($response->getContent())->toContain('nonce="'.$m[1].'"');
})->with([['enforce', 'Content-Security-Policy'], ['report', 'Content-Security-Policy-Report-Only']]);

it('leaves the policy off for other pages and when switched off', function () {
    config(['taalim.csp_mode' => 'enforce']);
    expect($this->get('/')->headers->has('Content-Security-Policy'))->toBeFalse();

    config(['taalim.csp_mode' => 'off']);
    expect($this->get('/app/login')->headers->has('Content-Security-Policy'))->toBeFalse();
});

it('logs policy violations without the query string', function () {
    Log::spy();

    $this->call('POST', '/csp-report', [], [], [], ['CONTENT_TYPE' => 'application/csp-report'], json_encode(['csp-report' => [
        'document-uri' => 'https://taalim.test/app/lessons/1?x=1', 'violated-directive' => 'script-src', 'blocked-uri' => 'https://evil.test/a.js?token=secret',
    ]]))->assertNoContent();

    Log::shouldHaveReceived('warning')->withArgs(fn ($msg, $ctx) => $msg === 'csp-violation' && $ctx['blocked'] === 'https://evil.test/a.js' && $ctx['page'] === 'https://taalim.test/app/lessons/1');
});
