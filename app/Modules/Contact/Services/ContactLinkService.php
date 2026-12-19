<?php

declare(strict_types=1);

namespace App\Modules\Contact\Services;

use App\Modules\Contact\Models\ContactChannel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Unified validator & generator for direct WhatsApp (wa.me) and Email (mailto:) links.
 * Logs rejection diagnostics with a non-reversible fingerprint while never exposing raw phone/email PII.
 */
final class ContactLinkService
{
    private const MAX_CONTEXT_LENGTH = 120;

    /**
     * @param iterable<int, ContactChannel|object>|Collection<int, ContactChannel> $channels
     * @return list<array{channel: string, url: string, label: string, external: bool}>
     */
    public function buildFromChannels(
        string $designerName,
        iterable $channels,
        string $locale,
        ?string $artworkTitle = null,
    ): array {
        $links = [];
        $seen = [];

        foreach ($channels as $channel) {
            $type = strtolower((string) $channel->channel_type);
            if (isset($seen[$type])) {
                continue;
            }

            $result = $this->validateAndBuildLink(
                designerName: $designerName,
                channelType: $type,
                rawValue: (string) $channel->channel_value,
                locale: $locale,
                artworkTitle: $artworkTitle,
            );

            if ($result['ok'] && $result['link'] !== null) {
                $links[] = $result['link'];
                $seen[$type] = true;
            }
        }

        return $links;
    }

    /**
     * Unified verification & link generation returning structured status + diagnostic reason.
     *
     * @return array{ok: bool, link: ?array{channel: string, url: string, label: string, external: bool}, reason: ?string}
     */
    public function validateAndBuildLink(
        string $designerName,
        string $channelType,
        string $rawValue,
        string $locale,
        ?string $artworkTitle = null,
    ): array {
        $type = strtolower(trim($channelType));

        if ($type === ContactChannel::TYPE_WHATSAPP) {
            $reason = $this->validateWhatsAppValue($rawValue);
            if ($reason !== null) {
                $this->logRejection($type, $reason, $rawValue);
                return ['ok' => false, 'link' => null, 'reason' => $reason];
            }

            $link = $this->buildWhatsAppLink($designerName, $rawValue, $locale, $artworkTitle);
            return ['ok' => $link !== null, 'link' => $link, 'reason' => $link !== null ? null : 'build_failed'];
        }

        if ($type === ContactChannel::TYPE_EMAIL) {
            $reason = $this->validateEmailValue($rawValue);
            if ($reason !== null) {
                $this->logRejection($type, $reason, $rawValue);
                return ['ok' => false, 'link' => null, 'reason' => $reason];
            }

            $link = $this->buildEmailLink($designerName, $rawValue, $locale, $artworkTitle);
            return ['ok' => $link !== null, 'link' => $link, 'reason' => $link !== null ? null : 'build_failed'];
        }

        $this->logRejection($type, 'unsupported_channel_type', $rawValue);
        return ['ok' => false, 'link' => null, 'reason' => 'unsupported_channel_type'];
    }

    /**
     * @return ?array{channel: string, url: string, label: string, external: bool}
     */
    public function buildWhatsAppLink(
        string $designerName,
        string $rawPhone,
        string $locale,
        ?string $artworkTitle = null,
    ): ?array {
        if ($this->validateWhatsAppValue($rawPhone) !== null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $rawPhone) ?? '';
        $safeDesigner = self::sanitizeContextText($designerName);
        $safeTitle = $artworkTitle !== null ? self::sanitizeContextText($artworkTitle) : null;

        if ($safeTitle !== null && $safeTitle !== '') {
            $message = $locale === 'en'
                ? "Hello {$safeDesigner}, I discovered your work \"{$safeTitle}\" on Artlink and would like to discuss a project."
                : "مرحباً {$safeDesigner}، شاهدت عملك \"{$safeTitle}\" عبر منصة آرتلينك (Artlink) وأرغب بالتواصل معك بخصوص مشروع تصميم.";
        } else {
            $message = $locale === 'en'
                ? "Hello {$safeDesigner}, I found your portfolio on Artlink and would like to inquire about a design project."
                : "مرحباً {$safeDesigner}، تصفحت معرض أعمالك عبر منصة آرتلينك (Artlink) وأرغب بالتواصل معك بخصوص مشروع تصميم.";
        }

        return [
            'channel'  => ContactChannel::TYPE_WHATSAPP,
            'url'      => 'https://wa.me/' . $digits . '?text=' . rawurlencode($message),
            'label'    => $locale === 'en' ? 'Contact via WhatsApp' : 'تواصل عبر واتساب',
            'external' => true,
        ];
    }

