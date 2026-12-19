<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalog\Services\CatalogService;
use App\Modules\Contact\Jobs\ContactClickLogged;
use App\Modules\Contact\Models\ContactClick;
use App\Modules\Media\Jobs\ProcessArtworkMediaJob;
use Database\Seeders\ArtlinkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * End-to-end integration tests for GET /api/v1/artworks and POST /api/v1/contact-clicks,
 * verifying search, sorting, MAX_PER_PAGE, ETag/304, queue isolation (analytics vs media), and persistence.
 */
final class ArtworksAndClicksIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ArtlinkSeeder::class);
    }

    public function test_artworks_search_sort_simple_pagination_max_per_page_and_304(): void
    {
        // 1. Search (Arabic & English) + wildcard safety + MAX_PER_PAGE clamping
        $searchRes = $this->getJson('/api/v1/artworks?q=قافلة&sort=featured&page=1&per_page=999&lang=ar');
        $searchRes->assertOk()
            ->assertHeader('ETag')
            ->assertHeader('X-Request-ID')
            ->assertHeader('Server-Timing')
            ->assertJsonPath('locale', 'ar')
            ->assertJsonPath('direction', 'rtl')
            ->assertJsonPath('sort', 'featured')
            ->assertJsonPath('meta.per_page', CatalogService::MAX_PER_PAGE)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'qafilah-coffee-identity');

        // Verify Vary header includes Accept-Language
        self::assertStringContainsString('Accept-Language', (string) $searchRes->headers->get('Vary'));

        // 2. Conditional 304 Not Modified via ETag
        $etag = (string) $searchRes->headers->get('ETag');
        $this->withHeader('If-None-Match', $etag)
            ->getJson('/api/v1/artworks?q=قافلة&sort=featured&page=1&per_page=999&lang=ar')
            ->assertStatus(304);

        // 3. Lightweight simplePaginate mode (no total_items/COUNT(*) overhead)
        $simpleRes = $this->getJson('/api/v1/artworks?pagination=simple&page=1&per_page=2&sort=latest&lang=en');
        $simpleRes->assertOk()
            ->assertJsonPath('meta.mode', 'simple')
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonCount(2, 'data');

        // 4. Escaped LIKE wildcard '%' should not match all rows
        $wildcardRes = $this->getJson('/api/v1/artworks?q=%25&lang=en');
        $wildcardRes->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_contact_clicks_dispatches_to_analytics_queue_and_persists_when_processed(): void
    {
        Queue::fake();

        $this->postJson('/api/v1/contact-clicks', [
            'designer_id'  => 1,
            'artwork_id'   => 1,
            'channel_type' => 'email',
            'locale'       => 'en',
        ])->assertStatus(202)
            ->assertJsonPath('status', 'accepted');

        Queue::assertPushedOn('analytics', ContactClickLogged::class, static function (ContactClickLogged $job): bool {
            return $job->designerId === 1
                && $job->artworkId === 1
                && $job->channelType === 'email'
                && $job->locale === 'en'
                && strlen($job->ipHash) === 64;
        });

        // Execute the job directly to verify DB insert
        $job = new ContactClickLogged(
            designerId: 1,
            artworkId: 1,
            channelType: 'whatsapp',
            locale: 'ar',
            ipHash: hash('sha256', 'test-ip'),
            requestId: 'req_integration_1',
        );
        $this->app->call([$job, 'handle']);

        self::assertSame(1, ContactClick::query()->where('designer_id', 1)->where('channel_type', 'whatsapp')->count());
    }

    public function test_media_upload_dispatches_to_isolated_media_queue(): void
    {
        Queue::fake();

        $pngBytes = (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
            true,
        );
        $file = UploadedFile::fake()->createWithContent('sample.png', $pngBytes);

        $this->withHeader('Authorization', 'Bearer test-admin-token')
            ->post('/api/admin/artworks/qafilah-coffee-identity/cover', ['cover' => $file])
            ->assertStatus(202);

        Queue::assertPushedOn('media', ProcessArtworkMediaJob::class);
    }

    public function test_artlink_preflight_command_succeeds_on_migrated_database(): void
    {
        $this->artisan('artlink:preflight')->assertExitCode(0);
    }
}
