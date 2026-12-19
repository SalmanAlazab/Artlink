<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalog\Models\Artwork;
use App\Modules\Contact\Models\ContactClick;
use App\Modules\Contact\Models\ContactClickDailyRollup;
use App\Modules\Contact\Services\ContactLinkService;
use App\Support\CacheVersionManager;
use Database\Seeders\ArtlinkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Feature tests covering:
 * - Daily contact click rollups & idempotency
 * - Request Size Guard (413 Content Too Large before controller/job execution)
 * - Granular RBAC (super_admin vs catalog_editor vs analytics_viewer) & route isolation
 * - Header Integrity spoofing rejection (400 Bad Request)
 * - Stale-While-Revalidate cache envelope & masked ContactLinkService rejection logs
 */
final class RbacRollupAndSizeGuardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ArtlinkSeeder::class);
    }

    public function test_daily_click_rollups_aggregate_idempotently_and_serve_admin_analytics(): void
    {
        $now = now()->utc();
        ContactClick::query()->insert([
            ['designer_id' => 1, 'artwork_id' => 1, 'channel_type' => 'whatsapp', 'locale' => 'ar', 'ip_hash' => str_repeat('a', 64), 'created_at' => $now],
            ['designer_id' => 1, 'artwork_id' => 1, 'channel_type' => 'whatsapp', 'locale' => 'ar', 'ip_hash' => str_repeat('b', 64), 'created_at' => $now],
            ['designer_id' => 1, 'artwork_id' => null, 'channel_type' => 'email', 'locale' => 'en', 'ip_hash' => str_repeat('c', 64), 'created_at' => $now],
        ]);

        // Run twice to guarantee idempotent upsert (no duplicate counting)
        $this->artisan('artlink:rollup-clicks', ['--days' => 1])->assertExitCode(0);
        $this->artisan('artlink:rollup-clicks', ['--days' => 1])->assertExitCode(0);

        self::assertSame(2, ContactClickDailyRollup::query()->count());
        self::assertSame(
            2,
            (int) ContactClickDailyRollup::query()
                ->where('designer_id', 1)
                ->where('artwork_id', 1)
                ->where('channel_type', 'whatsapp')
                ->value('clicks_count'),
        );

        // Analytics viewer role can read rollups
        $this->withHeader('Authorization', 'Bearer test-analyst-token')
            ->getJson('/api/admin/analytics/rollups?designer_id=1&days=7')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_request_size_guard_rejects_oversized_payload_with_413(): void
    {
        config(['artlink.security.max_json_bytes' => 512]);
        $oversizedBody = json_encode([
            'designer_id'  => 1,
            'channel_type' => 'whatsapp',
            'padding'      => str_repeat('X', 1024),
        ]);

        $this->call(
            'POST',
            '/api/v1/contact-clicks',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            (string) $oversizedBody,
        )->assertStatus(413)
            ->assertJsonPath('max_bytes', 512);
    }

    public function test_rbac_policies_enforce_role_boundaries_and_header_integrity(): void
    {
        $artwork = Artwork::query()->where('slug', 'qafilah-coffee-identity')->firstOrFail();

        // 1. catalog_editor can update artwork (200)
        $this->withHeader('Authorization', 'Bearer test-editor-token')
            ->putJson("/api/admin/artworks/{$artwork->id}", ['title_en' => 'Editor Updated Title'])
            ->assertOk();

        // 2. catalog_editor is FORBIDDEN (403) from archiving, changing designer contacts, or reading analytics
        $this->withHeader('Authorization', 'Bearer test-editor-token')
            ->postJson("/api/admin/artworks/{$artwork->id}/archive")
            ->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer test-editor-token')
            ->putJson('/api/admin/designers/1/contacts', ['whatsapp' => '966501112233'])
            ->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer test-editor-token')
            ->getJson('/api/admin/analytics/rollups')
            ->assertStatus(403);

        // 3. analytics_viewer is FORBIDDEN (403) from updating artworks
        $this->withHeader('Authorization', 'Bearer test-analyst-token')
            ->putJson("/api/admin/artworks/{$artwork->id}", ['title_en' => 'Should Fail'])
            ->assertStatus(403);

        // 4. Header tampering (X-Original-URL) is rejected with 400 Bad Request
        $this->withHeaders([
            'Authorization'  => 'Bearer test-admin-token',
            'X-Original-URL' => '/api/admin/artworks',
        ])->getJson('/api/admin/analytics/rollups')->assertStatus(400);
    }

    public function test_stale_while_revalidate_serves_stale_immediately_and_masked_link_logs_hide_pii(): void
    {
        /** @var CacheVersionManager $manager */
        $manager = $this->app->make(CacheVersionManager::class);
        $ver = $manager->version('catalog');

        // Seed an already-stale SWR envelope
        Cache::put("v{$ver}:swr:probe", [
            '__swr'       => true,
            'fresh_until' => time() - 10,
            'data'        => 'stale-value',
        ], 120);

        $returned = $manager->remember('catalog', 'swr:probe', 60, static fn (): string => 'fresh-value');
        self::assertSame('stale-value', $returned, 'SWR must return stale payload immediately without blocking');

        // ContactLinkService rejection log must never expose raw phone/email
        Log::shouldReceive('warning')
            ->once()
            ->withArgs(static function (string $msg, array $ctx): bool {
                return $msg === 'contact_link.generation_rejected'
                    && $ctx['reason'] === 'crlf_or_parameter_injection'
                    && !str_contains(json_encode($ctx), 'secret@victim.com');
            });

        $linkService = new ContactLinkService();
        $res = $linkService->validateAndBuildLink('Noura', 'email', 'secret@victim.com?bcc=bad@evil.com', 'en');
        self::assertFalse($res['ok']);
        self::assertSame('crlf_or_parameter_injection', $res['reason']);
    }
}
