<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Contact\Jobs\ContactClickLogged;
use App\Modules\Media\Jobs\ProcessArtworkMediaJob;
use App\Support\CacheVersionManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CacheStampedeAndQueueTest extends TestCase
{
    use RefreshDatabase;

    public function test_cache_ttl_jitter_stays_within_configured_bounds(): void
    {
        /** @var CacheVersionManager $manager */
        $manager = $this->app->make(CacheVersionManager::class);

        for ($i = 0; $i < 25; $i++) {
            $jittered = $manager->applyJitter(100, 15);
            self::assertGreaterThanOrEqual(85, $jittered);
            self::assertLessThanOrEqual(115, $jittered);
        }

        self::assertSame(100, $manager->applyJitter(100, 0));
    }

    public function test_media_and_analytics_jobs_define_exponential_backoff_and_max_exceptions(): void
    {
        $mediaJob = new ProcessArtworkMediaJob('qafilah-coffee-identity', '/uploads/artworks/2026/12/a.png', 'req_1');
        self::assertSame('media', $mediaJob->queue);
        self::assertSame(2, $mediaJob->maxExceptions);
        self::assertSame([10, 30, 90], $mediaJob->backoff());

        $clickJob = new ContactClickLogged(1, 1, 'whatsapp', 'ar', hash('sha256', 'ip'), 'req_2');
        self::assertSame('analytics', $clickJob->queue);
        self::assertSame(2, $clickJob->maxExceptions);
        self::assertSame([5, 15, 45], $clickJob->backoff());
    }

    public function test_queue_monitor_command_reports_and_alerts_on_failed_jobs_threshold(): void
    {
        $this->artisan('artlink:queue-monitor', ['--alert-threshold' => 2])->assertExitCode(0);

        // Insert 2 quarantined non-retryable failed jobs to verify alert threshold trigger
        DB::table('failed_jobs')->insert([
            [
                'uuid'       => '11111111-1111-1111-1111-111111111111',
                'connection' => 'redis',
                'queue'      => 'media',
                'payload'    => '{}',
                'exception'  => 'InvalidArgumentException: Unsupported image format.',
                'failed_at'  => now(),
            ],
            [
                'uuid'       => '22222222-2222-2222-2222-222222222222',
                'connection' => 'redis',
                'queue'      => 'analytics',
                'payload'    => '{}',
                'exception'  => 'InvalidArgumentException: malformed payload',
                'failed_at'  => now(),
            ],
        ]);

        // Reaching alert-threshold=2 must exit non-zero for monitoring alerts
        $this->artisan('artlink:queue-monitor', ['--alert-threshold' => 2])->assertExitCode(1);
    }
}
