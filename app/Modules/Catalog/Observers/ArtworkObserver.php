<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Observers;

use App\Modules\Catalog\Models\Artwork;
use App\Support\CacheVersionManager;

/**
 * Automatically invalidates catalog and designer caches whenever an artwork is created, updated, or deleted.
 */
final class ArtworkObserver
{
    public function __construct(
        private readonly CacheVersionManager $cache,
    ) {
    }

    public function saved(Artwork $artwork): void
    {
        $designerSlug = $artwork->relationLoaded('designer') ? $artwork->designer?->slug : null;
        $this->cache->invalidateCatalog($artwork->slug, $designerSlug);
    }

    public function deleted(Artwork $artwork): void
    {
        $designerSlug = $artwork->relationLoaded('designer') ? $artwork->designer?->slug : null;
        $this->cache->invalidateCatalog($artwork->slug, $designerSlug);
    }
}
