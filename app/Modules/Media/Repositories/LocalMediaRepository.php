<?php

declare(strict_types=1);

namespace App\Modules\Media\Repositories;

use App\Modules\Media\Repositories\Contracts\MediaRepositoryInterface;
use RuntimeException;

/**
 * Local & CDN-prefixed media repository supporting responsive srcset variants
 * and physical file integrity verification under public/uploads/artworks/YYYY/MM/.
 */
final class LocalMediaRepository implements MediaRepositoryInterface
{
    public const DEFAULT_PLACEHOLDER = '/assets/images/placeholder-artwork.svg';

    private readonly string $publicDir;
    private readonly string $cdnBaseUrl;

    public function __construct(?string $publicDir = null, ?string $cdnBaseUrl = null)
    {
        $this->publicDir = rtrim($publicDir ?? public_path(), DIRECTORY_SEPARATOR);
        $configuredCdn = $cdnBaseUrl ?? (string) config('artlink.uploads.cdn_url', '');
        $this->cdnBaseUrl = rtrim(trim($configuredCdn), '/');
    }

    public function allocatePaths(string $extension): array
    {
        $baseName = bin2hex(random_bytes(16));
        $monthRel = '/uploads/artworks/' . gmdate('Y/m');
        $thumbRel = $monthRel . '/thumbs';

        $displayDir = $this->publicDir . str_replace('/', DIRECTORY_SEPARATOR, $monthRel);
        $thumbDir = $this->publicDir . str_replace('/', DIRECTORY_SEPARATOR, $thumbRel);

        $this->ensureDirectory($displayDir);
        $this->ensureDirectory($thumbDir);

        return [
            'base_name'    => $baseName,
            'month_rel'    => $monthRel,
            'display_rel'  => $monthRel . '/' . $baseName . '.' . $extension,
            'thumb_rel'    => $thumbRel . '/' . $baseName . '.' . $extension,
            'display_disk' => $displayDir . DIRECTORY_SEPARATOR . $baseName . '.' . $extension,
            'thumb_disk'   => $thumbDir . DIRECTORY_SEPARATOR . $baseName . '.' . $extension,
        ];
    }

    public function allocateResponsivePaths(string $monthRel, string $baseName, string $extension, array $widths): array
    {
        $variantsRelDir = rtrim($monthRel, '/') . '/variants';
        $variantsDiskDir = $this->publicDir . str_replace('/', DIRECTORY_SEPARATOR, $variantsRelDir);
        $this->ensureDirectory($variantsDiskDir);

        $allocated = [];
        foreach ($widths as $width) {
            $w = max(64, (int) $width);
            $fileName = "{$baseName}-{$w}w.{$extension}";
            $allocated[$w] = [
                'rel'  => $variantsRelDir . '/' . $fileName,
                'disk' => $variantsDiskDir . DIRECTORY_SEPARATOR . $fileName,
            ];
        }

        return $allocated;
    }

    public function toDiskPath(string $relativePath): string
    {
        $normalized = '/' . ltrim(str_replace('\\', '/', trim($relativePath)), '/');
        return $this->publicDir . str_replace('/', DIRECTORY_SEPARATOR, $normalized);
    }

    public function resolveSafeUrl(?string $path, string $fallback = self::DEFAULT_PLACEHOLDER): string
    {
        if ($path === null) {
            return $fallback;
        }

        $trimmed = trim($path);
        if ($trimmed === '') {
            return $fallback;
        }

        if (str_starts_with($trimmed, 'https://')) {
            return filter_var($trimmed, FILTER_VALIDATE_URL) !== false ? $trimmed : $fallback;
        }

        if (str_contains($trimmed, '://') || str_contains($trimmed, '..') || str_contains($trimmed, "\0")) {
            return $fallback;
        }

        $normalized = '/' . ltrim(str_replace('\\', '/', $trimmed), '/');
        if (!str_starts_with($normalized, '/assets/') && !str_starts_with($normalized, '/uploads/')) {
            return $fallback;
        }

        $diskPath = $this->publicDir . str_replace('/', DIRECTORY_SEPARATOR, $normalized);
        if (!is_file($diskPath)) {
            return $fallback;
        }

        return $this->applyCdnPrefix($normalized);
    }

    public function resolveThumbnailUrl(?string $path, string $fallback = self::DEFAULT_PLACEHOLDER): string
    {
        $resolved = $this->resolveSafeUrl($path, $fallback);
        $relative = $this->stripCdnPrefix($resolved);

        if (!str_starts_with($relative, '/uploads/artworks/')) {
            return $resolved;
        }

        $lastSlash = strrpos($relative, '/');
        if ($lastSlash === false) {
            return $resolved;
        }

        $thumbRel = substr($relative, 0, $lastSlash) . '/thumbs/' . substr($relative, $lastSlash + 1);
        $thumbDisk = $this->publicDir . str_replace('/', DIRECTORY_SEPARATOR, $thumbRel);

        return is_file($thumbDisk) ? $this->applyCdnPrefix($thumbRel) : $resolved;
    }

