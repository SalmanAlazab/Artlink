<?php

declare(strict_types=1);

namespace App\Modules\Contact\Services;

use App\Modules\Contact\Models\ContactClickDailyRollup;
use App\Support\AdminAuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Aggregates raw contact_clicks into compact daily rollups (contact_click_daily_rollups)
 * and safely prunes aged raw events ONLY after verifying daily rollup completeness.
 */
final class ClickRollupService
{
    public function __construct(
        private readonly ?AdminAuditLogger $audit = null,
    ) {
    }

    /**
     * Idempotently aggregate raw contact_clicks for [$fromDate, $toDate] and optionally
     * prune verified raw events older than $pruneRawOlderThanDays.
     *
     * @return array{upserted_rows: int, pruned_raw_rows: int, verified_dates: int, from_date: string, to_date: string}
     */
    public function rollupWindow(
        CarbonImmutable $fromDate,
        CarbonImmutable $toDate,
        int $pruneRawOlderThanDays = 0,
    ): array {
        $startTs = $fromDate->startOfDay()->format('Y-m-d H:i:s');
        $endTs = $toDate->endOfDay()->format('Y-m-d H:i:s');

        $dateExpr = $this->dateExpression();
        $aggregated = DB::table('contact_clicks')
            ->selectRaw("{$dateExpr} AS metric_date, designer_id, COALESCE(artwork_id, 0) AS artwork_id, channel_type, locale, COUNT(1) AS clicks_count")
            ->whereBetween('created_at', [$startTs, $endTs])
            ->groupByRaw("{$dateExpr}, designer_id, COALESCE(artwork_id, 0), channel_type, locale")
            ->get();

        $upserted = 0;

        DB::transaction(static function () use ($aggregated, &$upserted): void {
            foreach ($aggregated as $row) {
                ContactClickDailyRollup::query()->updateOrCreate(
                    [
                        'metric_date'  => (string) $row->metric_date,
                        'designer_id'  => (int) $row->designer_id,
                        'artwork_id'   => (int) $row->artwork_id,
                        'channel_type' => (string) $row->channel_type,
                        'locale'       => (string) $row->locale,
                    ],
                    [
                        'clicks_count' => (int) $row->clicks_count,
                    ],
                );
                $upserted++;
            }
        });

        $pruned = 0;
        $verifiedDates = 0;
        if ($pruneRawOlderThanDays > 0) {
            [$pruned, $verifiedDates] = $this->pruneVerifiedRawClicks($pruneRawOlderThanDays);
        }

        return [
            'upserted_rows'   => $upserted,
            'pruned_raw_rows' => $pruned,
            'verified_dates'  => $verifiedDates,
            'from_date'       => $fromDate->toDateString(),
            'to_date'         => $toDate->toDateString(),
        ];
    }

    /**
     * Prune raw contact_clicks older than $retentionDays ONLY for dates confirmed present
     * in contact_click_daily_rollups (prevents data loss if a scheduled rollup was missed).
     *
     * @return array{0: int, 1: int} [prunedRows, verifiedDatesCount]
     */
    public function pruneVerifiedRawClicks(int $retentionDays): array
    {
        $cutoff = CarbonImmutable::now('UTC')->subDays(max(1, $retentionDays))->startOfDay();
        $cutoffTs = $cutoff->format('Y-m-d H:i:s');
        $dateExpr = $this->dateExpression();

        $candidateDates = DB::table('contact_clicks')
            ->selectRaw("DISTINCT {$dateExpr} AS metric_date")
            ->where('created_at', '<', $cutoffTs)
            ->pluck('metric_date')
            ->map(static fn (mixed $d): string => (string) $d)
            ->all();

        if ($candidateDates === []) {
            return [0, 0];
        }

        $rolledUpDates = DB::table('contact_click_daily_rollups')
            ->whereIn('metric_date', $candidateDates)
            ->distinct()
            ->pluck('metric_date')
            ->map(static fn (mixed $d): string => (string) $d)
            ->all();

        if ($rolledUpDates === []) {
            return [0, 0];
        }

        $pruned = 0;
        DB::transaction(function () use ($rolledUpDates, $dateExpr, &$pruned): void {
            foreach ($rolledUpDates as $verifiedDate) {
                $pruned += DB::table('contact_clicks')
                    ->whereRaw("{$dateExpr} = ?", [$verifiedDate])
                    ->delete();
            }
        });

        if ($pruned > 0) {
            $this->audit?->record(
                actor: null,
                action: 'analytics.prune_raw',
                targetType: 'contact_clicks',
                targetId: $cutoff->toDateString(),
                metadata: [
                    'pruned_rows'    => $pruned,
                    'verified_dates' => count($rolledUpDates),
                    'retention_days' => $retentionDays,
                ],
            );
        }

        return [$pruned, count($rolledUpDates)];
    }

    /**
     * Fetch fast pre-aggregated daily click metrics for admin reporting.
     *
     * @return list<array<string, mixed>>
     */
    public function summary(?int $designerId = null, int $days = 30): array
    {
        $clampedDays = max(1, min(365, $days));
        $since = CarbonImmutable::now('UTC')->subDays($clampedDays)->toDateString();

        $query = DB::table('contact_click_daily_rollups')
            ->select(['metric_date', 'designer_id', 'artwork_id', 'channel_type', 'locale', 'clicks_count'])
            ->where('metric_date', '>=', $since)
            ->orderByDesc('metric_date')
            ->orderByDesc('clicks_count')
            ->limit(200);

        if ($designerId !== null && $designerId > 0) {
            $query->where('designer_id', $designerId);
        }

        return $query->get()->map(static fn (object $row): array => [
            'metric_date'  => (string) $row->metric_date,
            'designer_id'  => (int) $row->designer_id,
            'artwork_id'   => (int) $row->artwork_id > 0 ? (int) $row->artwork_id : null,
            'channel_type' => (string) $row->channel_type,
            'locale'       => (string) $row->locale,
            'clicks_count' => (int) $row->clicks_count,
        ])->all();
    }

    private function dateExpression(): string
    {
        return DB::getDriverName() === 'sqlsrv' ? 'CONVERT(DATE, created_at)' : 'DATE(created_at)';
    }
}
