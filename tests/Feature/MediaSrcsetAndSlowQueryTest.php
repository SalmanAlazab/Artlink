<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Media\Repositories\LocalMediaRepository;
use App\Modules\Media\Services\MediaService;
use Database\Seeders\ArtlinkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Feature tests for:
 * - Multi-filter API queries (category_id + designer_id)
 * - Responsive srcset/sizes generation preserving aspect ratio + artlink:media-audit
 * - Slow Query Logging with request_id and zero raw bindings
 * - Retry-After header emission on 429 RateLimiter responses
 */
final class MediaSrcsetAndSlowQueryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ArtlinkSeeder::class);
    }

    public function test_multi_filter_returns_matching_category_and_designer_with_sizes_metadata(): void
    {
        $res = $this->getJson('/api/v1/artworks?category_id=1&designer_id=1&lang=ar')
            ->assertOk()
            ->assertJsonPath('designer_id', 1)
            ->assertJsonPath('active_category.id', 1);

        $data = $res->json('data');
        self::assertNotEmpty($data);
        foreach ($data as $item) {
            self::assertSame(1, $item['category_id']);
            self::assertSame(1, $item['designer_id']);
            self::assertArrayHasKey('thumbnail_srcset', $item);
            self::assertArrayHasKey('thumbnail_sizes', $item);
        }
    }

    public function test_responsive_srcset_generation_preserves_aspect_ratio_and_passes_media_audit(): void
    {
        if (!extension_loaded('gd')) {
            self::markTestSkipped('ext-gd not installed in this environment.');
        }

        $tmpPublic = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'artlink_srcset_' . bin2hex(random_bytes(4));
        $uploadDir = $tmpPublic . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'artworks' . DIRECTORY_SEPARATOR . '2026' . DIRECTORY_SEPARATOR . '12';
        @mkdir($uploadDir, 0755, true);

        // Create a 1600x1000 (16:10) valid PNG source
        $srcDisk = $uploadDir . DIRECTORY_SEPARATOR . 'source.png';
        $img = imagecreatetruecolor(1600, 1000);
        imagepng($img, $srcDisk);
        imagedestroy($img);

        $repo = new LocalMediaRepository($tmpPublic);
        $media = new MediaService($repo);

        $asset = $media->compressStoredArtwork('/uploads/artworks/2026/12/source.png');
        self::assertNotNull($asset);
        self::assertTrue($asset->compressed);
        self::assertStringContainsString('320w', $asset->srcset);
        self::assertStringContainsString('640w', $asset->srcset);
        self::assertStringContainsString('1200w', $asset->srcset);
        self::assertSame(1600, $asset->width);
        self::assertSame(1000, $asset->height);

        // Verify stored file integrity report
        $integrity = $media->verifyIntegrity($asset->path);
        self::assertTrue($integrity['exists']);
        self::assertTrue($integrity['readable']);
        self::assertGreaterThanOrEqual(3, $integrity['variants_count']);

        // Run artlink:media-audit against seeded artworks
        $this->artisan('artlink:media-audit')->assertExitCode(0);
    }

    public function test_slow_query_logging_records_request_id_without_raw_bindings(): void
    {
        config(['database.slow_query_ms' => 0]);

        Log::shouldReceive('withContext')->zeroOrMoreTimes();
        Log::shouldReceive('info')->zeroOrMoreTimes();
        Log::shouldReceive('warning')
            ->atLeast()->once()
            ->withArgs(static function (string $message, array $context): bool {
                return $message === 'database.slow_query'
                    && isset($context['request_id'], $context['time_ms'], $context['bindings_count'], $context['sql'])
                    && !array_key_exists('bindings', $context);
            });

        $this->withHeader('X-Request-ID', 'req_slow_probe_01')
            ->getJson('/api/v1/artworks?q=coffee&lang=en')
            ->assertOk();
    }

    public function test_rate_limited_search_returns_retry_after_header(): void
    {
        config(['artlink.security.rate_limit_search' => 1]);

        $this->getJson('/api/v1/artworks?q=qafilah&lang=en')->assertOk();

        $throttled = $this->getJson('/api/v1/artworks?q=qafilah&lang=en');
        $throttled->assertStatus(429)
            ->assertHeader('Retry-After');
    }
}
