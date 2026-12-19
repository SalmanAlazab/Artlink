<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Lightweight cache-backed Circuit Breaker protecting async external calls
 * from cascading timeouts and slow third-party endpoints.
 */
final class CircuitBreaker
{
    public function __construct(
        private readonly string $serviceName,
        private readonly int $failureThreshold = 5,
        private readonly int $cooldownSeconds = 60,
    ) {
    }

    public function isOpen(): bool
    {
        $openUntil = Cache::get($this->openKey());
        return is_numeric($openUntil) && (int) $openUntil > time();
    }

    /**
     * Execute $callback guarded by the circuit breaker.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function call(callable $callback): mixed
    {
        if ($this->isOpen()) {
            throw new RuntimeException("Circuit breaker is OPEN for external service '{$this->serviceName}'.");
        }

        try {
            $result = $callback();
            $this->recordSuccess();
            return $result;
        } catch (Throwable $e) {
            $this->recordFailure($e);
            throw $e;
        }
    }

    public function recordSuccess(): void
    {
        Cache::forget($this->failureKey());
        Cache::forget($this->openKey());
    }

    public function recordFailure(Throwable $exception): void
    {
        $failKey = $this->failureKey();
        Cache::add($failKey, 0, $this->cooldownSeconds * 2);
        $failures = (int) Cache::increment($failKey);

        if ($failures >= $this->failureThreshold) {
            $openUntil = time() + $this->cooldownSeconds;
            Cache::put($this->openKey(), $openUntil, $this->cooldownSeconds);

            Log::warning('circuit_breaker.opened', [
                'service'          => $this->serviceName,
                'failures'         => $failures,
                'cooldown_seconds' => $this->cooldownSeconds,
                'error'            => $exception->getMessage(),
            ]);
        }
    }

    private function failureKey(): string
    {
        return "cb:{$this->serviceName}:failures";
    }

    private function openKey(): string
    {
        return "cb:{$this->serviceName}:open_until";
    }
}
