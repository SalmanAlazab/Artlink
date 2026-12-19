<?php

declare(strict_types=1);

namespace App\Modules\Designers\Services;

use App\Modules\Catalog\Models\Artwork;
use App\Modules\Catalog\Repositories\Contracts\ArtworkRepositoryInterface;
use App\Modules\Catalog\Services\CatalogService;
use App\Modules\Contact\Repositories\Contracts\ContactChannelRepositoryInterface;
use App\Modules\Contact\Services\ContactLinkService;
use App\Modules\Designers\Repositories\Contracts\DesignerRepositoryInterface;
use App\Modules\Media\Services\MediaService;
use App\Support\CacheVersionManager;

final class DesignerService
{
    public function __construct(
        private readonly DesignerRepositoryInterface $designers,
        private readonly ArtworkRepositoryInterface $artworks,
        private readonly ContactChannelRepositoryInterface $contactChannels,
        private readonly ContactLinkService $contactLinks,
        private readonly MediaService $media,
        private readonly CatalogService $catalog,
        private readonly CacheVersionManager $cache,
    ) {
    }

    /**
     * Fetch a cached bilingual designer profile with direct contact links & paginated artworks.
     *
     * @return ?array<string, mixed>
     */
    public function getProfile(string $slug, string $locale, mixed $rawPage = 1, mixed $rawPerPage = null): ?array
    {
        $cleanSlug = strtolower(trim($slug));
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $cleanSlug) !== 1) {
            return null;
        }

        $loc = $locale === 'en' ? 'en' : 'ar';
        $bounds = $this->catalog->normalizePagination($rawPage, $rawPerPage);
        $ttl = (int) config('artlink.cache_ttl.detail', 300);

        /** @var ?array<string, mixed> $profile */
        $profile = $this->cache->remember(
            namespace: 'designer_' . $cleanSlug,
            key: "designer:{$cleanSlug}:p{$bounds['page']}:n{$bounds['per_page']}:l_{$loc}",
            ttl: $ttl,
            resolver: function () use ($cleanSlug, $loc, $bounds): ?array {
                $designer = $this->designers->findActiveBySlug($cleanSlug);
                if ($designer === null) {
                    return null;
                }

                $links = $this->contactLinks->buildFromChannels(
                    designerName: $designer->localizedName($loc),
                    channels: $designer->activeContactChannels,
                    locale: $loc,
                );

                $paginator = $this->artworks->paginatePublishedByDesigner(
                    designerId: (int) $designer->id,
                    page: $bounds['page'],
                    perPage: $bounds['per_page'],
                );

                $items = array_map(fn (Artwork $artwork): array => [
                    'id'              => (int) $artwork->id,
                    'slug'            => (string) $artwork->slug,
                    'title'           => $artwork->localizedTitle($loc),
                    'summary'         => $artwork->localizedSummary($loc),
                    'thumbnail_image'  => $this->media->thumbnailUrl($artwork->cover_image_path),
                    'thumbnail_srcset' => $this->media->srcset($artwork->cover_image_path),
                    'thumbnail_sizes'  => $this->media->sizes(),
                    'created_at'      => (string) $artwork->created_at?->format('Y-m-d H:i:s'),
                    'category'        => $artwork->category?->toLocalizedArray($loc),
                ], $paginator->items());

                return [
                    'designer' => [
                        'id'           => (int) $designer->id,
                        'slug'         => (string) $designer->slug,
                        'display_name' => $designer->localizedName($loc),
                        'specialty'    => $designer->localizedSpecialty($loc),
                        'bio'          => $designer->localizedBio($loc),
                        'city'         => $designer->localizedCity($loc),
                        'avatar_path'  => $this->media->safeUrl($designer->avatar_path),
                        'is_verified'  => (bool) $designer->is_verified,
                    ],
                    'contact_links' => $links,
                    'artworks'      => $items,
                    'meta'          => [
                        'page'         => $paginator->currentPage(),
                        'per_page'     => $paginator->perPage(),
                        'total_items'  => $paginator->total(),
                        'total_pages'  => max(1, $paginator->lastPage()),
                        'has_previous' => $paginator->currentPage() > 1,
                        'has_next'     => $paginator->hasMorePages(),
                    ],
                ];
            },
        );

        return $profile;
    }

    /**
     * Atomically update a designer's WhatsApp & Email contact channels and invalidate caches.
     *
     * @param list<array{channel_type: string, channel_value: string, is_primary: bool}> $channels
     */
    public function replaceContactChannels(int $designerId, array $channels): bool
    {
        $designer = $this->designers->findById($designerId);
        if ($designer === null) {
            return false;
        }

        $this->contactChannels->replaceForDesigner($designerId, $channels);
        $this->cache->invalidateDesigner($designer->slug);

        return true;
    }
}
