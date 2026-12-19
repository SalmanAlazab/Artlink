<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Media\Jobs\ProcessArtworkMediaJob;
use App\Modules\Media\Services\MediaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Selectively queues responsive srcset regeneration ONLY for artworks missing variants or needing re-encoding.
 * Usage:
 *   php artisan artlink:media-regenerate --limit=25
 *   php artisan artlink:media-regenerate --slug=qafilah-coffee-identity
 */
final class ArtlinkMediaRegenerateCommand extends Command
{
    protected $signature = 'artlink:media-regenerate
        {--slug= : Regenerate responsive variants for a single artwork slug}
        {--limit=25 : Maximum number of artworks to queue per run (cap: 100)}';

    protected $description = 'Selectively queue idempotent srcset/thumbnail regeneration for artworks with missing or outdated variants.';

    public function handle(MediaService $media): int
    {
        $limit = max(1, min(100, (int) $this->option('limit')));
        $slug = trim((string) ($this->option('slug') ?? ''));

        $query = DB::table('artworks')
            ->select(['id', 'slug', 'cover_image_path'])
            ->where('is_published', 1)
            ->orderByDesc('id');

        if ($slug !== '') {
            $query->where('slug', $slug);
        }

        $queued = 0;
        foreach ($query->limit($limit)->get() as $row) {
            $path = (string) $row->cover_image_path;
            if ($slug === '' && !$media->needsSrcsetRegeneration($path)) {
                continue;
            }

            dispatch(new ProcessArtworkMediaJob(
                artworkSlug: (string) $row->slug,
                sourceRelativePath: $path,
                requestId: 'regen_' . bin2hex(random_bytes(6)),
            ));
            $queued++;
        }

        $this->info("Selective media regeneration queued: {$queued} artwork(s).");
        return self::SUCCESS;
    }
}
