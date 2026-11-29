<?php

use Illuminate\Support\Facades\Cache;

it('reports the app healthy when the database and Redis answer', function () {
    $this->getJson('/health')->assertOk()->assertJsonPath('status', 'ok')
        ->assertJsonPath('checks.database', true)->assertJsonPath('checks.redis', true);
});

it('reports each background part separately on the full check', function () {
    Cache::forever('health.scheduler', now()->subMinutes(10)->timestamp);

    $response = $this->getJson('/health/full');

    $response->assertJsonStructure(['status', 'checks' => ['database', 'redis', 'cache', 'queue_workers', 'queue_wait', 'scheduler', 'storage', 'websockets']])
        ->assertJsonPath('checks.scheduler', false)
        ->assertStatus(503);

    Cache::forever('health.scheduler', now()->timestamp);
    expect($this->getJson('/health/full')->json('checks.scheduler'))->toBeTrue();
});