    /**
     * @return ?array{channel: string, url: string, label: string, external: bool}
     */
    public function buildEmailLink(
        string $designerName,
        string $rawEmail,
        string $locale,
        ?string $artworkTitle = null,
    ): ?array {
        if ($this->validateEmailValue($rawEmail) !== null) {
            return null;
        }

        $email = trim($rawEmail);
        $safeDesigner = self::sanitizeContextText($designerName);
        $safeTitle = $artworkTitle !== null ? self::sanitizeContextText($artworkTitle) : null;

        if ($safeTitle !== null && $safeTitle !== '') {
            $subject = $locale === 'en'
                ? "Project Inquiry via Artlink: {$safeTitle}"
                : "استفسار مشروع عبر آرتلينك (Artlink): {$safeTitle}";
            $body = $locale === 'en'
                ? "Hello {$safeDesigner},\n\nI saw your artwork \"{$safeTitle}\" on Artlink and would love to discuss working together.\n"
                : "مرحباً {$safeDesigner}،\n\nشاهدت عملك \"{$safeTitle}\" على منصة آرتلينك (Artlink) وأرغب بمناقشة تفاصيل مشروع جديد.\n";
        } else {
            $subject = $locale === 'en'
                ? 'Design Inquiry via Artlink'
                : 'استفسار تصميم عبر منصة آرتلينك (Artlink)';
            $body = $locale === 'en'
                ? "Hello {$safeDesigner},\n\nI visited your portfolio on Artlink and would like to discuss a design project.\n"
                : "مرحباً {$safeDesigner}،\n\nتصفحت معرض أعمالك على منصة آرتلينك (Artlink) وأرغب بمناقشة مشروع جديد.\n";
        }

        return [
            'channel'  => ContactChannel::TYPE_EMAIL,
            'url'      => sprintf('mailto:%s?subject=%s&body=%s', $email, rawurlencode($subject), rawurlencode($body)),
            'label'    => $locale === 'en' ? 'Contact via Email' : 'تواصل عبر البريد',
            'external' => false,
        ];
    }

    private function validateWhatsAppValue(string $rawPhone): ?string
    {
        if (preg_match('/[?&#\/\\\\\x00-\x1F\x7F]/', $rawPhone) === 1) {
            return 'uri_delimiter_detected';
        }
        if (preg_match('/^\+?[0-9\s()-]+$/', trim($rawPhone)) !== 1) {
            return 'invalid_phone_characters';
        }
        $digits = preg_replace('/\D+/', '', $rawPhone) ?? '';
        if (preg_match('/^[1-9][0-9]{7,14}$/', $digits) !== 1) {
            return 'invalid_e164_phone';
        }
        return null;
    }

    private function validateEmailValue(string $rawEmail): ?string
    {
        if (preg_match('/[\x00-\x20\x7F?&#;,]/', $rawEmail) === 1) {
            return 'crlf_or_parameter_injection';
        }
        $email = trim($rawEmail);
        if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return 'invalid_email_format';
        }
        return null;
    }

    private function logRejection(string $channelType, string $reason, string $rawValue): void
    {
        Log::warning('contact_link.generation_rejected', [
            'channel_type'      => $channelType,
            'reason'            => $reason,
            'value_fingerprint' => substr(hash('sha256', $rawValue), 0, 12),
        ]);
    }

    private static function sanitizeContextText(string $value): string
    {
        $clean = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
        $clean = preg_replace('/\s+/u', ' ', trim($clean)) ?? '';
        return mb_substr($clean, 0, self::MAX_CONTEXT_LENGTH, 'UTF-8');
    }
}
