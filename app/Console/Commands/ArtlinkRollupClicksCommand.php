<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Contact\Services\ClickRollupService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Periodic click analytics rollup command:
 *   php artisan artlink:rollup-clicks --days=2
 *   php artisan artlink:rollup-clicks --date=2026-12-19 --prune-days=90
 */
final class ArtlinkRollupClicksCommand extends Command
{
    protected $signature = 'artlink:rollup-clicks
        {--date= : Specific UTC date (YYYY-MM-DD) to aggregate}
        {--days=2 : Number of recent UTC days to aggregate when --date is omitted}
        {--prune-days=0 : Optionally delete raw contact_clicks older than N days after rollup}';

    protected $description = 'Aggregate raw contact_clicks into daily rollups and optionally prune aged raw rows.';

    public function handle(ClickRollupService $rollups): int
    {
        $specificDate = trim((string) ($this->option('date') ?? ''));
        if ($specificDate !== '') {
            $from = CarbonImmutable::parse($specificDate, 'UTC');
            $to = $from;
        } else {
            $days = max(1, min(90, (int) $this->option('days')));
            $to = CarbonImmutable::now('UTC');
            $from = $to->subDays($days - 1);
        }

        $pruneDays = max(0, (int) $this->option('prune-days'));
        $stats = $rollups->rollupWindow($from, $to, $pruneDays);

        $this->info(sprintf(
            'Rollup complete (%s .. %s): upserted=%d, pruned_raw=%d.',
            $stats['from_date'],
            $stats['to_date'],
            $stats['upserted_rows'],
            $stats['pruned_raw_rows'],
        ));

        return self::SUCCESS;
    }
}
