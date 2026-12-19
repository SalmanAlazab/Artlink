<?php

declare(strict_types=1);

namespace App\Modules\Contact\Jobs;

use App\Modules\Contact\Repositories\Contracts\ContactClickRepositoryInterface;
use App\Modules\Contact\Services\AsyncWebhookNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Isolated analytics-queue job persisting WhatsApp/Email contact click telemetry.
 * Protected by exponential backoff and maxExceptions to prevent dead-letter pileups.
 */
final class ContactClickLogged implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;
    public int $maxExceptions = 2;
    public int $timeout = 10;

    public function __construct(
        public readonly int $designerId,
        public readonly ?int $artworkId,
        public readonly string $channelType,
        public readonly string $locale,
        public readonly string $ipHash,
        public readonly string $requestId,
    ) {
        $this->onQueue('analytics');
    }

    /**
     * Exponential backoff intervals (seconds) between transient DB retries.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [5, 15, 45];
    }

    public function handle(ContactClickRepositoryInterface $repository, AsyncWebhookNotifier $notifier): void
    {
        $repository->record(
            designerId: $this->designerId,
            artworkId: $this->artworkId,
            channelType: $this->channelType,
            locale: $this->locale,
            ipHash: $this->ipHash,
        );

        // Optional outbound webhook notification isolated behind timeout + CircuitBreaker
        $notifier->notifyIfConfigured([
            'event'        => 'contact_click_logged',
            'designer_id'  => $this->designerId,
            'artwork_id'   => $this->artworkId,
            'channel_type' => $this->channelType,
            'locale'       => $this->locale,
        ], $this->requestId);
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('contact_click.persist_failed_permanently', [
            'request_id'   => $this->requestId,
            'queue'        => 'analytics',
            'designer_id'  => $this->designerId,
            'artwork_id'   => $this->artworkId,
            'channel_type' => $this->channelType,
            'exception'    => $exception::class,
            'error'        => $exception->getMessage(),
        ]);
    }
}
