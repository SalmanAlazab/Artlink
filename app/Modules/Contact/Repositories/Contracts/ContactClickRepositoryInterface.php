<?php

declare(strict_types=1);

namespace App\Modules\Contact\Repositories\Contracts;

interface ContactClickRepositoryInterface
{
    public function record(
        int $designerId,
        ?int $artworkId,
        string $channelType,
        string $locale,
        string $ipHash,
    ): void;
}
