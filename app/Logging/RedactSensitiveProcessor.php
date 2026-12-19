<?php

declare(strict_types=1);

namespace App\Logging;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * Monolog processor masking passwords, API tokens, cookies, and SQL DSNs before writing logs.
 */
final class RedactSensitiveProcessor implements ProcessorInterface
{
    private const MASK = '[REDACTED]';

    /** @var list<string> */
    private const SENSITIVE_KEYS = [
        'password',
        'passwd',
        'pwd',
        'secret',
        'token',
        'authorization',
        'api_key',
        'apikey',
        'x-admin-token',
        'x-upload-token',
        'x-csrf-token',
        'cookie',
        'set-cookie',
        'dsn',
        'connection_string',
    ];

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            message: $this->redactString($record->message),
            context: $this->redactArray($record->context),
            extra: $this->redactArray($record->extra),
        );
    }

    /**
     * @param array<mixed> $data
     * @return array<mixed>
     */
    public function redactArray(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            $lowerKey = is_string($key) ? strtolower($key) : '';
            if ($lowerKey !== '' && $this->isSensitiveKey($lowerKey)) {
                $clean[$key] = self::MASK;
                continue;
            }

            if (is_array($value)) {
                $clean[$key] = $this->redactArray($value);
            } elseif (is_string($value)) {
                $clean[$key] = $this->redactString($value);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    public function redactString(string $text): string
    {
        $patterns = [
            '/(Bearer\s+)[A-Za-z0-9._~+\/-]+=*/i'                      => '$1' . self::MASK,
            '/((?:Password|Pwd|Secret|Token|ApiKey)\s*=\s*)[^;\s]+/i' => '$1' . self::MASK,
        ];

        $result = $text;
        foreach ($patterns as $pattern => $replacement) {
            $replaced = preg_replace($pattern, $replacement, $result);
            if (is_string($replaced)) {
                $result = $replaced;
            }
        }

        return $result;
    }

    private function isSensitiveKey(string $lowerKey): bool
    {
        foreach (self::SENSITIVE_KEYS as $needle) {
            if (str_contains($lowerKey, $needle)) {
                return true;
            }
        }
        return false;
    }
}
