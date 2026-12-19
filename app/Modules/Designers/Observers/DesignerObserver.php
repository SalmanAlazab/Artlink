<?php

declare(strict_types=1);

namespace App\Modules\Designers\Observers;

use App\Modules\Designers\Models\Designer;
use App\Support\CacheVersionManager;

final class DesignerObserver
{
    public function __construct(
        private readonly CacheVersionManager $cache,
    ) {
    }

    public function saved(Designer $designer): void
    {
        $this->cache->invalidateDesigner($designer->slug);
    }

    public function deleted(Designer $designer): void
    {
        $this->cache->invalidateDesigner($designer->slug);
    }
}
