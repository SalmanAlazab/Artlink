<?php

declare(strict_types=1);

namespace App\Modules\Media\Jobs;

use App\Modules\Catalog\Services\CatalogService;
use App\Modules\Media\Services\MediaService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Idempotent isolated media-queue job compressing uploaded artwork covers & generating responsive srcset variants.
 * - Implements ShouldBeUnique + Cache::add idempotency guard to prevent duplicate processing under peak load.
 * - Cleans up superseded previous cover/thumb/variants ONLY after confirming SQL Server update succeeded.
 */
final class ProcessArtworkMediaJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 4;
    public int $maxExceptions = 2;
    public int $timeout = 45;
    public int $uniqueFor = 300;

    public function __construct(
        public readonly string $artworkSlug,
        public readonly string $sourceRelativePath,
        public readonly string $requestId,
        public readonly ?string $previousCoverPath = null,
    ) {
        $this->onQueue('media');
    }

    public function uniqueId(): string
    {
        return hash('sha256', $this->artworkSlug . '|' . $this->sourceRelativePath);
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 30, 90];
    }

    public function handle(MediaService $media, CatalogService $catalog): void
    {
        $idempotencyKey = 'media:idem:' . $this->uniqueId();
        if (!Cache::add($idempotencyKey, 1, 600)) {
            Log::info('media.process_job_deduplicated', [
                'request_id' => $this->requestId,
                'slug'       => $this->artworkSlug,
                'source'     => $this->sourceRelativePath,
            ]);
            return;
        }

        try {
            $processed = $media->compressStoredArtwork($this->sourceRelativePath);
            if ($processed === null) {
                return;
            }

            if ($processed->path !== $this->sourceRelativePath) {
                // Triggers ArtworkObserver to bump catalog & designer cache version keys
                $updated = $catalog->updateCoverBySlug($this->artworkSlug, $processed->path);

                // Delete superseded previous cover & its variants ONLY after SQL Server confirms update
                if (
                    $updated !== null
                    && $this->previousCoverPath !== null
                    && $this->previousCoverPath !== ''
                    && $this->previousCoverPath !== $processed->path
                    && $this->previousCoverPath !== $this->sourceRelativePath
                ) {
                    $removedFiles = $media->deleteSupersededAsset($this->previousCoverPath);
                    Log::info('media.superseded_asset_cleaned', [
                        'request_id'    => $this->requestId,
                        'slug'          => $this->artworkSlug,
                        'removed_files' => $removedFiles,
                    ]);
                }
            }
        } catch (Throwable $e) {
            // Release idempotency marker on transient failure so legitimate retry can execute
            Cache::forget($idempotencyKey);
            throw $e;
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::error('media.process_job_failed_permanently', [
            'request_id' => $this->requestId,
            'queue'      => 'media',
            'slug'       => $this->artworkSlug,
            'source'     => $this->sourceRelativePath,
            'exception'  => $exception::class,
            'error'      => $exception->getMessage(),
        ]);
    }
}
