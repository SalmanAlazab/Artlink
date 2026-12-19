<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Request-scoped performance telemetry collector measuring repository, service,
 * and cache (hit/miss) durations correlated with X-Request-ID.
 */
final class RequestTelemetry
{
    private float $startedAtNs;
    private string $requestId = '';

    /** @var array<string, float> */
    private array $layersMs = [
        'repository' => 0.0,
        'service'    => 0.0,
        'cache'      => 0.0,
    ];

    private int $cacheHits = 0;
    private int $cacheMisses = 0;

    public function __construct()
    {
        $this->startedAtNs = (float) hrtime(true);
    }

    public function reset(string $requestId): void
    {
        $this->startedAtNs = (float) hrtime(true);
        $this->requestId = $requestId;
        $this->layersMs = ['repository' => 0.0, 'service' => 0.0, 'cache' => 0.0];
        $this->cacheHits = 0;
        $this->cacheMisses = 0;
    }

    /**
     * Measure an operation inside a specific architectural layer ('repository' | 'service' | 'cache').
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function measure(string $layer, callable $callback): mixed
    {
        $start = hrtime(true);
        try {
            return $callback();
        } finally {
            $elapsedMs = (hrtime(true) - $start) / 1_000_000;
            $this->layersMs[$layer] = ($this->layersMs[$layer] ?? 0.0) + $elapsedMs;
        }
    }

    public function recordCacheHit(float $elapsedMs): void
    {
        $this->cacheHits++;
        $this->layersMs['cache'] += $elapsedMs;
    }

    public function recordCacheMiss(float $elapsedMs): void
    {
        $this->cacheMisses++;
        $this->layersMs['cache'] += $elapsedMs;
    }

    /** @return array<string, mixed> */
    public function summary(): array
    {
        $totalMs = (hrtime(true) - $this->startedAtNs) / 1_000_000;
        $cacheTotal = $this->cacheHits + $this->cacheMisses;

        return [
            'request_id'      => $this->requestId,
            'total_ms'        => round($totalMs, 2),
            'repository_ms'   => round($this->layersMs['repository'] ?? 0.0, 2),
            'service_ms'      => round($this->layersMs['service'] ?? 0.0, 2),
            'cache_ms'        => round($this->layersMs['cache'] ?? 0.0, 2),
            'cache_hits'      => $this->cacheHits,
            'cache_misses'    => $this->cacheMisses,
            'cache_hit_ratio' => $cacheTotal > 0 ? round($this->cacheHits / $cacheTotal, 3) : null,
        ];
    }

    public function serverTimingHeader(): string
    {
        $s = $this->summary();
        return sprintf(
            'cache;dur=%.2f;desc="hits=%d,misses=%d", repo;dur=%.2f, svc;dur=%.2f, total;dur=%.2f',
            $s['cache_ms'],
            $s['cache_hits'],
            $s['cache_misses'],
            $s['repository_ms'],
            $s['service_ms'],
            $s['total_ms'],
        );
    }
}
