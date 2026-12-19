<?php

declare(strict_types=1);

namespace App\Modules\Contact\Services;

use App\Support\CircuitBreaker;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Optional outbound notification dispatcher for async contact click events.
 * Enforces hard connect/request timeouts, bounded retries, and a cache-backed CircuitBreaker
 * so unstable external endpoints can never block queue workers.
 */
final class AsyncWebhookNotifier
{
    /**
     * @param array<string, mixed> $payload
     */
    public function notifyIfConfigured(array $payload, string $requestId): bool
    {
        $webhookUrl = trim((string) config('artlink.external.contact_webhook_url', ''));
        if ($webhookUrl === '' || !str_starts_with($webhookUrl, 'https://')) {
            return false;
        }

        $timeout = (float) config('artlink.external.timeout_seconds', 2.5);
        $connectTimeout = (float) config('artlink.external.connect_timeout_seconds', 1.5);
        $maxRetries = (int) config('artlink.external.max_retries', 2);
        $backoffMs = (int) config('artlink.external.retry_backoff_ms', 250);

        $breaker = new CircuitBreaker(
            serviceName: 'contact_webhook',
            failureThreshold: (int) config('artlink.external.cb_failure_threshold', 5),
            cooldownSeconds: (int) config('artlink.external.cb_cooldown_seconds', 60),
        );

        try {
            $breaker->call(static function () use ($webhookUrl, $payload, $requestId, $timeout, $connectTimeout, $maxRetries, $backoffMs): void {
                Http::timeout($timeout)
                    ->connectTimeout($connectTimeout)
                    ->retry($maxRetries, $backoffMs)
                    ->withHeaders([
                        'X-Request-ID' => $requestId,
                        'User-Agent'   => 'Artlink-Notifier/1.0',
                    ])
                    ->post($webhookUrl, $payload)
                    ->throw();
            });
            return true;
        } catch (Throwable $e) {
            Log::warning('contact.webhook_notification_skipped', [
                'request_id' => $requestId,
                'error'      => $e->getMessage(),
            ]);
            return false;
        }
    }
}
