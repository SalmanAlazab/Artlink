<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Media\Services\MediaService;
use App\Support\AdminAuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Safely deletes orphaned/unreferenced files under public/uploads/artworks/ older than min-age-minutes.
 * Usage:
 *   php artisan artlink:media-cleanup --dry-run
 *   php artisan artlink:media-cleanup --min-age-minutes=60
 */
final class ArtlinkMediaCleanupCommand extends Command
{
    protected $signature = 'artlink:media-cleanup
        {--dry-run : List orphaned files without deleting}
        {--min-age-minutes=60 : Minimum file age in minutes to protect in-flight uploads}';

    protected $description = 'Remove orphaned artwork media files not referenced in SQL Server.';

    public function handle(MediaService $media, AdminAuditLogger $audit): int
    {
        $minAge = max(5, (int) $this->option('min-age-minutes'));
        $dryRun = (bool) $this->option('dry-run');

        /** @var list<string> $referenced */
        $referenced = DB::table('artworks')
            ->pluck('cover_image_path')
            ->map(static fn (mixed $p): string => (string) $p)
            ->all();

        $orphans = $media->findOrphanedUploads($referenced, $minAge);
        $removedFiles = 0;

        foreach ($orphans as $orphanPath) {
            if ($dryRun) {
                $this->line("[DRY-RUN] Would remove orphan: {$orphanPath}");
            } else {
                $removedFiles += $media->deleteSupersededAsset($orphanPath);
            }
        }

        if (!$dryRun && $removedFiles > 0) {
            $audit->record(
                actor: null,
                action: 'media.orphan_cleanup',
                targetType: 'uploads',
                metadata: [
                    'orphan_assets' => count($orphans),
                    'removed_files' => $removedFiles,
                    'min_age_min'   => $minAge,
                ],
            );
        }

        $this->info(sprintf(
            'Media cleanup complete (dry_run=%s): orphans_found=%d, files_removed=%d.',
            $dryRun ? 'true' : 'false',
            count($orphans),
            $removedFiles,
        ));

        return self::SUCCESS;
    }
}
