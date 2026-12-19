<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDOException;
use Throwable;

/**
 * Safe SQL Server transient error reconnect helper.
 * - Retries READ-ONLY queries on transient link/deadlock SQLSTATE codes after DB::reconnect().
 * - Never blindly retries non-idempotent WRITE mutations (prevents duplicate inserts).
 */
final class SqlSrvTransientRetry
{
    /** @var list<string> */
    private const DEFAULT_TRANSIENT_MARKERS = [
        '08S01', // Communication link failure
        '08001', // Client unable to establish connection
        '40001', // Serialization/deadlock victim
        '40197', // Azure SQL transient service error
        '40501', // Service currently busy
        '40613', // Database unavailable
        '49918', // Not enough resources
        'HYT00', // Login/query timeout expired
        '1205',  // SQL Server deadlock error number
        '10054', // TCP connection forcibly closed
    ];

    /**
     * Execute a READ-ONLY database operation with automatic reconnect on transient SQL Server errors.
     *
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    public function runRead(callable $operation, string $context = 'query', ?string $connection = null): mixed
    {
        $maxAttempts = max(1, min(5, (int) config('database.transient_retry.max_attempts', 3)));
        $baseBackoffMs = max(0, min(1000, (int) config('database.transient_retry.backoff_ms', 150)));
        $attempt = 0;

        while (true) {
            $attempt++;
            try {
                return $operation();
            } catch (Throwable $exception) {
                if ($attempt >= $maxAttempts || !$this->isTransient($exception)) {
                    throw $exception;
                }

                $requestId = app()->bound('request')
                    ? (string) request()->attributes->get('request_id', '')
                    : '';

                Log::warning('database.transient_reconnect', [
                    'request_id'   => $requestId,
                    'context'      => $context,
                    'attempt'      => $attempt,
                    'max_attempts' => $maxAttempts,
                    'error_code'   => (string) $exception->getCode(),
                ]);

                DB::reconnect($connection);

                if ($baseBackoffMs > 0) {
                    usleep($baseBackoffMs * $attempt * 1000);
                }
            }
        }
    }

    /**
     * Execute a WRITE operation strictly ONCE (logs transient errors without duplicating writes).
     *
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    public function runWriteOnce(callable $operation, string $context = 'write'): mixed
    {
        try {
            return $operation();
        } catch (Throwable $exception) {
            if ($this->isTransient($exception)) {
                Log::error('database.transient_write_aborted_no_retry', [
                    'context'    => $context,
                    'error_code' => (string) $exception->getCode(),
                ]);
            }
            throw $exception;
        }
    }

    public function isTransient(Throwable $exception): bool
    {
        if (!($exception instanceof PDOException) && !($exception instanceof QueryException)) {
            return false;
        }

        /** @var list<string> $markers */
        $markers = config('database.transient_retry.retryable_codes', self::DEFAULT_TRANSIENT_MARKERS);
        $haystack = strtoupper((string) $exception->getCode() . ' ' . $exception->getMessage());

        foreach ($markers as $marker) {
            if ($marker !== '' && str_contains($haystack, strtoupper($marker))) {
                return true;
            }
        }

        return false;
    }
}
