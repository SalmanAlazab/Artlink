<?php

declare(strict_types=1);

namespace App\Modules\Contact\Repositories;

use App\Modules\Contact\Models\ContactChannel;
use App\Modules\Contact\Repositories\Contracts\ContactChannelRepositoryInterface;
use Illuminate\Support\Facades\DB;

final class EloquentContactChannelRepository implements ContactChannelRepositoryInterface
{
    /**
     * Single-query zero-hydration batch loader eliminating N+1 queries on designer contact channels.
     *
     * @param list<int> $designerIds
     * @return array<int, list<object{designer_id: int|string, channel_type: string, channel_value: string, is_primary: bool|int}>>
     */
    public function findActiveGroupedByDesignerIds(array $designerIds): array
    {
        $uniqueIds = array_values(array_unique(array_filter(
            $designerIds,
            static fn (int $id): bool => $id > 0,
        )));

        if ($uniqueIds === []) {
            return [];
        }

        $rows = DB::table('contact_channels')
            ->select(['designer_id', 'channel_type', 'channel_value', 'is_primary'])
            ->whereIn('designer_id', $uniqueIds)
            ->where('is_active', true)
            ->orderBy('designer_id')
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->get();

        /** @var array<int, list<object{designer_id: int|string, channel_type: string, channel_value: string, is_primary: bool|int}>> $grouped */
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(int) $row->designer_id][] = $row;
        }

        return $grouped;
    }

    public function replaceForDesigner(int $designerId, array $channels): void
    {
        DB::transaction(static function () use ($designerId, $channels): void {
            ContactChannel::query()->where('designer_id', $designerId)->delete();

            foreach ($channels as $channel) {
                ContactChannel::query()->create([
                    'designer_id'   => $designerId,
                    'channel_type'  => $channel['channel_type'],
                    'channel_value' => $channel['channel_value'],
                    'is_primary'    => $channel['is_primary'],
                    'is_active'     => true,
                ]);
            }
        });
    }
}
