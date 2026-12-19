<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers;

use App\Modules\Catalog\Http\Requests\StoreArtworkRequest;
use App\Modules\Catalog\Http\Requests\UpdateArtworkRequest;
use App\Modules\Catalog\Services\CatalogService;
use App\Support\AdminAuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

/**
 * Isolated admin controller enforcing granular RBAC Gates and append-only audit logging.
 */
final class AdminArtworkController extends Controller
{
    public function __construct(
        private readonly CatalogService $catalog,
        private readonly AdminAuditLogger $audit,
    ) {
    }

    public function store(StoreArtworkRequest $request): JsonResponse
    {
        $actor = $request->attributes->get('admin_actor');
        if (!Gate::forUser($actor)->allows('artwork.create')) {
            return response()->json(['error' => 'Forbidden: insufficient role for artwork.create.'], 403);
        }

        $validated = $request->validated();
        $validated['cover_image_path'] ??= '/assets/images/placeholder-artwork.svg';
        $artwork = $this->catalog->createArtwork($validated);

        $this->audit->record($actor, 'artwork.create', 'artwork', $artwork->id, (string) $request->attributes->get('request_id', ''), [
            'slug' => $artwork->slug,
        ]);

        return response()->json([
            'status'            => 'created',
            'artwork_id'        => $artwork->id,
            'slug'              => $artwork->slug,
            'cache_invalidated' => true,
        ], 201, ['Cache-Control' => 'no-store']);
    }

    public function update(UpdateArtworkRequest $request, int $id): JsonResponse
    {
        $actor = $request->attributes->get('admin_actor');
        if (!Gate::forUser($actor)->allows('artwork.update')) {
            return response()->json(['error' => 'Forbidden: insufficient role for artwork.update.'], 403);
        }

        $artwork = $this->catalog->updateArtwork($id, $request->validated());
        if ($artwork === null) {
            return response()->json(['error' => 'Artwork not found.'], 404);
        }

        $this->audit->record($actor, 'artwork.update', 'artwork', $artwork->id, (string) $request->attributes->get('request_id', ''));

        return response()->json([
            'status'            => 'updated',
            'artwork_id'        => $artwork->id,
            'cache_invalidated' => true,
        ], 200, ['Cache-Control' => 'no-store']);
    }

    public function archive(Request $request, int $id): JsonResponse
    {
        $actor = $request->attributes->get('admin_actor');
        if (!Gate::forUser($actor)->allows('artwork.archive')) {
            return response()->json(['error' => 'Forbidden: insufficient role for artwork.archive.'], 403);
        }

        $artwork = $this->catalog->archiveArtwork($id);
        if ($artwork === null) {
            return response()->json(['error' => 'Artwork not found.'], 404);
        }

        $this->audit->record($actor, 'artwork.archive', 'artwork', $artwork->id, (string) $request->attributes->get('request_id', ''));

        return response()->json([
            'status'            => 'archived',
            'artwork_id'        => $artwork->id,
            'cache_invalidated' => true,
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
