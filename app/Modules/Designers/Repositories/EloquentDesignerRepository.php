<?php

declare(strict_types=1);

namespace App\Modules\Designers\Repositories;

use App\Modules\Designers\Models\Designer;
use App\Modules\Designers\Repositories\Contracts\DesignerRepositoryInterface;

final class EloquentDesignerRepository implements DesignerRepositoryInterface
{
    public function findActiveBySlug(string $slug): ?Designer
    {
        return Designer::query()
            ->active()
            ->select([
                'id',
                'slug',
                'display_name_ar',
                'display_name_en',
                'specialty_ar',
                'specialty_en',
                'bio_ar',
                'bio_en',
                'city_ar',
                'city_en',
                'avatar_path',
                'is_verified',
            ])
            ->with(['activeContactChannels:id,designer_id,channel_type,channel_value,is_primary'])
            ->where('slug', $slug)
            ->first();
    }

    public function findById(int $id): ?Designer
    {
        return Designer::query()->select(['id', 'slug', 'display_name_ar', 'display_name_en'])->find($id);
    }
}
