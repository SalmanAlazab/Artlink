<?php

declare(strict_types=1);

namespace App\Modules\Media\Services;

use App\Modules\Media\Jobs\ProcessArtworkMediaJob;
use App\Modules\Media\Models\MediaAsset;
use App\Modules\Media\Repositories\Contracts\MediaRepositoryInterface;
use finfo;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use RuntimeException;

/**
 * Hardened media verification and queued thumbnail/compression service.
 * - Synchronously inspects real binary MIME (finfo), byte size, pixel dimensions, and polyglots BEFORE storing.
 * - Dispatches ProcessArtworkMediaJob onto Laravel Queue to compress & build gallery thumbnails asynchronously.
 */
final class MediaService
{
    public function __construct(
        private readonly MediaRepositoryInterface $storage,
    ) {
    }

    public function safeUrl(?string $path): string
    {
        return $this->storage->resolveSafeUrl($path);
    }

    public function thumbnailUrl(?string $path): string
    {
        return $this->storage->resolveThumbnailUrl($path);
    }

    public function srcset(?string $path): string
    {
        return $this->storage->resolveSrcset($path);
    }

    public function sizes(): string
    {
        return (string) config('artlink.uploads.default_sizes', '(max-width: 640px) 100vw, (max-width: 1024px) 50vw, 33vw');
    }

    /**
     * @return array{exists: bool, readable: bool, size: int, sha256: ?string, variants_count: int}
     */
    public function verifyIntegrity(string $relativePath): array
    {
        return $this->storage->verifyStoredIntegrity($relativePath);
    }

    /**
     * Determine whether an uploaded artwork cover lacks complete responsive srcset variants.
     */
    public function needsSrcsetRegeneration(string $relativePath): bool
    {
        if (!str_starts_with($relativePath, '/uploads/artworks/')) {
            return false;
        }

        $report = $this->storage->verifyStoredIntegrity($relativePath);
        if (!$report['exists'] || !$report['readable']) {
            return false;
        }

        /** @var list<int> $expectedWidths */
        $expectedWidths = config('artlink.uploads.responsive_widths', [320, 640, 1200]);
        return $report['variants_count'] < count($expectedWidths);
    }

    /**
     * Safely remove an obsolete/orphaned uploaded cover + its thumbs & responsive variants.
     */
    public function deleteSupersededAsset(string $relativePath): int
    {
        return $this->storage->deleteAssetWithVariants($relativePath);
    }

    /**
     * @return list<string>
     */
    public function findOrphanedUploads(array $referencedPaths, int $minAgeMinutes = 60): array
    {
        $referencedMap = array_flip($referencedPaths);
        $candidates = $this->storage->listUploadedAssetsOlderThan($minAgeMinutes);

        $orphans = [];
        foreach ($candidates as $relPath) {
            if (!isset($referencedMap[$relPath])) {
                $orphans[] = $relPath;
            }
        }

        return $orphans;
    }

