<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Repositories;

use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Repositories\Contracts\CategoryRepositoryInterface;
use Illuminate\Support\Collection;

final class EloquentCategoryRepository implements CategoryRepositoryInterface
{
    public function activeList(): Collection
    {
        return Category::query()
            ->active()
            ->select(['id', 'slug', 'name_ar', 'name_en', 'description_ar', 'description_en', 'sort_order'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }
}
