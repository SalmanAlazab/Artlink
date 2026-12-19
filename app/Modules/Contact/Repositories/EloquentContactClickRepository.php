<?php

declare(strict_types=1);

namespace App\Modules\Contact\Repositories;

use App\Modules\Contact\Models\ContactClick;
use App\Modules\Contact\Repositories\Contracts\ContactClickRepositoryInterface;

final class EloquentContactClickRepository implements ContactClickRepositoryInterface
{
    public function record(
        int $designerId,
        ?int $artworkId,
        string $channelType,
        string $locale,
        string $ipHash,
    ): void {
        ContactClick::query()->create([
            'designer_id'  => $designerId,
            'artwork_id'   => $artworkId,
            'channel_type' => $channelType,
            'locale'       => $locale,
            'ip_hash'      => $ipHash,
        ]);
    }
}
