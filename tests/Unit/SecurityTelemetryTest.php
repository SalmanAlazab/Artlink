<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Middleware\AdminCsrfMiddleware;
use App\Logging\RedactSensitiveProcessor;
use App\Support\RequestTelemetry;
use Illuminate\Http\Request;
use Tests\TestCase;

final class SecurityTelemetryTest extends TestCase
{
    public function test_log_redactor_masks_passwords_tokens_and_dsns(): void
    {
        $redactor = new RedactSensitiveProcessor();

        $cleaned = $redactor->redactArray([
            'request_id'    => 'req_abc123',
            'password'      => 'TopSecret!99',
            'authorization' => 'Bearer eyJhbGciOi',
            'nested'        => ['x-admin-token' => 'secret-tok', 'dsn' => 'Server=db;Password=Pass123;'],
            'note'          => 'Failed auth Bearer tok_12345 with Pwd=MySqlPass;',
        ]);

        self::assertSame('[REDACTED]', $cleaned['password']);
        self::assertSame('[REDACTED]', $cleaned['authorization']);
        self::assertSame('[REDACTED]', $cleaned['nested']['x-admin-token']);
        self::assertSame('[REDACTED]', $cleaned['nested']['dsn']);
        self::assertStringNotContainsString('tok_12345', (string) $cleaned['note']);
        self::assertStringNotContainsString('MySqlPass', (string) $cleaned['note']);
    }

    public function test_request_telemetry_records_layers_and_cache_hit_ratio(): void
    {
        $telemetry = new RequestTelemetry();
        $telemetry->reset('req_perf_777');

        $telemetry->measure('repository', static fn (): int => 1);
        $telemetry->measure('service', static fn (): int => 2);
        $telemetry->recordCacheHit(0.35);
        $telemetry->recordCacheMiss(0.95);

        $summary = $telemetry->summary();
        self::assertSame('req_perf_777', $summary['request_id']);
        self::assertSame(1, $summary['cache_hits']);
        self::assertSame(1, $summary['cache_misses']);
        self::assertSame(0.5, $summary['cache_hit_ratio']);
        self::assertStringContainsString('hits=1,misses=1', $telemetry->serverTimingHeader());
    }

    public function test_admin_csrf_issues_and_validates_signed_double_submit_tokens(): void
    {
        $secret = 'unit-test-csrf-secret';
        $issued = AdminCsrfMiddleware::issueToken($secret, now: 1_700_000_000);

        $validReq = Request::create('/api/v1/admin/artworks', 'POST', [], [
            AdminCsrfMiddleware::COOKIE_NAME => $issued['cookie'],
        ], [], [
            'HTTP_X_CSRF_TOKEN' => $issued['token'],
        ]);
        self::assertTrue(AdminCsrfMiddleware::validateToken($validReq, $secret, now: 1_700_000_100));

        // Expired token rejected
        self::assertFalse(AdminCsrfMiddleware::validateToken($validReq, $secret, now: 1_700_010_000));

        // Tampered cookie rejected
        $badReq = Request::create('/api/v1/admin/artworks', 'POST', [], [
            AdminCsrfMiddleware::COOKIE_NAME => '0000000000000000',
        ], [], [
            'HTTP_X_CSRF_TOKEN' => $issued['token'],
        ]);
        self::assertFalse(AdminCsrfMiddleware::validateToken($badReq, $secret, now: 1_700_000_100));
    }

    public function test_api_cors_middleware_enforces_origin_whitelist_on_preflight(): void
    {
        config(['cors.allowed_origins' => ['https://artlink.example']]);

        $this->withHeaders(['Origin' => 'https://artlink.example'])
            ->options('/api/v1/artworks')
            ->assertStatus(204)
            ->assertHeader('Access-Control-Allow-Origin', 'https://artlink.example');

        $this->withHeaders(['Origin' => 'https://untrusted.example'])
            ->options('/api/v1/artworks')
            ->assertStatus(403);
    }
}
