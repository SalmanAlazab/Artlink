<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Repositories;

use App\Modules\Catalog\DTO\ArtworkCardDto;
use App\Modules\Catalog\Models\Artwork;
use App\Modules\Catalog\Repositories\Contracts\ArtworkRepositoryInterface;
use App\Modules\Contact\Repositories\Contracts\ContactChannelRepositoryInterface;
use App\Support\SqlSrvTransientRetry;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Eloquent & Query Builder repository reading strictly required columns for gallery & detail queries.
 * Uses ContactChannelRepositoryInterface::findActiveGroupedByDesignerIds() (zero N+1)
 * and SqlSrvTransientRetry::runRead() for resilient read-only recovery on transient SQL Server drops.
 */
final class EloquentArtworkRepository implements ArtworkRepositoryInterface
{
    public function __construct(
        private readonly ContactChannelRepositoryInterface $contactChannels,
        private readonly ?SqlSrvTransientRetry $transientRetry = null,
    ) {
    }
    private const LIST_COLUMNS = [
        'id',
        'designer_id',
        'category_id',
        'slug',
        'title_ar',
        'title_en',
        'summary_ar',
        'summary_en',
        'cover_image_path',
        'is_published',
        'is_featured',
        'created_at',
    ];

    /**
     * Ultra-lean Query Builder pagination (stdClass -> ArtworkCardDto) eliminating Eloquent hydration
     * on hot public gallery listings, with one batched contact_channels query (zero N+1).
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
    ): array {
        $query = DB::table('artworks as a')
            ->join('designers as d', 'd.id', '=', 'a.designer_id')
            ->join('categories as c', 'c.id', '=', 'a.category_id')
            ->select([
                'a.id',
                'a.designer_id',
                'a.category_id',
                'a.slug',
                'a.title_ar',
                'a.title_en',
                'a.summary_ar',
                'a.summary_en',
                'a.cover_image_path',
                'a.is_featured',
                'a.created_at',
                'c.slug as category_slug',
                'c.name_ar as category_name_ar',
                'c.name_en as category_name_en',
                'd.slug as designer_slug',
                'd.display_name_ar as designer_name_ar',
                'd.display_name_en as designer_name_en',
                'd.avatar_path as designer_avatar_path',
                'd.is_verified as designer_is_verified',
            ])
            ->where('d.is_active', 1)
            ->where('c.is_active', 1);

        if ($isPublished !== null) {
            // Explicit BIT integer predicate matches SQL Server filtered indexes (WHERE is_published = 1) with zero implicit conversion
            $query->where('a.is_published', $isPublished ? 1 : 0);
        }

        if ($categoryId !== null) {
            $query->where('a.category_id', (int) $categoryId);
        }

        if ($designerId !== null) {
            $query->where('a.designer_id', (int) $designerId);
        }

        if ($search !== null && $search !== '') {
            $like = '%' . self::escapeLike($search) . '%';
            $query->where(static function (QueryBuilder $q) use ($like): void {
                $q->where('a.title_ar', 'like', $like)
                    ->orWhere('a.title_en', 'like', $like)
                    ->orWhere('a.summary_ar', 'like', $like)
                    ->orWhere('a.summary_en', 'like', $like);
            });
        }

        // Strict deterministic sort fallback matching SQL Server covering indexes
        match ($sort) {
            'featured' => $query->orderByDesc('a.is_featured')->orderByDesc('a.created_at')->orderByDesc('a.id'),
            'latest'   => $query->orderByDesc('a.created_at')->orderByDesc('a.id'),
            default    => $query->orderByDesc('a.created_at')->orderByDesc('a.id'),
        };

        $execute = fn (): array => $this->withQueryTimeoutGuard(function () use ($query, $simple, $perPage, $page): array {
            if ($simple) {
                $paginator = $query->simplePaginate($perPage, ['*'], 'page', $page);
                $meta = [
                    'mode'         => 'simple',
                    'page'         => $paginator->currentPage(),
                    'per_page'     => $paginator->perPage(),
                    'has_previous' => $paginator->currentPage() > 1,
                    'has_next'     => $paginator->hasMorePages(),
                ];
            } else {
                $paginator = $query->paginate($perPage, ['*'], 'page', $page);
                $meta = [
                    'mode'         => 'full',
                    'page'         => $paginator->currentPage(),
                    'per_page'     => $paginator->perPage(),
                    'total_items'  => $paginator->total(),
                    'total_pages'  => max(1, $paginator->lastPage()),
                    'has_previous' => $paginator->currentPage() > 1,
                    'has_next'     => $paginator->hasMorePages(),
                ];
            }

            $rows = $paginator->items();
            $designerIds = [];
            foreach ($rows as $row) {
                $designerIds[] = (int) $row->designer_id;
            }

            $channelsByDesigner = $this->contactChannels->findActiveGroupedByDesignerIds($designerIds);

            $items = [];
            foreach ($rows as $row) {
                $items[] = ArtworkCardDto::fromStdClass($row, $channelsByDesigner[(int) $row->designer_id] ?? []);
            }

            return [
                'items' => $items,
                'meta'  => $meta,
            ];
        });

        return $this->transientRetry !== null
            ? $this->transientRetry->runRead($execute, 'artworks.paginateGalleryCards')
            : $execute();
    }

    public function paginatePublished(
        int $page,
        int $perPage,
        ?int $categoryId = null,
        ?string $search = null,
        string $sort = 'latest',
    ): LengthAwarePaginator {
        return $this->buildPublishedQuery($categoryId, $search, $sort)
            ->paginate($perPage, self::LIST_COLUMNS, 'page', $page);
    }

    public function simplePaginatePublished(
        int $page,
        int $perPage,
        ?int $categoryId = null,
        ?string $search = null,
        string $sort = 'latest',
    ): Paginator {
        return $this->buildPublishedQuery($categoryId, $search, $sort)
            ->simplePaginate($perPage, self::LIST_COLUMNS, 'page', $page);
    }

    /**
     * Build a parameterized Query Builder query targeting SQL Server covering indexes
     * (OFFSET ... FETCH NEXT via paginate/simplePaginate, strict column projection, safe LIKE).
     *
     * @return Builder<Artwork>
     */
    private function buildPublishedQuery(?int $categoryId, ?string $search, string $sort): Builder
    {
        $query = Artwork::query()
            ->published()
            ->select(self::LIST_COLUMNS)
            ->whereHas('designer', static fn (Builder $q) => $q->where('is_active', true))
            ->whereHas('category', static fn (Builder $q) => $q->where('is_active', true))
            ->with([
                'category:id,slug,name_ar,name_en',
                'designer:id,slug,display_name_ar,display_name_en,avatar_path,is_verified',
                'designer.activeContactChannels:id,designer_id,channel_type,channel_value,is_primary',
            ]);

        if ($categoryId !== null) {
            $query->where('category_id', $categoryId);
        }

        if ($search !== null && $search !== '') {
            $like = '%' . self::escapeLike($search) . '%';
            $query->where(static function (Builder $q) use ($like): void {
                $q->where('title_ar', 'like', $like)
                    ->orWhere('title_en', 'like', $like)
                    ->orWhere('summary_ar', 'like', $like)
                    ->orWhere('summary_en', 'like', $like);
            });
        }

        if ($sort === 'featured') {
            $query->orderByDesc('is_featured')
                ->orderByDesc('created_at')
                ->orderByDesc('id');
        } else {
            $query->orderByDesc('created_at')
                ->orderByDesc('id');
        }

        return $query;
    }

