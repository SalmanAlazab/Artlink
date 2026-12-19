<?php

declare(strict_types=1);

namespace App\Modules\Contact\Services;

use App\Modules\Contact\Jobs\ContactClickLogged;

final class ContactClickService
{
    /**
     * Dispatch ContactClickLogged asynchronously via Queue (Redis) or post-response (when queue=sync).
     */
    public function dispatchNonBlocking(
        int $designerId,
        ?int $artworkId,
        string $channelType,
        string $locale,
        string $clientIp,
        string $requestId,
    ): void {
        $salt = (string) config('artlink.security.ip_hash_salt', 'artlink-default-salt');
        $ipHash = hash('sha256', $salt . '|' . $clientIp);

        $job = new ContactClickLogged(
            designerId: $designerId,
            artworkId: $artworkId,
            channelType: $channelType,
            locale: $locale,
            ipHash: $ipHash,
            requestId: $requestId,
        );

        if (config('queue.default') === 'sync') {
            dispatch($job)->afterResponse();
        } else {
            dispatch($job);
        }
    }
}
