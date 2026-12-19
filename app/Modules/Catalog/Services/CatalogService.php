<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\DTO\ArtworkCardDto;
use App\Modules\Catalog\Models\Artwork;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Repositories\Contracts\ArtworkRepositoryInterface;
use App\Modules\Catalog\Repositories\Contracts\CategoryRepositoryInterface;
use App\Modules\Contact\Services\ContactLinkService;
use App\Modules\Media\Services\MediaService;
use App\Support\CacheVersionManager;
use App\Support\RequestTelemetry;
use Illuminate\Support\Collection;

/**
 * Business logic for Artlink Catalog:
 * - Enforces MAX_PER_PAGE and MAX_PAGE bounds before pagination queries run.
 * - Normalizes search & whitelisted sort ('latest' | 'featured').
 * - Caches hot public reads via CacheVersionManager (tags on Redis/Array, version tokens on File).
 * - Formats bilingual payloads with direct WhatsApp & Email contact links and thumbnail URLs.
 */
final class CatalogService
{
    public const MAX_PER_PAGE = 24;

    public function __construct(
        private readonly CategoryRepositoryInterface $categories,
        private readonly ArtworkRepositoryInterface $artworks,
        private readonly ContactLinkService $contactLinks,
        private readonly MediaService $media,
        private readonly CacheVersionManager $cache,
        private readonly ?RequestTelemetry $telemetry = null,
    ) {
    }

    /**
     * Normalize pagination bounds safely.
     *
     * @return array{page: int, per_page: int}
     */
    public function normalizePagination(mixed $rawPage, mixed $rawPerPage = null): array
    {
        $maxPerPage = min(self::MAX_PER_PAGE, (int) config('artlink.pagination.max_per_page', self::MAX_PER_PAGE));
        $defaultPerPage = min($maxPerPage, (int) config('artlink.pagination.default_per_page', 12));
        $maxPage = (int) config('artlink.pagination.max_page', 500);

        $page = is_numeric($rawPage) ? (int) $rawPage : 1;
        $page = max(1, min($maxPage, $page));

        $perPage = ($rawPerPage !== null && is_numeric($rawPerPage)) ? (int) $rawPerPage : $defaultPerPage;
        $perPage = max(1, min($maxPerPage, $perPage));

        return ['page' => $page, 'per_page' => $perPage];
    }

    public function sanitizeSort(?string $rawSort): string
    {
        return strtolower(trim((string) $rawSort)) === 'featured' ? 'featured' : 'latest';
    }

