<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stateless HMAC-SHA256 Double-Submit CSRF protection for browser-submitted admin forms.
 * Enforces signed token verification whenever admin cookie or form-encoded/multipart context is present.
 */
final class AdminCsrfMiddleware
{
    public const COOKIE_NAME = 'artlink_admin_csrf';
    private const TTL_SECONDS = 7200;

    /**
     * Issue a signed CSRF token paired with its double-submit cookie nonce.
     *
     * @return array{token: string, cookie: string, expires_at: int}
     */
    public static function issueToken(string $secret, ?int $now = null): array
    {
        $ts = $now ?? time();
        $nonce = bin2hex(random_bytes(16));
        $expiresAt = $ts + self::TTL_SECONDS;
        $sig = hash_hmac('sha256', $nonce . '|' . $expiresAt, $secret);

        return [
            'token'      => $nonce . '.' . $expiresAt . '.' . $sig,
            'cookie'     => $nonce,
            'expires_at' => $expiresAt,
        ];
    }

    public static function validateToken(Request $request, string $secret, ?int $now = null): bool
    {
        if ($secret === '') {
            return false;
        }

        $cookieNonce = trim((string) $request->cookie(self::COOKIE_NAME, ''));
        $submitted = trim((string) ($request->header('X-CSRF-Token', '') ?: $request->input('_csrf', '')));

        if ($cookieNonce === '' || $submitted === '') {
            return false;
        }

        $parts = explode('.', $submitted);
        if (count($parts) !== 3) {
            return false;
        }

        [$nonce, $expRaw, $sig] = $parts;
        if (!ctype_xdigit($nonce) || !ctype_digit($expRaw) || !ctype_xdigit($sig)) {
            return false;
        }

        if (!hash_equals($cookieNonce, $nonce)) {
            return false;
        }

        $expiresAt = (int) $expRaw;
        if ($expiresAt < ($now ?? time())) {
            return false;
        }

        $expected = hash_hmac('sha256', $nonce . '|' . $expiresAt, $secret);
        return hash_equals($expected, $sig);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $isMutation = in_array($request->getMethod(), ['POST', 'PUT', 'PATCH', 'DELETE'], true);
        if (!$isMutation) {
            return $next($request);
        }

        $contentType = strtolower((string) $request->header('Content-Type', ''));
        $isFormContext = $request->cookies->has(self::COOKIE_NAME)
            || $request->headers->has('X-CSRF-Token')
            || $request->has('_csrf')
            || str_contains($contentType, 'application/x-www-form-urlencoded');

        if ($isFormContext) {
            $secret = (string) config('artlink.security.csrf_secret', '');
            if (!self::validateToken($request, $secret)) {
                $requestId = (string) $request->attributes->get('request_id', '');
                Log::warning('admin.csrf_failed', [
                    'request_id' => $requestId,
                    'path'       => $request->getPathInfo(),
                    'method'     => $request->getMethod(),
                ]);

                return response()->json([
                    'error'      => 'Invalid or expired CSRF token.',
                    'request_id' => $requestId,
                ], 403, ['Cache-Control' => 'no-store']);
            }
        }

        return $next($request);
    }
}