    /**
     * Validate a raster image file on disk using real finfo MIME, byte ceiling, dimensions, and polyglot checks.
     *
     * @return array{mime: string, extension: string, size: int, width: int, height: int}
     */
    public function inspectRasterFile(string $filePath): array
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new InvalidArgumentException('Image file is unreadable.');
        }

        $maxBytes = (int) config('artlink.uploads.max_bytes', 5 * 1024 * 1024);
        $maxWidth = (int) config('artlink.uploads.max_width', 4096);
        $maxHeight = (int) config('artlink.uploads.max_height', 4096);
        /** @var array<string, string> $allowedMimes */
        $allowedMimes = config('artlink.uploads.allowed_mimes', [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ]);

        $size = (int) filesize($filePath);
        if ($size <= 0 || $size > $maxBytes) {
            throw new InvalidArgumentException("Image exceeds maximum allowed size ({$maxBytes} bytes).");
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($filePath);
        if (!isset($allowedMimes[$mime])) {
            throw new InvalidArgumentException('Unsupported image format. Allowed: JPEG, PNG, WebP.');
        }

        $dimensions = @getimagesize($filePath);
        if ($dimensions === false || $dimensions[0] <= 0 || $dimensions[1] <= 0) {
            throw new InvalidArgumentException('Corrupted or unreadable raster image.');
        }

        $width = (int) $dimensions[0];
        $height = (int) $dimensions[1];
        if ($width > $maxWidth || $height > $maxHeight) {
            throw new InvalidArgumentException("Image dimensions exceed {$maxWidth}x{$maxHeight} pixels.");
        }

        $head = @file_get_contents($filePath, false, null, 0, 4096);
        if (is_string($head) && (str_contains($head, '<?php') || str_contains($head, '<?='))) {
            throw new InvalidArgumentException('Suspicious script payload detected in uploaded file.');
        }

        return [
            'mime'      => $mime,
            'extension' => $allowedMimes[$mime],
            'size'      => $size,
            'width'     => $width,
            'height'    => $height,
        ];
    }

    /**
     * Validate MIME & size synchronously, persist raw verified file, and dispatch queued thumbnail/compression job.
     */
    public function storeAndQueueCover(
        UploadedFile $file,
        string $artworkSlug,
        string $requestId = '',
        ?string $previousCoverPath = null,
    ): MediaAsset {
        if (!$file->isValid()) {
            throw new InvalidArgumentException('Uploaded image is invalid.');
        }

        $tmpPath = $file->getRealPath();
        if (!is_string($tmpPath) || $tmpPath === '') {
            throw new InvalidArgumentException('Unable to access uploaded temporary file.');
        }

        $inspected = $this->inspectRasterFile($tmpPath);
        $paths = $this->storage->allocatePaths($inspected['extension']);

        if (!@copy($tmpPath, $paths['display_disk'])) {
            throw new RuntimeException('Failed to store validated artwork image.');
        }
        @chmod($paths['display_disk'], 0644);

        $job = new ProcessArtworkMediaJob(
            artworkSlug: $artworkSlug,
            sourceRelativePath: $paths['display_rel'],
            requestId: $requestId,
            previousCoverPath: $previousCoverPath,
        );

        if (config('queue.default') === 'sync') {
            dispatch($job)->afterResponse();
        } else {
            dispatch($job);
        }

        return new MediaAsset(
            path: $paths['display_rel'],
            thumbnailPath: $paths['display_rel'],
            mime: $inspected['mime'],
            size: $inspected['size'],
            width: $inspected['width'],
            height: $inspected['height'],
            compressed: false,
        );
    }

    /**
     * Execute GD compression & gallery thumbnail generation for an already-stored validated file.
     * Invoked asynchronously by ProcessArtworkMediaJob.
     */
    public function compressStoredArtwork(string $sourceRelativePath): ?MediaAsset
    {
        $sourceDisk = $this->storage->toDiskPath($sourceRelativePath);
        if (!is_file($sourceDisk)) {
            return null;
        }

        $inspected = $this->inspectRasterFile($sourceDisk);
        $gdSource = $this->loadGdImage($sourceDisk, $inspected['mime']);
        if ($gdSource === null) {
            return null;
        }

        $outExt = function_exists('imagewebp') ? 'webp' : $inspected['extension'];
        $outMime = $outExt === 'webp' ? 'image/webp' : $inspected['mime'];
        $paths = $this->storage->allocatePaths($outExt);

        $displayWidth = (int) config('artlink.uploads.display_width', 1600);
        $thumbWidth = (int) config('artlink.uploads.thumb_width', 640);
        /** @var list<int> $responsiveWidths */
        $responsiveWidths = config('artlink.uploads.responsive_widths', [320, 640, 1200]);

        [$finalW, $finalH] = $this->saveVariant($gdSource, $inspected['width'], $inspected['height'], $displayWidth, $paths['display_disk'], $outExt);
        $this->saveVariant($gdSource, $inspected['width'], $inspected['height'], $thumbWidth, $paths['thumb_disk'], $outExt);

        // Generate responsive multi-size variants preserving exact aspect-ratio (no upscaling)
        $eligibleWidths = array_values(array_filter(
            $responsiveWidths,
            static fn (int $w): bool => $w <= $inspected['width'] || $w === min($responsiveWidths),
        ));
        $allocatedVariants = $this->storage->allocateResponsivePaths($paths['month_rel'], $paths['base_name'], $outExt, $eligibleWidths);
        $savedVariants = [];
        foreach ($allocatedVariants as $widthKey => $vPath) {
            $this->saveVariant($gdSource, $inspected['width'], $inspected['height'], $widthKey, $vPath['disk'], $outExt);
            @chmod($vPath['disk'], 0644);
            $savedVariants[$widthKey] = $vPath['rel'];
        }
        imagedestroy($gdSource);

        @chmod($paths['display_disk'], 0644);
        @chmod($paths['thumb_disk'], 0644);

        if ($paths['display_disk'] !== $sourceDisk) {
            @unlink($sourceDisk);
        }

        $srcset = $this->storage->resolveSrcset($paths['display_rel']);

        return new MediaAsset(
            path: $paths['display_rel'],
            thumbnailPath: $paths['thumb_rel'],
            mime: $outMime,
            size: (int) (filesize($paths['display_disk']) ?: $inspected['size']),
            width: $finalW,
            height: $finalH,
            compressed: true,
            variants: $savedVariants,
            srcset: $srcset,
            sizes: $this->sizes(),
        );
    }

    private function loadGdImage(string $path, string $mime): ?\GdImage
    {
        if (!extension_loaded('gd')) {
            return null;
        }

        $img = match ($mime) {
            'image/jpeg' => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($path) : false,
            'image/png'  => function_exists('imagecreatefrompng') ? @imagecreatefrompng($path) : false,
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default      => false,
        };

        return $img instanceof \GdImage ? $img : null;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function saveVariant(
        \GdImage $source,
        int $srcW,
        int $srcH,
        int $maxW,
        string $destination,
        string $ext,
    ): array {
        $targetW = $srcW > $maxW ? $maxW : $srcW;
        $targetH = $srcW > $maxW ? max(1, (int) round(($srcH / $srcW) * $targetW)) : $srcH;

        $canvas = imagecreatetruecolor($targetW, $targetH);
        if ($canvas === false) {
            throw new RuntimeException('Unable to allocate GD canvas.');
        }

        if ($ext === 'png' || $ext === 'webp') {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
        }

        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetW, $targetH, $srcW, $srcH);

        $saved = match ($ext) {
            'webp'  => imagewebp($canvas, $destination, (int) config('artlink.uploads.webp_quality', 80)),
            'png'   => imagepng($canvas, $destination, 7),
            default => imagejpeg($canvas, $destination, (int) config('artlink.uploads.jpeg_quality', 82)),
        };

        imagedestroy($canvas);
        if (!$saved) {
            throw new RuntimeException('Unable to write compressed media variant.');
        }

        return [$targetW, $targetH];
    }
}
