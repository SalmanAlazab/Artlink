<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Repositories\Contracts;

use App\Modules\Catalog\DTO\ArtworkCardDto;
use App\Modules\Catalog\Models\Artwork;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;

interface ArtworkRepositoryInterface
{
    /**
     * Zero-hydration Query Builder pagination returning lean ArtworkCardDto objects.
     *
     * @return array{items: list<ArtworkCardDto>, meta: array<string, mixed>}
     */
    public function paginateGalleryCards(
        int $page,
        int $perPage,
        ?int $categoryId = null,
        ?string $search = null,
        string $sort = 'latest',
        bool $simple = false,
        ?int $designerId = null,
        ?bool $isPublished = true,
    ): array;

    /** @return LengthAwarePaginator<Artwork> */
    public function paginatePublished(
        int $page,
        int $perPage,
        ?int $categoryId = null,
        ?string $search = null,
        string $sort = 'latest',
    ): LengthAwarePaginator;

    /**
     * Lightweight OFFSET ... FETCH NEXT pagination skipping COUNT(*) for ultra-fast API feeds.
     *
     * @return Paginator<Artwork>
     */
    public function simplePaginatePublished(
        int $page,
        int $perPage,
        ?int $categoryId = null,
        ?string $search = null,
        string $sort = 'latest',
    ): Paginator;

    /** @return LengthAwarePaginator<Artwork> */
    public function paginatePublishedByDesigner(int $designerId, int $page, int $perPage): LengthAwarePaginator;

    public function findPublishedBySlug(string $slug): ?Artwork;

    public function findById(int $id): ?Artwork;

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): Artwork;

    /** @param array<string, mixed> $attributes */
    public function update(Artwork $artwork, array $attributes): Artwork;

    public function archive(Artwork $artwork): Artwork;
}
