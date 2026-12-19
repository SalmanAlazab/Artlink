<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Compact append-only audit logger for administrative mutations and maintenance runs.
 * Stores non-sensitive actor fingerprint & structured metadata without raw PII or tokens.
 */
final class AdminAuditLogger
{
    /**
     * @param array<string, mixed> $metadata
     */
    public function record(
        ?AdminActor $actor,
        string $action,
        string $targetType,
        string|int|null $targetId = null,
        ?string $requestId = null,
        array $metadata = [],
    ): void {
        try {
            DB::table('admin_audit_logs')->insert([
                'actor_role'        => $actor?->role ?? 'system',
                'actor_fingerprint' => $actor?->tokenFingerprint ?? 'cli',
                'action'            => $action,
                'target_type'       => $targetType,
                'target_id'         => $targetId !== null ? (string) $targetId : null,
                'request_id'        => $requestId,
                'metadata_json'     => $metadata !== []
                    ? json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                    : null,
                'created_at'        => now()->utc(),
            ]);
        } catch (Throwable $e) {
            Log::warning('admin.audit_log_failed', [
                'action'     => $action,
                'request_id' => $requestId,
                'error'      => $e->getMessage(),
            ]);
        }
    }
}