    public function paginatePublishedByDesigner(int $designerId, int $page, int $perPage): LengthAwarePaginator
    {
        return Artwork::query()
            ->published()
            ->select(self::LIST_COLUMNS)
            ->where('designer_id', $designerId)
            ->whereHas('category', static fn (Builder $q) => $q->where('is_active', true))
            ->with(['category:id,slug,name_ar,name_en'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage, self::LIST_COLUMNS, 'page', $page);
    }

    public function findPublishedBySlug(string $slug): ?Artwork
    {
        return Artwork::query()
            ->published()
            ->select([
                ...self::LIST_COLUMNS,
                'description_ar',
                'description_en',
            ])
            ->where('slug', $slug)
            ->whereHas('designer', static fn (Builder $q) => $q->where('is_active', true))
            ->whereHas('category', static fn (Builder $q) => $q->where('is_active', true))
            ->with([
                'category:id,slug,name_ar,name_en',
                'designer:id,slug,display_name_ar,display_name_en,specialty_ar,specialty_en,city_ar,city_en,avatar_path,is_verified',
                'designer.activeContactChannels:id,designer_id,channel_type,channel_value,is_primary',
            ])
            ->first();
    }

    public function findById(int $id): ?Artwork
    {
        return Artwork::query()->with(['designer:id,slug'])->find($id);
    }

    public function create(array $attributes): Artwork
    {
        return Artwork::query()->create($attributes);
    }

    public function update(Artwork $artwork, array $attributes): Artwork
    {
        $artwork->fill($attributes);
        $artwork->save();
        return $artwork;
    }

    public function archive(Artwork $artwork): Artwork
    {
        $artwork->is_published = false;
        $artwork->is_featured = false;
        $artwork->save();
        return $artwork;
    }

    /**
     * Apply a bounded SQL Server LOCK_TIMEOUT guard around read queries so lock contention
     * fails fast instead of exhausting PHP-FPM workers under peak load.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    private function withQueryTimeoutGuard(callable $callback): mixed
    {
        if (DB::getDriverName() === 'sqlsrv') {
            $timeoutMs = max(500, min(15000, (int) config('artlink.query.lock_timeout_ms', 3000)));
            DB::statement("SET LOCK_TIMEOUT {$timeoutMs}");
        }

        return $callback();
    }

    private static function escapeLike(string $value): string
    {
        return str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $value);
    }
}
