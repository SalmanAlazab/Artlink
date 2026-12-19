<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Media\Services\MediaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Audits consistency between dbo.artworks cover_image_path records in SQL Server
 * and physical files / responsive variants / CDN URLs.
 *
 * Usage:
 *   php artisan artlink:media-audit
 *   php artisan artlink:media-audit --check-cdn --strict
 */
final class ArtlinkMediaAuditCommand extends Command
{
    protected $signature = 'artlink:media-audit
        {--check-cdn : Also issue lightweight HEAD requests for https:// CDN cover URLs}
        {--strict : Exit with failure code if any published artwork has a missing or corrupted media file}';

    protected $description = 'Verify integrity and consistency between SQL Server artwork records and stored/CDN media files.';

    public function handle(MediaService $media): int
    {
        if (!Schema::hasTable('artworks')) {
            $this->error('Table "artworks" does not exist.');
            return self::FAILURE;
        }

        $checked = 0;
        $missing = 0;
        $missingVariants = 0;
        $checkCdn = (bool) $this->option('check-cdn');

        DB::table('artworks')
            ->select(['id', 'slug', 'cover_image_path'])
            ->where('is_published', true)
            ->orderBy('id')
            ->chunkById(100, function ($rows) use ($media, $checkCdn, &$checked, &$missing, &$missingVariants): void {
                foreach ($rows as $row) {
                    $checked++;
                    $path = (string) $row->cover_image_path;

                    if (str_starts_with($path, 'https://')) {
                        if ($checkCdn) {
                            try {
                                $resp = Http::timeout(2.5)->connectTimeout(1.5)->head($path);
                                if (!$resp->successful()) {
                                    $this->warn("[MISSING_CDN] artwork #{$row->id} ({$row->slug}): HTTP {$resp->status()} -> {$path}");
                                    $missing++;
                                }
                            } catch (Throwable $e) {
                                $this->warn("[CDN_ERROR] artwork #{$row->id} ({$row->slug}): {$e->getMessage()}");
                                $missing++;
                            }
                        }
                        continue;
                    }

                    $report = $media->verifyIntegrity($path);
                    if (!$report['exists'] || !$report['readable']) {
                        $this->warn("[MISSING_FILE] artwork #{$row->id} ({$row->slug}): {$path}");
                        $missing++;
                        continue;
                    }

                    if (str_starts_with($path, '/uploads/artworks/') && $report['variants_count'] === 0) {
                        $missingVariants++;
                    }
                }
            });

        $this->info("Media Audit Complete: checked={$checked}, missing_or_corrupt={$missing}, uploads_without_srcset={$missingVariants}.");

        if ($this->option('strict') && $missing > 0) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
