<?php

declare(strict_types=1);

namespace App\Modules\Media\Http\Controllers;

use App\Modules\Catalog\Services\CatalogService;
use App\Modules\Media\Http\Requests\UploadArtworkCoverRequest;
use App\Modules\Media\Services\MediaService;
use App\Support\AdminAuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

final class ArtworkMediaController extends Controller
{
    public function __construct(
        private readonly MediaService $media,
        private readonly CatalogService $catalog,
        private readonly AdminAuditLogger $audit,
    ) {
    }

    public function updateCover(UploadArtworkCoverRequest $request, string $slug): JsonResponse
    {
        $actor = $request->attributes->get('admin_actor');
        if (!Gate::forUser($actor)->allows('media.upload')) {
            return response()->json(['error' => 'Forbidden: insufficient role for media.upload.'], 403);
        }

        $requestId = (string) $request->attributes->get('request_id', '');
        $previousPath = DB::table('artworks')->where('slug', $slug)->value('cover_image_path');

        try {
            $asset = $this->media->storeAndQueueCover(
                file: $request->file('cover'),
                artworkSlug: $slug,
                requestId: $requestId,
                previousCoverPath: is_string($previousPath) ? $previousPath : null,
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        $artwork = $this->catalog->updateCoverBySlug($slug, $asset->path);
        if ($artwork === null) {
            return response()->json(['error' => 'Target artwork slug not found.'], 404);
        }

        $this->audit->record($actor, 'media.cover.upload', 'artwork', $artwork->id, $requestId, [
            'slug' => $slug,
        ]);

        return response()->json(array_merge([
            'status'            => 'accepted',
            'slug'              => $slug,
            'processing_queued' => true,
            'cache_invalidated' => true,
            'request_id'        => $requestId,
        ], $asset->toArray()), 202, ['Cache-Control' => 'no-store']);
    }
}
