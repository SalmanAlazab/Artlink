<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Catalog\Services\CatalogService;
use App\Support\CacheVersionManager;
use Tests\TestCase;

final class CatalogPaginationAndCacheTest extends TestCase
{
    public function test_pagination_clamps_max_per_page_and_page_bounds(): void
    {
        /** @var CatalogService $service */
        $service = $this->app->make(CatalogService::class);

        $oversized = $service->normalizePagination(rawPage: 99999, rawPerPage: 9999);
        self::assertSame(500, $oversized['page']);
        self::assertSame(CatalogService::MAX_PER_PAGE, $oversized['per_page']);

        $undersized = $service->normalizePagination(rawPage: -10, rawPerPage: 0);
        self::assertSame(1, $undersized['page']);
        self::assertSame(1, $undersized['per_page']);

        $nonNumeric = $service->normalizePagination(rawPage: 'abc', rawPerPage: 'xyz');
        self::assertSame(1, $nonNumeric['page']);
        self::assertSame(12, $nonNumeric['per_page']);
    }

    public function test_cache_version_manager_invalidates_via_increment_without_tags(): void
    {
        /** @var CacheVersionManager $manager */
        $manager = $this->app->make(CacheVersionManager::class);

        $calls = 0;
        $resolver = static function () use (&$calls): string {
            $calls++;
            return 'payload-' . $calls;
        };

        $v1 = $manager->version('catalog');
        $first = $manager->remember('catalog', 'feed:test', 120, $resolver);
        $second = $manager->remember('catalog', 'feed:test', 120, $resolver);

        self::assertSame('payload-1', $first);
        self::assertSame('payload-1', $second);
        self::assertSame(1, $calls, 'Second read must hit versioned cache');

        // Bump via Cache::increment -> invalidates previous key automatically
        $manager->invalidateCatalog();
        $v2 = $manager->version('catalog');
        self::assertSame($v1 + 1, $v2, 'Catalog version key must increment atomically');

        $third = $manager->remember('catalog', 'feed:test', 120, $resolver);
        self::assertSame('payload-2', $third);
        self::assertSame(2, $calls, 'Read after bump must miss cache and recompute');
    }
}
