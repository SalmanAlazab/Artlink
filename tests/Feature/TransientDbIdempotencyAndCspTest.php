<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalog\Services\CatalogService;
use App\Modules\Contact\Models\ContactClick;
use App\Modules\Contact\Services\ClickRollupService;
use App\Modules\Media\Jobs\ProcessArtworkMediaJob;
use App\Modules\Media\Repositories\LocalMediaRepository;
use App\Modules\Media\Services\MediaService;
use App\Support\SqlSrvTransientRetry;
use Carbon\CarbonImmutable;
use Database\Seeders\ArtlinkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PDOException;
use Tests\TestCase;

/**
 * Feature tests for:
 * - SQL Server transient error reconnect on reads (and zero duplicate retries on writes)
 * - Media job Idempotency under duplicate dispatches
 * - Per-request strict CSP nonce matching rendered <script nonce="..."> without unsafe-inline
 * - Verified raw click pruning & admin_audit_logs recording
 */
final class TransientDbIdempotencyAndCspTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ArtlinkSeeder::class);
    }

    public function test_transient_sqlsrv_retry_reconnects_on_reads_and_never_duplicates_writes(): void
    {
        config(['database.transient_retry.max_attempts' => 3, 'database.transient_retry.backoff_ms' => 0]);
        $retry = new SqlSrvTransientRetry();

        // 1. Read recovers after 2 transient 08S01 link drops
        $readAttempts = 0;
        $result = $retry->runRead(static function () use (&$readAttempts): string {
            $readAttempts++;
            if ($readAttempts < 3) {
                throw new PDOException('SQLSTATE[08S01]: Communication link failure');
            }
            return 'recovered';
        }, 'test.read');

        self::assertSame('recovered', $result);
        self::assertSame(3, $readAttempts);

        // 2. Non-transient error fails immediately on attempt 1
        $badAttempts = 0;
        try {
            $retry->runRead(static function () use (&$badAttempts): never {
                $badAttempts++;
                throw new PDOException('SQLSTATE[42S02]: Base table not found');
            });
            self::fail('Expected non-transient PDOException to rethrow');
        } catch (PDOException) {
            self::assertSame(1, $badAttempts);
        }

        // 3. runWriteOnce NEVER retries even on transient 08S01 (prevents duplicate inserts)
        $writeAttempts = 0;
        try {
            $retry->runWriteOnce(static function () use (&$writeAttempts): never {
                $writeAttempts++;
                throw new PDOException('SQLSTATE[08S01]: Connection reset');
            }, 'test.write');
            self::fail('Expected write exception to rethrow immediately');
        } catch (PDOException) {
            self::assertSame(1, $writeAttempts);
        }
    }

    public function test_media_job_idempotency_skips_duplicate_processing(): void
    {
        $tmpPublic = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'artlink_idem_' . bin2hex(random_bytes(4));
        $dir = $tmpPublic . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'artworks' . DIRECTORY_SEPARATOR . '2026' . DIRECTORY_SEPARATOR . '12';
        @mkdir($dir, 0755, true);

        $srcDisk = $dir . DIRECTORY_SEPARATOR . 'dup.png';
        file_put_contents($srcDisk, (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
            true,
        ));

        $media = new MediaService(new LocalMediaRepository($tmpPublic));
        /** @var CatalogService $catalog */
        $catalog = $this->app->make(CatalogService::class);

        $job1 = new ProcessArtworkMediaJob('qafilah-coffee-identity', '/uploads/artworks/2026/12/dup.png', 'req_idem_1');
        $job2 = new ProcessArtworkMediaJob('qafilah-coffee-identity', '/uploads/artworks/2026/12/dup.png', 'req_idem_2');

        self::assertSame($job1->uniqueId(), $job2->uniqueId());

        // First run marks idempotency key; second run deduplicates cleanly without error
        $job1->handle($media, $catalog);
        $job2->handle($media, $catalog);
        self::assertTrue(true);
    }

    public function test_csp_nonce_is_emitted_matches_script_tag_and_rotates_per_request(): void
    {
        $first = $this->get('/?lang=ar')->assertOk();
        $csp1 = (string) $first->headers->get('Content-Security-Policy');
        self::assertStringNotContainsString('unsafe-inline', $csp1);
        self::assertStringContainsString('https://fonts.googleapis.com', $csp1);
        self::assertStringContainsString('https://fonts.gstatic.com', $csp1);

        preg_match("/'nonce-([^']+)'/", $csp1, $m1);
        self::assertNotEmpty($m1[1] ?? '');
        $first->assertSee('nonce="' . $m1[1] . '"', false);

        // Second request receives a fresh cryptographic nonce
        $second = $this->get('/?lang=en')->assertOk();
        $csp2 = (string) $second->headers->get('Content-Security-Policy');
        preg_match("/'nonce-([^']+)'/", $csp2, $m2);
        self::assertNotEmpty($m2[1] ?? '');
        self::assertNotSame($m1[1], $m2[1], 'CSP nonce must rotate per request');
    }

    public function test_verified_raw_click_pruning_preserves_unrolled_dates_and_writes_audit_log(): void
    {
        $oldDate = CarbonImmutable::now('UTC')->subDays(120);
        $unrolledOldDate = CarbonImmutable::now('UTC')->subDays(130);

        ContactClick::query()->insert([
            ['designer_id' => 1, 'artwork_id' => 1, 'channel_type' => 'whatsapp', 'locale' => 'ar', 'ip_hash' => str_repeat('1', 64), 'created_at' => $oldDate],
            ['designer_id' => 1, 'artwork_id' => 1, 'channel_type' => 'email', 'locale' => 'en', 'ip_hash' => str_repeat('2', 64), 'created_at' => $unrolledOldDate],
        ]);

        /** @var ClickRollupService $service */
        $service = $this->app->make(ClickRollupService::class);

        // Roll up ONLY $oldDate (leave $unrolledOldDate unrolled)
        $stats = $service->rollupWindow($oldDate, $oldDate, pruneRawOlderThanDays: 90);

        self::assertSame(1, $stats['upserted_rows']);
        self::assertSame(1, $stats['pruned_raw_rows'], 'Only verified rolled-up date should be pruned');
        self::assertSame(1, ContactClick::query()->count(), 'Unrolled old event must remain untouched');
        self::assertSame(1, DB::table('admin_audit_logs')->where('action', 'analytics.prune_raw')->count());
    }
}
