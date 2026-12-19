<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\AdminActor;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Constant-time RBAC token authentication mapping Bearer / X-Admin-Token
 * to scoped roles: super_admin, catalog_editor, or analytics_viewer.
 */
final class AdminTokenMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $requestId = (string) $request->attributes->get('request_id', '');
        $tokensByRole = [
            AdminActor::ROLE_SUPER_ADMIN      => (string) config('artlink.security.admin_token', ''),
            AdminActor::ROLE_CATALOG_EDITOR   => (string) config('artlink.security.editor_token', ''),
            AdminActor::ROLE_ANALYTICS_VIEWER => (string) config('artlink.security.analyst_token', ''),
        ];

        $configured = array_filter($tokensByRole, static fn (string $t): bool => $t !== '');
        if ($configured === []) {
            return response()->json([
                'error'      => 'Admin API is disabled until admin RBAC tokens are configured.',
                'request_id' => $requestId,
            ], 503, ['Cache-Control' => 'no-store']);
        }

        $provided = (string) ($request->bearerToken() ?: $request->header('X-Admin-Token', ''));
        if ($provided !== '') {
            foreach ($configured as $role => $expected) {
                if (hash_equals($expected, $provided)) {
                    $actor = new AdminActor(
                        role: $role,
                        tokenFingerprint: substr(hash('sha256', $provided), 0, 12),
                    );
                    $request->attributes->set('admin_actor', $actor);
                    Log::withContext(['admin_role' => $role, 'actor_fp' => $actor->tokenFingerprint]);
                    return $next($request);
                }
            }
        }

        Log::warning('admin.unauthorized_attempt', [
            'request_id' => $requestId,
            'path'       => $request->getPathInfo(),
            'method'     => $request->getMethod(),
        ]);

        return response()->json([
            'error'      => 'Unauthorized.',
            'request_id' => $requestId,
        ], 401, ['Cache-Control' => 'no-store']);
    }
}
