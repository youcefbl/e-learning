<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\WaitTimeCalculator;

/**
 * Health checks, 200 when healthy, 503 otherwise.
 *
 * - `/health`: what the app needs to serve requests (database, Redis, cache). Docker and the
 *   deploy script use it, on the private readiness port (docker/prod/Caddyfile), to decide a rollout.
 * - `/health/full`: also the background parts, for an uptime monitor: queue workers running and
 *   not falling behind, scheduler heartbeat, file storage, WebSocket server.
 */
class HealthController extends Controller
{
    /** Queue wait (seconds) above which the queue counts as falling behind. */
    public const MAX_QUEUE_WAIT = 300;

    /** The scheduler writes a heartbeat every minute (routes/console.php). */
    public const MAX_SCHEDULER_SILENCE = 180;

    public function __invoke(): JsonResponse
    {
        return $this->respond($this->core());
    }

    public function full(): JsonResponse
    {
        return $this->respond($this->core() + [
            'queue_workers' => $this->check(fn () => count(app(MasterSupervisorRepository::class)->all()) > 0),
            'queue_wait' => $this->check(fn () => collect(app(WaitTimeCalculator::class)->calculate())->max() <= self::MAX_QUEUE_WAIT),
            'scheduler' => $this->check(fn () => now()->timestamp - (int) Cache::get('health.scheduler', 0) <= self::MAX_SCHEDULER_SILENCE),
            // Written at most once a minute, so frequent monitoring doesn't fill the bucket's request quota.
            'storage' => Cache::remember('health.storage', 60, fn () => $this->check(fn () => Storage::disk('media')->put('health/probe.txt', (string) now()->timestamp))),
            'websockets' => $this->check(function () {
                $host = config('broadcasting.connections.reverb.options.host');
                $port = (int) config('broadcasting.connections.reverb.options.port', 8080);
                $socket = @fsockopen($host, $port, $code, $message, 2);
                if ($socket) {
                    fclose($socket);
                }

                return (bool) $socket;
            }),
        ]);
    }

    /** @return array<string, bool> */
    protected function core(): array
    {
        return [
            'database' => $this->check(fn () => DB::select('select 1')),
            'redis' => $this->check(fn () => Redis::connection()->ping()),
            'cache' => $this->check(fn () => Cache::put('health', 1, 10)),
        ];
    }

    /** @param  array<string, bool>  $checks */
    protected function respond(array $checks): JsonResponse
    {
        $ok = ! in_array(false, $checks, true);

        return response()->json(['status' => $ok ? 'ok' : 'degraded', 'checks' => $checks], $ok ? 200 : 503)
            ->header('Cache-Control', 'no-store');
    }

    protected function check(callable $probe): bool
    {
        try {
            return $probe() !== false;
        } catch (\Throwable) {
            return false;
        }
    }
}
