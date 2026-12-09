<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $dbCheck = $this->checkDatabase();
        $redisCheck = $this->checkRedis();

        $healthy = $dbCheck['ok'] && $redisCheck['ok'];
        $statusCode = $healthy ? 200 : 503;

        return response()->json([
            'status' => $healthy ? 'ok' : 'error',
            'timestamp' => now()->toIso8601String(),
            'checks' => [
                'database' => $dbCheck,
                'redis' => $redisCheck,
            ],
        ], $statusCode);
    }

    /**
     * @return array{ok: bool, driver: string, latency_ms: float, error?: string}
     */
    private function checkDatabase(): array
    {
        $startedAt = microtime(true);
        $driver = (string) config('database.default', 'unknown');

        try {
            DB::select('SELECT 1');

            return [
                'ok' => true,
                'driver' => $driver,
                'latency_ms' => round((microtime(true) - $startedAt) * 1000, 2),
            ];
        } catch (Throwable) {
            return [
                'ok' => false,
                'driver' => $driver,
                'latency_ms' => round((microtime(true) - $startedAt) * 1000, 2),
                'error' => 'Database connection failed.',
            ];
        }
    }

    /**
     * @return array{ok: bool, status: string, latency_ms: float, error?: string}
     */
    private function checkRedis(): array
    {
        $usesRedis = config('cache.default') === 'redis'
            || config('queue.default') === 'redis';

        if (! $usesRedis) {
            return [
                'ok' => true,
                'status' => 'skipped',
                'latency_ms' => 0.0,
            ];
        }

        $startedAt = microtime(true);

        try {
            Redis::connection()->ping();

            return [
                'ok' => true,
                'status' => 'ok',
                'latency_ms' => round((microtime(true) - $startedAt) * 1000, 2),
            ];
        } catch (Throwable) {
            return [
                'ok' => false,
                'status' => 'error',
                'latency_ms' => round((microtime(true) - $startedAt) * 1000, 2),
                'error' => 'Redis connection failed.',
            ];
        }
    }
}
