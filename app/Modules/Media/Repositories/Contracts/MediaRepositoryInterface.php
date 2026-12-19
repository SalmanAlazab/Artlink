<?php

declare(strict_types=1);

namespace App\Modules\Media\Repositories\Contracts;

interface MediaRepositoryInterface
{
    /**
     * @return array{
     *     base_name: string,
     *     month_rel: string,
     *     display_rel: string,
     *     thumb_rel: string,
     *     display_disk: string,
     *     thumb_disk: string
     * }
     */
    public function allocatePaths(string $extension): array;

    /**
     * Allocate responsive width variant paths (e.g., 320w, 640w, 1200w) alongside a stored asset.
     *
     * @param list<int> $widths
     * @return array<int, array{rel: string, disk: string}>
     */
    public function allocateResponsivePaths(string $monthRel, string $baseName, string $extension, array $widths): array;

    public function toDiskPath(string $relativePath): string;

    public function resolveSafeUrl(?string $path, string $fallback = '/assets/images/placeholder-artwork.svg'): string;

    public function resolveThumbnailUrl(?string $path, string $fallback = '/assets/images/placeholder-artwork.svg'): string;

    /**
     * Build an HTML srcset string for all existing responsive variants of a stored artwork image.
     */
    public function resolveSrcset(?string $path): string;

    /**
     * Verify physical file existence, readability, non-zero byte length, and SHA-256 checksum.
     *
     * @return array{exists: bool, readable: bool, size: int, sha256: ?string, variants_count: int}
     */
    public function verifyStoredIntegrity(string $relativePath): array;

    /**
     * Safely delete an uploaded asset and its associated thumbs/ and responsive variants/ files.
     * Refuses to delete anything outside /uploads/artworks/.
     */
    public function deleteAssetWithVariants(string $relativePath): int;

    /**
     * List all primary uploaded asset relative paths under /uploads/artworks/ older than $minAgeMinutes.
     *
     * @return list<string>
     */
    public function listUploadedAssetsOlderThan(int $minAgeMinutes): array;
}
