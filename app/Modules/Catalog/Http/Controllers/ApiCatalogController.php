<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers;

use App\Modules\Catalog\Services\CatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Stateless read-only API v1 controller (/api/v1/artworks & /api/v1/categories).
 * Emits Cache-Control and strong ETag with automatic 304 Not Modified negotiation.
 */
final class ApiCatalogController extends Controller
{
    public function __construct(
        private readonly CatalogService $catalog,
    ) {
    }

    public function artworks(Request $request): JsonResponse
    {
        $locale = app()->getLocale();
        $result = $this->catalog->browseCatalog(
            locale: $locale,
            rawPage: $request->query('page', 1),
            rawPerPage: $request->query('per_page'),
            rawCategoryId: $request->query('category_id'),
            rawCategorySlug: is_string($request->query('category')) ? $request->query('category') : null,
            rawSearch: is_string($request->query('q')) ? $request->query('q') : null,
            rawSort: is_string($request->query('sort')) ? $request->query('sort') : 'latest',
            simplePagination: strtolower((string) $request->query('pagination', '')) === 'simple',
            rawDesignerId: $request->query('designer_id'),
        );

        $payload = [
            'locale'          => $result['locale'],
            'direction'       => $result['direction'],
            'sort'            => $result['sort'],
            'search'          => $result['search'],
            'designer_id'     => $result['designer_id'],
            'active_category' => $result['active_category'],
            'meta'            => $result['meta'],
            'data'            => $result['data'],
        ];

        $cacheControl = $result['search'] === null
            ? 'public, max-age=60, stale-while-revalidate=30'
            : 'public, max-age=15';

        return $this->jsonWithEtag($request, $payload, $cacheControl);
    }

    public function categories(Request $request): JsonResponse
    {
        $locale = app()->getLocale();
        $categories = $this->catalog->getActiveCategories($locale);

        $payload = [
            'locale'    => $locale,
            'direction' => $locale === 'ar' ? 'rtl' : 'ltr',
            'count'     => count($categories),
            'data'      => $categories,
        ];

        return $this->jsonWithEtag($request, $payload, 'public, max-age=300, stale-while-revalidate=60');
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function jsonWithEtag(Request $request, array $payload, string $cacheControl): JsonResponse
    {
        $response = response()->json($payload, 200, [
            'Cache-Control' => $cacheControl,
            'Vary'          => 'Accept-Language, Accept-Encoding',
            'X-API-Version' => 'v1',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $etag = hash('sha256', (string) $response->getContent());
        $response->setEtag($etag);
        $response->isNotModified($request);

        return $response;
    }
}
