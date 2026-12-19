<?php

declare(strict_types=1);

namespace App\Modules\Contact\Repositories\Contracts;

interface ContactChannelRepositoryInterface
{
    /**
     * Batch-load active contact channels for multiple designers in a single query (prevents N+1).
     *
     * @param list<int> $designerIds
     * @return array<int, list<object{designer_id: int|string, channel_type: string, channel_value: string, is_primary: bool|int}>>
     */
    public function findActiveGroupedByDesignerIds(array $designerIds): array;

    /**
     * @param list<array{channel_type: string, channel_value: string, is_primary: bool}> $channels
     */
    public function replaceForDesigner(int $designerId, array $channels): void;
}
