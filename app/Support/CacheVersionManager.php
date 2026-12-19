<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Driver-agnostic cache manager supporting:
 * - Atomic version keys via Cache::increment (Redis, File, Database, Array — zero Cache::tags).
 * - Stale-While-Revalidate (SWR): serves warm stale data immediately while refreshing post-response under lock.
 * - Distributed Cache::lock single-flight guard + double-checked read against Cache Stampedes.
 * - Randomized TTL Jitter (±15% default) to distribute expirations smoothly.
 */
final class CacheVersionManager
{
    private const VERSION_TTL = 2592000; // 30 days
    private const NS_CATALOG = 'catalog';
    private const NS_CATEGORIES = 'categories';

    public function __construct(
        private readonly ?RequestTelemetry $telemetry = null,
    ) {
    }

    /**
     * Read from versioned cache key with Stale-While-Revalidate + anti-stampede lock + TTL jitter.
     *
     * @template T
     * @param callable(): T $resolver
     * @return T
     */
    public function remember(string $namespace, string $key, int $ttl, callable $resolver): mixed
    {
        if ($ttl <= 0) {
            return $resolver();
        }

        $version = $this->version($namespace);
        $versionedKey = "v{$version}:{$key}";

        $start = hrtime(true);
        $envelope = Cache::get($versionedKey);
        $elapsedMs = (hrtime(true) - $start) / 1_000_000;

        if ($this->isValidEnvelope($envelope)) {
            $now = time();
            $this->telemetry?->recordCacheHit($elapsedMs);

            // Fresh hit
            if ($now < (int) $envelope['fresh_until']) {
                /** @var T $data */
                $data = $envelope['data'];
                return $data;
            }

            // Stale-While-Revalidate hit: serve immediately & refresh once post-response
            $this->scheduleBackgroundRevalidate($versionedKey, $ttl, $resolver);

            /** @var T $staleData */
            $staleData = $envelope['data'];
            return $staleData;
        }

        $this->telemetry?->recordCacheMiss($elapsedMs);

        // Cold miss: serialize rebuild using distributed Cache::lock when store supports locks
        if (Cache::getStore() instanceof LockProvider) {
            $lockSeconds = (int) config('artlink.cache_ttl.lock_seconds', 10);
            $waitSeconds = (int) config('artlink.cache_ttl.lock_wait_seconds', 3);
            $lock = Cache::lock("lock:{$versionedKey}", $lockSeconds);

            try {
                return $lock->block($waitSeconds, function () use ($versionedKey, $ttl, $resolver): mixed {
                    $rechecked = Cache::get($versionedKey);
                    if ($this->isValidEnvelope($rechecked)) {
                        $this->telemetry?->recordCacheHit(0.05);
                        return $rechecked['data'];
                    }

                    $value = $resolver();
                    if ($value !== null) {
                        $this->storeEnvelope($versionedKey, $value, $ttl);
                    }
                    return $value;
                });
            } catch (LockTimeoutException) {
                Log::warning('cache.lock_timeout_fallback_compute', ['key' => $versionedKey]);
            }
        }

        $value = $resolver();
        if ($value !== null) {
            $this->storeEnvelope($versionedKey, $value, $ttl);
        }

        return $value;
    }

    /**
     * Apply randomized ±jitterPercent spread to base TTL.
     */
    public function applyJitter(int $baseTtl, ?int $jitterPercent = null): int
    {
        if ($baseTtl <= 1) {
            return max(1, $baseTtl);
        }

        $pct = $jitterPercent ?? (int) config('artlink.cache_ttl.jitter_percent', 15);
        $pct = max(0, min(30, $pct));
        if ($pct === 0) {
            return $baseTtl;
        }

        $delta = (int) max(1, round($baseTtl * ($pct / 100)));
        return max(1, $baseTtl + random_int(-$delta, $delta));
    }

    public function version(string $namespace): int
    {
        $verKey = $this->versionKey($namespace);
        Cache::add($verKey, 1, self::VERSION_TTL);

        $val = Cache::get($verKey);
        if (is_numeric($val) && (int) $val > 0) {
            return (int) $val;
        }

        Cache::put($verKey, 1, self::VERSION_TTL);
        return 1;
    }

    public function bump(string $namespace): int
    {
        $verKey = $this->versionKey($namespace);
        Cache::add($verKey, 1, self::VERSION_TTL);

        $next = Cache::increment($verKey);
        if (is_int($next) && $next > 1) {
            return $next;
        }

        $fallback = $this->version($namespace) + 1;
        Cache::put($verKey, $fallback, self::VERSION_TTL);
        return $fallback;
    }

    public function invalidateCatalog(?string $artworkSlug = null, ?string $designerSlug = null): void
    {
        $this->bump(self::NS_CATALOG);

        if ($designerSlug !== null && $designerSlug !== '') {
            $this->bump('designer_' . $designerSlug);
        }
    }

    public function invalidateCategories(): void
    {
        $this->bump(self::NS_CATEGORIES);
        $this->bump(self::NS_CATALOG);
    }

    public function invalidateDesigner(string $designerSlug): void
    {
        $this->bump('designer_' . $designerSlug);
        $this->bump(self::NS_CATALOG);
    }

    private function storeEnvelope(string $versionedKey, mixed $value, int $baseTtl): void
    {
        $freshTtl = $this->applyJitter($baseTtl);
        // Keep envelope stored for 2x freshTtl to serve stale-while-revalidate window
        Cache::put($versionedKey, [
            '__swr'       => true,
            'fresh_until' => time() + $freshTtl,
            'data'        => $value,
        ], $freshTtl * 2);
    }

    /**
     * @param callable(): mixed $resolver
     */
    private function scheduleBackgroundRevalidate(string $versionedKey, int $baseTtl, callable $resolver): void
    {
        app()->terminating(function () use ($versionedKey, $baseTtl, $resolver): void {
            $refresh = function () use ($versionedKey, $baseTtl, $resolver): void {
                try {
                    $fresh = $resolver();
                    if ($fresh !== null) {
                        $this->storeEnvelope($versionedKey, $fresh, $baseTtl);
                    }
                } catch (Throwable $e) {
                    Log::warning('cache.swr_revalidate_failed', [
                        'key'   => $versionedKey,
                        'error' => $e->getMessage(),
                    ]);
                }
            };

            if (Cache::getStore() instanceof LockProvider) {
                $lock = Cache::lock("swr:{$versionedKey}", (int) config('artlink.cache_ttl.lock_seconds', 10));
                if ($lock->get()) {
                    try {
                        $refresh();
                    } finally {
                        $lock->release();
                    }
                }
                return;
            }

            $refresh();
        });
    }

    /**
     * @phpstan-assert-if-true array{__swr: true, fresh_until: int, data: mixed} $envelope
     */
    private function isValidEnvelope(mixed $envelope): bool
    {
        return is_array($envelope)
            && !empty($envelope['__swr'])
            && isset($envelope['fresh_until'])
            && array_key_exists('data', $envelope);
    }

    private function versionKey(string $namespace): string
    {
        return 'ver:' . $namespace;
    }
}
