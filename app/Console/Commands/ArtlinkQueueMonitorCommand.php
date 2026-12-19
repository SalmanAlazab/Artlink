<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Operational monitor & bounded safe-batch retry command for failed_jobs.
 * Usage:
 *   php artisan artlink:queue-monitor
 *   php artisan artlink:queue-monitor --retry-queue=analytics --max-batch=15
 */
final class ArtlinkQueueMonitorCommand extends Command
{
    public const HARD_MAX_BATCH = 50;

    protected $signature = 'artlink:queue-monitor
        {--retry-queue= : Retry failed jobs for a specific queue (media, analytics, or all)}
        {--max-batch=20 : Maximum number of failed jobs to retry per execution (hard cap: 50)}
        {--alert-threshold=25 : Exit non-zero if total failed jobs reach or exceed this threshold}';

    protected $description = 'Inspect failed_jobs grouped by queue and safely retry bounded batches without overloading workers.';

    /** Non-retryable error signatures that should stay quarantined in failed_jobs */
    private const NON_RETRYABLE_SIGNATURES = [
        'InvalidArgumentException',
        'Unsupported image format',
        'Suspicious script payload',
        'FOREIGN KEY constraint',
    ];

    public function handle(): int
    {
        if (!Schema::hasTable('failed_jobs')) {
            $this->error('Table "failed_jobs" does not exist. Run php artisan migrate first.');
            return self::FAILURE;
        }

        $counts = DB::table('failed_jobs')
            ->selectRaw('queue, COUNT(1) AS total, MIN(failed_at) AS oldest_failure')
            ->groupBy('queue')
            ->orderBy('queue')
            ->get();

        $totalFailed = 0;
        $rows = [];
        foreach ($counts as $row) {
            $cnt = (int) $row->total;
            $totalFailed += $cnt;
            $rows[] = [(string) $row->queue, $cnt, (string) $row->oldest_failure];
        }

        if ($rows === []) {
            $this->info('No failed jobs found across media/analytics/default queues.');
        } else {
            $this->table(['Queue', 'Failed Count', 'Oldest Failure'], $rows);
        }

        $retryQueue = trim((string) ($this->option('retry-queue') ?? ''));
        $retried = 0;
        $skipped = 0;

        if ($retryQueue !== '') {
            $batchLimit = max(1, min(self::HARD_MAX_BATCH, (int) $this->option('max-batch')));
            $query = DB::table('failed_jobs')
                ->select(['uuid', 'queue', 'exception'])
                ->orderBy('id');

            if ($retryQueue !== 'all') {
                $query->where('queue', $retryQueue);
            }

            $candidates = $query->limit($batchLimit)->get();
            foreach ($candidates as $job) {
                $exceptionText = (string) $job->exception;
                if ($this->isNonRetryable($exceptionText)) {
                    $skipped++;
                    continue;
                }

                Artisan::call('queue:retry', ['id' => [(string) $job->uuid]]);
                $retried++;
            }

            Log::info('queue.monitor.retry_batch', [
                'target_queue' => $retryQueue,
                'batch_limit'  => $batchLimit,
                'retried'      => $retried,
                'skipped'      => $skipped,
            ]);

            $this->info("Safe retry batch complete: retried={$retried}, skipped_non_retryable={$skipped}, max_batch={$batchLimit}.");
        }

        $remaining = max(0, $totalFailed - $retried);
        $threshold = max(1, (int) $this->option('alert-threshold'));
        if ($remaining >= $threshold) {
            $this->error("ALERT: Remaining failed jobs ({$remaining}) reached alert threshold ({$threshold}).");
            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function isNonRetryable(string $exceptionText): bool
    {
        foreach (self::NON_RETRYABLE_SIGNATURES as $needle) {
            if (str_contains($exceptionText, $needle)) {
                return true;
            }
        }
        return false;
    }
}
