<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Contact\Models\ContactChannel;
use App\Modules\Contact\Services\ContactLinkService;
use PHPUnit\Framework\TestCase;

final class ContactLinkServiceTest extends TestCase
{
    public function test_builds_bilingual_whatsapp_and_email_links_and_rejects_malformed_inputs(): void
    {
        $service = new ContactLinkService();

        $channels = [
            new ContactChannel(['channel_type' => 'whatsapp', 'channel_value' => '+966 50 111 2233']),
            new ContactChannel(['channel_type' => 'email', 'channel_value' => 'noura@artlink.example']),
        ];

        $arLinks = $service->buildFromChannels('نورة الحربي', $channels, 'ar', 'هوية قافلة');
        self::assertCount(2, $arLinks);
        self::assertStringStartsWith('https://wa.me/966501112233?text=', $arLinks[0]['url']);
        self::assertSame('تواصل عبر واتساب', $arLinks[0]['label']);
        self::assertStringStartsWith('mailto:noura@artlink.example?subject=', $arLinks[1]['url']);
        self::assertSame('تواصل عبر البريد', $arLinks[1]['label']);

        $enLinks = $service->buildFromChannels('Noura Al-Harbi', $channels, 'en', 'Qafilah Identity');
        self::assertStringContainsString(rawurlencode('Qafilah Identity'), $enLinks[0]['url']);
        self::assertSame('Contact via Email', $enLinks[1]['label']);

        // Reject short phone & CRLF-injected email
        $badChannels = [
            new ContactChannel(['channel_type' => 'whatsapp', 'channel_value' => '1234']),
            new ContactChannel(['channel_type' => 'email', 'channel_value' => "bad@example.com\r\nBcc:victim@example.com"]),
        ];
        self::assertCount(0, $service->buildFromChannels('Test', $badChannels, 'en'));
    }
}
