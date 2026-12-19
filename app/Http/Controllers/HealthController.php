<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Readiness probe (GET /health) verifying SQL Server (sqlsrv) connectivity & Cache round-trip latency.
 */
final class HealthController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $requestId = (string) $request->attributes->get('request_id', '');
        $checks = [];
        $dbHealthy = false;
        $cacheHealthy = false;

        // 1. SQL Server / DB probe
        $dbStart = hrtime(true);
        try {
            $rows = DB::select('SELECT 1 AS ok');
            $dbLatencyMs = round((hrtime(true) - $dbStart) / 1_000_000, 2);
            $dbHealthy = isset($rows[0]) && (int) ($rows[0]->ok ?? 0) === 1;
            $checks['database'] = [
                'driver'     => DB::getDriverName(),
                'status'     => $dbHealthy ? ($dbLatencyMs > 250.0 ? 'slow' : 'up') : 'down',
                'latency_ms' => $dbLatencyMs,
            ];
        } catch (Throwable $e) {
            $dbLatencyMs = round((hrtime(true) - $dbStart) / 1_000_000, 2);
            Log::error('health.database_failed', ['request_id' => $requestId, 'error' => $e->getMessage()]);
            $checks['database'] = [
                'driver'     => config('database.default'),
                'status'     => 'down',
                'latency_ms' => $dbLatencyMs,
            ];
        }

        // 2. Cache probe
        $cacheStart = hrtime(true);
        $store = (string) config('cache.default');
        try {
            $key = 'health:probe:' . bin2hex(random_bytes(4));
            Cache::put($key, 'ok', 10);
            $val = Cache::get($key);
            Cache::forget($key);
            $cacheLatencyMs = round((hrtime(true) - $cacheStart) / 1_000_000, 2);
            $cacheHealthy = ($val === 'ok');
            $checks['cache'] = [
                'store'      => $store,
                'status'     => $cacheHealthy ? ($cacheLatencyMs > 50.0 ? 'slow' : 'up') : 'degraded',
                'latency_ms' => $cacheLatencyMs,
            ];
        } catch (Throwable $e) {
            Log::warning('health.cache_failed', ['request_id' => $requestId, 'error' => $e->getMessage()]);
            $checks['cache'] = [
                'store'      => $store,
                'status'     => 'degraded',
                'latency_ms' => round((hrtime(true) - $cacheStart) / 1_000_000, 2),
            ];
        }

        $overall = !$dbHealthy ? 'unhealthy' : ($cacheHealthy ? 'ready' : 'degraded');

        return response()->json([
            'status'      => $overall,
            'platform'    => 'Artlink',
            'php_version' => PHP_VERSION,
            'request_id'  => $requestId,
            'timestamp'   => now()->toIso8601String(),
            'checks'      => $checks,
        ], $dbHealthy ? 200 : 503, [
            'Cache-Control' => 'no-store',
        ]);
    }
}
