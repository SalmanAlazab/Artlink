<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Observers;

use App\Modules\Catalog\Models\Category;
use App\Support\CacheVersionManager;

final class CategoryObserver
{
    public function __construct(
        private readonly CacheVersionManager $cache,
    ) {
    }

    public function saved(Category $category): void
    {
        $this->cache->invalidateCategories();
    }

    public function deleted(Category $category): void
    {
        $this->cache->invalidateCategories();
    }
}
