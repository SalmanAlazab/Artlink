<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Contact\Jobs\ContactClickLogged;
use App\Modules\Contact\Services\ContactLinkService;
use App\Modules\Media\Jobs\ProcessArtworkMediaJob;
use App\Support\CircuitBreaker;
use Database\Seeders\ArtlinkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/**
 * Operational resilience Feature tests covering:
 * - 304 Not Modified via ETag on /api/v1/artworks and /api/v1/categories
 * - RateLimiter 429 enforcement on search & /api/v1/contact-clicks
 * - Queue job failure isolation & CircuitBreaker opening after threshold failures
 * - Multi-filter (category_id + designer_id) & language switching preserving query params
 * - Strict WhatsApp/Email parameter-injection prevention
 */
final class OperationalResilienceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ArtlinkSeeder::class);
    }

    public function test_304_not_modified_on_artworks_and_categories(): void
    {
        $artRes = $this->getJson('/api/v1/artworks?category_id=1&designer_id=1&lang=ar')->assertOk();
        $artEtag = (string) $artRes->headers->get('ETag');
        self::assertNotSame('', $artEtag);

        $this->withHeader('If-None-Match', $artEtag)
            ->getJson('/api/v1/artworks?category_id=1&designer_id=1&lang=ar')
            ->assertStatus(304);

        $catRes = $this->getJson('/api/v1/categories?lang=en')->assertOk();
        $catEtag = (string) $catRes->headers->get('ETag');
        self::assertNotSame('', $catEtag);

        $this->withHeader('If-None-Match', $catEtag)
            ->getJson('/api/v1/categories?lang=en')
            ->assertStatus(304);
    }

    public function test_rate_limiter_throttles_contact_clicks_and_search(): void
    {
        Queue::fake();
        config(['artlink.security.rate_limit_clicks' => 2]);
        config(['artlink.security.rate_limit_search' => 2]);

        $payload = ['designer_id' => 1, 'artwork_id' => 1, 'channel_type' => 'whatsapp', 'locale' => 'ar'];

        $this->postJson('/api/v1/contact-clicks', $payload)->assertStatus(202);
        $this->postJson('/api/v1/contact-clicks', $payload)->assertStatus(202);
        $this->postJson('/api/v1/contact-clicks', $payload)->assertStatus(429);

        $this->getJson('/api/v1/artworks?q=coffee&lang=en')->assertOk();
        $this->getJson('/api/v1/artworks?q=coffee&lang=en')->assertOk();
        $this->getJson('/api/v1/artworks?q=coffee&lang=en')->assertStatus(429);
    }

    public function test_queue_error_isolation_and_circuit_breaker_behavior(): void
    {
        $mediaJob = new ProcessArtworkMediaJob('qafilah-coffee-identity', '/uploads/artworks/missing.png', 'req_iso_1');
        $mediaJob->failed(new RuntimeException('Corrupted binary'));

        $clickJob = new ContactClickLogged(1, 1, 'whatsapp', 'ar', hash('sha256', 'ip'), 'req_iso_2');
        $clickJob->failed(new RuntimeException('Transient SQL timeout'));

        // CircuitBreaker opens cleanly after 2 consecutive failures
        $breaker = new CircuitBreaker('test_ext_' . bin2hex(random_bytes(3)), failureThreshold: 2, cooldownSeconds: 30);
        self::assertFalse($breaker->isOpen());

        for ($i = 0; $i < 2; $i++) {
            try {
                $breaker->call(static function (): never {
                    throw new RuntimeException('Upstream 503');
                });
            } catch (RuntimeException) {
            }
        }

        self::assertTrue($breaker->isOpen(), 'CircuitBreaker must open once failureThreshold is reached');
    }

    public function test_multi_filter_and_language_switch_preserves_query_parameters(): void
    {
        // Multi-filter API: category_id=1 & designer_id=1
        $res = $this->getJson('/api/v1/artworks?category_id=1&designer_id=1&sort=featured&lang=en')
            ->assertOk()
            ->assertJsonPath('designer_id', 1)
            ->assertJsonPath('active_category.id', 1);

        foreach ($res->json('data') as $item) {
            self::assertSame(1, $item['category_id']);
            self::assertSame(1, $item['designer_id']);
        }

        // Language switch link in HTML preserves category_id, designer_id, sort, and q
        $htmlRes = $this->get('/?category_id=1&designer_id=1&sort=featured&q=qafilah&lang=en')
            ->assertOk()
            ->assertSee('dir="ltr"', false)
            ->assertSee('fetchpriority="high"', false);

        $body = (string) $htmlRes->getContent();
        self::assertStringContainsString('category_id=1', $body);
        self::assertStringContainsString('designer_id=1', $body);
        self::assertStringContainsString('sort=featured', $body);
        self::assertStringContainsString('lang=ar', $body);
    }

    public function test_contact_link_service_blocks_parameter_injection(): void
    {
        $service = new ContactLinkService();

        // Parameter injection attempts in phone & email must return null
        self::assertNull($service->buildWhatsAppLink('Test', '966501112233?text=hacked', 'en'));
        self::assertNull($service->buildWhatsAppLink('Test', '0501112233', 'en')); // Leading 0 violates E.164
        self::assertNull($service->buildEmailLink('Test', 'user@example.com?bcc=attacker@evil.com', 'en'));
        self::assertNull($service->buildEmailLink('Test', 'user@example.com&cc=evil@evil.com', 'en'));

        // Valid inputs with special characters in artwork title are safely percent-encoded
        $wa = $service->buildWhatsAppLink('Noura', '+966 50 111 2233', 'en', 'Brand & Identity ?test=1');
        self::assertNotNull($wa);
        self::assertStringStartsWith('https://wa.me/966501112233?text=', $wa['url']);
        self::assertStringNotContainsString('&test=1', $wa['url']);
    }
}