    public function sanitizeSearch(?string $rawSearch): ?string
    {
        if ($rawSearch === null) {
            return null;
        }

        $clean = preg_replace('/[\x00-\x1F\x7F]+/u', '', $rawSearch) ?? '';
        $clean = preg_replace('/\s+/u', ' ', trim($clean)) ?? '';
        if ($clean === '') {
            return null;
        }

        return mb_substr($clean, 0, 80, 'UTF-8');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getActiveCategories(string $locale): array
    {
        $loc = $locale === 'en' ? 'en' : 'ar';
        $ttl = (int) config('artlink.cache_ttl.categories', 600);

        /** @var list<array<string, mixed>> $result */
        $result = $this->cache->remember(
            namespace: 'categories',
            key: "categories:active:{$loc}",
            ttl: $ttl,
            resolver: function () use ($loc): array {
                /** @var Collection<int, Category> $rows */
                $rows = $this->measureRepo(fn () => $this->categories->activeList());
                return $rows->map(static fn (Category $cat): array => $cat->toLocalizedArray($loc))->values()->all();
            },
        );

        return $result;
    }

    /**
     * Browse published artworks with category_id/slug filter, search, sort, locale, and safe pagination.
     *
     * @return array<string, mixed>
     */
    public function browseCatalog(
        string $locale,
        mixed $rawPage = 1,
        mixed $rawPerPage = null,
        mixed $rawCategoryId = null,
        ?string $rawCategorySlug = null,
        ?string $rawSearch = null,
        ?string $rawSort = 'latest',
        bool $simplePagination = false,
        mixed $rawDesignerId = null,
        ?bool $isPublished = true,
    ): array {
        $loc = $locale === 'en' ? 'en' : 'ar';
        $bounds = $this->normalizePagination($rawPage, $rawPerPage);
        $sort = $this->sanitizeSort($rawSort);
        $search = $this->sanitizeSearch($rawSearch);
        $categories = $this->getActiveCategories($loc);
        $designerId = (is_numeric($rawDesignerId) && (int) $rawDesignerId > 0) ? (int) $rawDesignerId : null;

        $categoryId = (is_numeric($rawCategoryId) && (int) $rawCategoryId > 0) ? (int) $rawCategoryId : null;
        $activeCategory = null;

        if ($categoryId !== null) {
            foreach ($categories as $cat) {
                if ((int) $cat['id'] === $categoryId) {
                    $activeCategory = $cat;
                    break;
                }
            }
        } elseif ($rawCategorySlug !== null && $rawCategorySlug !== '') {
            $slug = strtolower(trim($rawCategorySlug));
            foreach ($categories as $cat) {
                if ($cat['slug'] === $slug) {
                    $activeCategory = $cat;
                    $categoryId = (int) $cat['id'];
                    break;
                }
            }
        }

        $resolver = function () use ($bounds, $categoryId, $designerId, $isPublished, $search, $sort, $loc, $simplePagination): array {
            $result = $this->measureRepo(fn () => $this->artworks->paginateGalleryCards(
                page: $bounds['page'],
                perPage: $bounds['per_page'],
                categoryId: $categoryId,
                search: $search,
                sort: $sort,
                simple: $simplePagination,
                designerId: $designerId,
                isPublished: $isPublished,
            ));

            $items = [];
            foreach ($result['items'] as $dto) {
                $items[] = $this->formatDtoCard($dto, $loc);
            }

            return [
                'items' => $items,
                'meta'  => $result['meta'],
            ];
        };

        // Bypass cache for arbitrary search strings or unpublished admin views
        if ($search === null && $isPublished === true) {
            $ttl = (int) config('artlink.cache_ttl.feed', 120);
            $catKey = $categoryId !== null ? (string) $categoryId : 'all';
            $desKey = $designerId !== null ? (string) $designerId : 'all';
            $modeKey = $simplePagination ? 'simple' : 'full';
            $pageData = $this->cache->remember(
                namespace: 'catalog',
                key: "feed:{$modeKey}:cat_{$catKey}:des_{$desKey}:s_{$sort}:p{$bounds['page']}:n{$bounds['per_page']}:l_{$loc}",
                ttl: $ttl,
                resolver: $resolver,
            );
        } else {
            $pageData = $resolver();
        }

        return [
            'locale'          => $loc,
            'direction'       => $loc === 'ar' ? 'rtl' : 'ltr',
            'sort'            => $sort,
            'search'          => $search,
            'designer_id'     => $designerId,
            'active_category' => $activeCategory,
            'categories'      => $categories,
            'meta'            => $pageData['meta'],
            'data'            => $pageData['items'],
        ];
    }

    /**
     * Fetch a single published artwork detail with full description & direct contact links.
     *
     * @return ?array<string, mixed>
     */
    public function getArtworkDetail(string $slug, string $locale): ?array
    {
        $cleanSlug = strtolower(trim($slug));
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $cleanSlug) !== 1) {
            return null;
        }

        $loc = $locale === 'en' ? 'en' : 'ar';
        $ttl = (int) config('artlink.cache_ttl.detail', 300);

        /** @var ?array<string, mixed> $detail */
        $detail = $this->cache->remember(
            namespace: 'catalog',
            key: "artwork:{$cleanSlug}:{$loc}",
            ttl: $ttl,
            resolver: function () use ($cleanSlug, $loc): ?array {
                $artwork = $this->measureRepo(fn () => $this->artworks->findPublishedBySlug($cleanSlug));
                if ($artwork === null) {
                    return null;
                }

                $card = $this->formatArtworkCard($artwork, $loc);
                $card['description'] = $artwork->localizedDescription($loc) ?? $artwork->localizedSummary($loc);
                if ($artwork->designer !== null) {
                    $card['designer']['specialty'] = $artwork->designer->localizedSpecialty($loc);
                    $card['designer']['city'] = $artwork->designer->localizedCity($loc);
                }

                return $card;
            },
        );

