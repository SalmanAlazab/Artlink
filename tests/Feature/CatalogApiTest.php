<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalog\Models\Artwork;
use App\Modules\Catalog\Services\CatalogService;
use App\Modules\Contact\Jobs\ContactClickLogged;
use App\Modules\Designers\Models\Designer;
use App\Modules\Media\Jobs\ProcessArtworkMediaJob;
use Database\Seeders\ArtlinkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class CatalogApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ArtlinkSeeder::class);
    }

    public function test_artworks_api_enforces_max_per_page_locale_etag_and_sorting(): void
    {
        $response = $this->getJson('/api/v1/artworks?page=1&per_page=9999&sort=featured&lang=en');

        $response->assertOk()
            ->assertHeader('X-Request-ID')
            ->assertHeader('X-API-Version', 'v1')
            ->assertHeader('ETag')
            ->assertJsonPath('locale', 'en')
            ->assertJsonPath('direction', 'ltr')
            ->assertJsonPath('sort', 'featured')
            ->assertJsonPath('meta.per_page', CatalogService::MAX_PER_PAGE);

        $etag = (string) $response->headers->get('ETag');
        $this->withHeader('If-None-Match', $etag)
            ->getJson('/api/v1/artworks?page=1&per_page=9999&sort=featured&lang=en')
            ->assertStatus(304);
    }

    public function test_categories_api_supports_arabic_rtl_and_etag(): void
    {
        $response = $this->getJson('/api/v1/categories?lang=ar');

        $response->assertOk()
            ->assertHeader('ETag')
            ->assertHeader('X-API-Version', 'v1')
            ->assertJsonPath('locale', 'ar')
            ->assertJsonPath('direction', 'rtl');

        self::assertGreaterThanOrEqual(3, $response->json('count'));
    }

    public function test_contact_click_endpoint_validates_and_dispatches_contact_click_logged_job(): void
    {
        Queue::fake();

        $this->postJson('/api/v1/contact-clicks', [
            'designer_id'  => 1,
            'artwork_id'   => 1,
            'channel_type' => 'whatsapp',
            'locale'       => 'ar',
        ])->assertStatus(202)
            ->assertHeader('X-API-Version', 'v1')
            ->assertJsonPath('status', 'accepted');

        Queue::assertPushed(ContactClickLogged::class);

        $this->postJson('/api/v1/contact-clicks', [
            'designer_id'  => 0,
            'channel_type' => 'sms',
        ])->assertStatus(422);
    }

    public function test_artwork_observer_invalidates_versioned_cache_on_admin_update_and_archive(): void
    {
        // Warm cache
        $this->getJson('/api/v1/artworks?lang=en')->assertOk();
        $artwork = Artwork::query()->where('slug', 'qafilah-coffee-identity')->firstOrFail();

        // Update via isolated admin endpoint -> ArtworkObserver bumps catalog version key
        $this->withHeader('Authorization', 'Bearer test-admin-token')
            ->putJson("/api/admin/artworks/{$artwork->id}", [
                'title_en' => 'Updated Qafilah Brand',
            ])
            ->assertOk()
            ->assertJsonPath('cache_invalidated', true);

        $afterUpdate = $this->getJson('/api/v1/artworks?lang=en')->assertOk();
        self::assertContains('Updated Qafilah Brand', array_column($afterUpdate->json('data'), 'title'));

        // Archive artwork -> removed immediately from cached feed
        $this->withHeader('Authorization', 'Bearer test-admin-token')
            ->postJson("/api/admin/artworks/{$artwork->id}/archive")
            ->assertOk()
            ->assertJsonPath('status', 'archived');

        $afterArchive = $this->getJson('/api/v1/artworks?lang=en')->assertOk();
        self::assertNotContains('qafilah-coffee-identity', array_column($afterArchive->json('data'), 'slug'));
    }

    public function test_admin_designer_contacts_form_request_validates_and_invalidates_cache(): void
    {
        $designer = Designer::query()->where('slug', 'noura-alharbi')->firstOrFail();

        // Reject invalid phone & missing email
        $this->withHeader('Authorization', 'Bearer test-admin-token')
            ->putJson("/api/admin/designers/{$designer->id}/contacts", [
                'whatsapp' => '123',
            ])
            ->assertStatus(422);

        // Valid update refreshes WhatsApp link cleanly
        $this->withHeader('Authorization', 'Bearer test-admin-token')
            ->putJson("/api/admin/designers/{$designer->id}/contacts", [
                'whatsapp' => '+966 55 999 8877',
                'email'    => 'studio@artlink.example',
                'primary'  => 'whatsapp',
            ])
            ->assertOk()
            ->assertJsonPath('cache_invalidated', true);

        $feed = $this->getJson('/api/v1/artworks?lang=en')->assertOk();
        $firstLinks = $feed->json('data.0.contact_links') ?? [];
        $urls = array_column($firstLinks, 'url');
        self::assertTrue(
            collect($urls)->contains(static fn (string $u): bool => str_contains($u, 'https://wa.me/966559998877')),
            'Updated WhatsApp number must appear in refreshed catalog feed',
        );
    }

    public function test_cover_upload_dispatches_async_media_processing_job(): void
    {
        Queue::fake();

        $pngBytes = (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
            true,
        );
        $file = UploadedFile::fake()->createWithContent('cover.png', $pngBytes);

        $this->withHeader('Authorization', 'Bearer test-admin-token')
            ->post('/api/admin/artworks/qafilah-coffee-identity/cover', ['cover' => $file])
            ->assertStatus(202)
            ->assertJsonPath('processing_queued', true);

        Queue::assertPushed(ProcessArtworkMediaJob::class);
    }

    public function test_health_endpoint_checks_database_and_cache_with_request_id(): void
    {
        $this->withHeader('X-Request-ID', 'probe_req_123456')
            ->getJson('/health')
            ->assertOk()
            ->assertHeader('X-Request-ID', 'probe_req_123456')
            ->assertJsonPath('status', 'ready')
            ->assertJsonPath('checks.database.status', 'up')
            ->assertJsonPath('checks.cache.status', 'up');
    }

    public function test_public_web_storefront_switches_rtl_and_ltr_with_brand_logo(): void
    {
        $this->get('/?lang=ar')
            ->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee('/assets/logo-artlink.svg', false);

        $this->get('/?lang=en')
            ->assertOk()
            ->assertSee('dir="ltr"', false)
            ->assertSee('/assets/logo-artlink.svg', false);
    }
}