    public function resolveSrcset(?string $path): string
    {
        if ($path === null || trim($path) === '') {
            return '';
        }

        $relative = $this->stripCdnPrefix(trim($path));
        if (!str_starts_with($relative, '/uploads/artworks/')) {
            return '';
        }

        $dir = dirname($relative);
        $baseName = pathinfo($relative, PATHINFO_FILENAME);
        $ext = pathinfo($relative, PATHINFO_EXTENSION);
        if ($baseName === '' || $ext === '') {
            return '';
        }

        /** @var list<int> $widths */
        $widths = config('artlink.uploads.responsive_widths', [320, 640, 1200]);
        $entries = [];

        foreach ($widths as $w) {
            $variantRel = "{$dir}/variants/{$baseName}-{$w}w.{$ext}";
            $variantDisk = $this->toDiskPath($variantRel);
            if (is_file($variantDisk)) {
                $entries[] = $this->applyCdnPrefix($variantRel) . " {$w}w";
            }
        }

        return implode(', ', $entries);
    }

    public function verifyStoredIntegrity(string $relativePath): array
    {
        $clean = $this->stripCdnPrefix(trim($relativePath));
        if (str_starts_with($clean, 'https://')) {
            return [
                'exists'         => true,
                'readable'       => true,
                'size'           => 0,
                'sha256'         => null,
                'variants_count' => 0,
            ];
        }

        $disk = $this->toDiskPath($clean);
        if (!is_file($disk)) {
            return [
                'exists'         => false,
                'readable'       => false,
                'size'           => 0,
                'sha256'         => null,
                'variants_count' => 0,
            ];
        }

        $readable = is_readable($disk);
        $size = (int) (filesize($disk) ?: 0);
        $sha = ($readable && $size > 0) ? (hash_file('sha256', $disk) ?: null) : null;

        $srcset = $this->resolveSrcset($clean);
        $variantsCount = $srcset !== '' ? count(explode(', ', $srcset)) : 0;

        return [
            'exists'         => true,
            'readable'       => $readable && $size > 0,
            'size'           => $size,
            'sha256'         => $sha,
            'variants_count' => $variantsCount,
        ];
    }

    public function deleteAssetWithVariants(string $relativePath): int
    {
        $clean = $this->stripCdnPrefix(trim($relativePath));
        if (!str_starts_with($clean, '/uploads/artworks/') || str_contains($clean, '..')) {
            return 0;
        }

        $deleted = 0;
        $mainDisk = $this->toDiskPath($clean);
        if (is_file($mainDisk) && @unlink($mainDisk)) {
            $deleted++;
        }

        $dir = dirname($clean);
        $fileName = basename($clean);
        $baseName = pathinfo($clean, PATHINFO_FILENAME);
        $ext = pathinfo($clean, PATHINFO_EXTENSION);

        $thumbDisk = $this->toDiskPath("{$dir}/thumbs/{$fileName}");
        if (is_file($thumbDisk) && @unlink($thumbDisk)) {
            $deleted++;
        }

        /** @var list<int> $widths */
        $widths = config('artlink.uploads.responsive_widths', [320, 640, 1200]);
        foreach ($widths as $w) {
            $variantDisk = $this->toDiskPath("{$dir}/variants/{$baseName}-{$w}w.{$ext}");
            if (is_file($variantDisk) && @unlink($variantDisk)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    public function listUploadedAssetsOlderThan(int $minAgeMinutes): array
    {
        $baseDir = $this->toDiskPath('/uploads/artworks');
        if (!is_dir($baseDir)) {
            return [];
        }

        $cutoff = time() - (max(0, $minAgeMinutes) * 60);
        $assets = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($baseDir, \FilesystemIterator::SKIP_DOTS),
        );

        /** @var \SplFileInfo $fileInfo */
        foreach ($iterator as $fileInfo) {
            if (!$fileInfo->isFile()) {
                continue;
            }
            $name = $fileInfo->getFilename();
            if ($name === '.gitkeep' || $name === '.htaccess') {
                continue;
            }
            $full = str_replace('\\', '/', $fileInfo->getPathname());
            if (str_contains($full, '/thumbs/') || str_contains($full, '/variants/')) {
                continue;
            }
            if ($fileInfo->getMTime() > $cutoff) {
                continue;
            }

            $pubPrefix = str_replace('\\', '/', $this->publicDir);
            if (str_starts_with($full, $pubPrefix)) {
                $assets[] = substr($full, strlen($pubPrefix));
            }
        }

        return $assets;
    }

    private function applyCdnPrefix(string $relativePath): string
    {
        if ($this->cdnBaseUrl !== '' && str_starts_with($relativePath, '/uploads/')) {
            return $this->cdnBaseUrl . $relativePath;
        }

        return $relativePath;
    }

    private function stripCdnPrefix(string $url): string
    {
        if ($this->cdnBaseUrl !== '' && str_starts_with($url, $this->cdnBaseUrl)) {
            return substr($url, strlen($this->cdnBaseUrl));
        }

        return $url;
    }

    private function ensureDirectory(string $dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Unable to create upload destination directory.');
        }
    }
}
