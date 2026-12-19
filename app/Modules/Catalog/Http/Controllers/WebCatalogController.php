<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers;

use App\Modules\Catalog\Services\CatalogService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

/**
 * Stateless web controller for the public gallery and artwork detail pages.
 */
final class WebCatalogController extends Controller
{
    public function __construct(
        private readonly CatalogService $catalog,
    ) {
    }

    public function index(Request $request): Response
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
            rawDesignerId: $request->query('designer_id'),
        );

        $cacheHeader = $result['search'] === null
            ? 'public, max-age=60, stale-while-revalidate=30'
            : 'no-cache';

        return response()
            ->view('catalog.index', ['catalog' => $result])
            ->header('Cache-Control', $cacheHeader);
    }

    public function show(string $slug): Response
    {
        $artwork = $this->catalog->getArtworkDetail($slug, app()->getLocale());
        if ($artwork === null) {
            abort(404);
        }

        return response()
            ->view('catalog.show', ['artwork' => $artwork])
            ->header('Cache-Control', 'public, max-age=120, stale-while-revalidate=60');
    }
}