        return $detail;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function createArtwork(array $attributes): Artwork
    {
        return $this->artworks->create($attributes);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function updateArtwork(int $id, array $attributes): ?Artwork
    {
        $artwork = $this->artworks->findById($id);
        if ($artwork === null) {
            return null;
        }

        return $this->artworks->update($artwork, $attributes);
    }

    public function archiveArtwork(int $id): ?Artwork
    {
        $artwork = $this->artworks->findById($id);
        if ($artwork === null) {
            return null;
        }

        return $this->artworks->archive($artwork);
    }

    public function updateCoverBySlug(string $slug, string $coverPath): ?Artwork
    {
        $artwork = Artwork::query()->with(['designer:id,slug'])->where('slug', $slug)->first();
        if ($artwork === null) {
            return null;
        }

        return $this->artworks->update($artwork, ['cover_image_path' => $coverPath]);
    }

    /**
     * Format a zero-hydration ArtworkCardDto for JSON/Blade rendering.
     *
     * @return array<string, mixed>
     */
    private function formatDtoCard(ArtworkCardDto $dto, string $locale): array
    {
        $links = $this->contactLinks->buildFromChannels(
            designerName: $dto->designerName($locale),
            channels: $dto->contactChannels,
            locale: $locale,
            artworkTitle: $dto->title($locale),
        );

        return [
            'id'              => $dto->id,
            'designer_id'     => $dto->designerId,
            'category_id'     => $dto->categoryId,
            'slug'            => $dto->slug,
            'title'           => $dto->title($locale),
            'summary'         => $dto->summary($locale),
            'cover_image'      => $this->media->safeUrl($dto->coverImagePath),
            'thumbnail_image'  => $this->media->thumbnailUrl($dto->coverImagePath),
            'thumbnail_srcset' => $this->media->srcset($dto->coverImagePath),
            'thumbnail_sizes'  => $this->media->sizes(),
            'is_featured'     => $dto->isFeatured,
            'created_at'      => substr($dto->createdAt, 0, 19),
            'category'        => [
                'id'   => $dto->categoryId,
                'slug' => $dto->categorySlug,
                'name' => $dto->categoryName($locale),
            ],
            'designer'        => [
                'id'           => $dto->designerId,
                'slug'         => $dto->designerSlug,
                'display_name' => $dto->designerName($locale),
                'avatar_path'  => $this->media->safeUrl($dto->designerAvatarPath),
                'is_verified'  => $dto->designerIsVerified,
            ],
            'contact_links'   => $links,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatArtworkCard(Artwork $artwork, string $locale): array
    {
        $designer = $artwork->designer;
        $links = [];
        if ($designer !== null) {
            $links = $this->contactLinks->buildFromChannels(
                designerName: $designer->localizedName($locale),
                channels: $designer->activeContactChannels,
                locale: $locale,
                artworkTitle: $artwork->localizedTitle($locale),
            );
        }

        return [
            'id'              => (int) $artwork->id,
            'designer_id'     => (int) $artwork->designer_id,
            'category_id'     => (int) $artwork->category_id,
            'slug'            => (string) $artwork->slug,
            'title'           => $artwork->localizedTitle($locale),
            'summary'         => $artwork->localizedSummary($locale),
            'cover_image'      => $this->media->safeUrl($artwork->cover_image_path),
            'thumbnail_image'  => $this->media->thumbnailUrl($artwork->cover_image_path),
            'thumbnail_srcset' => $this->media->srcset($artwork->cover_image_path),
            'thumbnail_sizes'  => $this->media->sizes(),
            'is_featured'     => (bool) $artwork->is_featured,
            'created_at'      => (string) $artwork->created_at?->format('Y-m-d H:i:s'),
            'category'        => $artwork->category?->toLocalizedArray($locale),
            'designer'        => $designer !== null ? [
                'id'           => (int) $designer->id,
                'slug'         => (string) $designer->slug,
                'display_name' => $designer->localizedName($locale),
                'avatar_path'  => $this->media->safeUrl($designer->avatar_path),
                'is_verified'  => (bool) $designer->is_verified,
            ] : null,
            'contact_links'   => $links,
        ];
    }

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    private function measureRepo(callable $callback): mixed
    {
        return $this->telemetry !== null
            ? $this->telemetry->measure('repository', $callback)
            : $callback();
    }
}
