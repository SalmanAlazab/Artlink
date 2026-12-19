<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Validates HTTP header integrity against spoofing, method-override bypasses,
 * request smuggling indicators, and control-character/CRLF header injection.
 */
final class HeaderIntegrityMiddleware
{
    /** Headers commonly abused to bypass routing/ACL checks */
    private const FORBIDDEN_OVERRIDE_HEADERS = [
        'x-original-url',
        'x-rewrite-url',
        'x-http-method-override',
        'x-method-override',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $requestId = (string) $request->attributes->get('request_id', '');

        // 1. Block dangerous routing/method override spoofing headers
        foreach (self::FORBIDDEN_OVERRIDE_HEADERS as $forbidden) {
            if ($request->headers->has($forbidden)) {
                return $this->reject($request, $requestId, "Forbidden override header detected: {$forbidden}");
            }
        }

        // 2. Reject HTTP smuggling indicator: both Content-Length and Transfer-Encoding present
        if ($request->headers->has('content-length') && $request->headers->has('transfer-encoding')) {
            return $this->reject($request, $requestId, 'Conflicting Content-Length and Transfer-Encoding headers.');
        }

        // 3. Validate Host header format (no whitespace, control chars, or excessive length)
        $host = (string) $request->headers->get('host', '');
        if ($host !== '' && (strlen($host) > 255 || preg_match('/[\s\x00-\x1F\x7F\/\\\\]/', $host) === 1)) {
            return $this->reject($request, $requestId, 'Malformed Host header.');
        }

        // 4. Inspect header values for null bytes or embedded CR/LF injection
        foreach ($request->headers->all() as $name => $values) {
            foreach ($values as $val) {
                if (is_string($val) && preg_match('/[\x00\r\n]/', $val) === 1) {
                    return $this->reject($request, $requestId, "Control character detected in header: {$name}");
                }
            }
        }

        return $next($request);
    }

    private function reject(Request $request, string $requestId, string $reason): Response
    {
        Log::warning('security.header_integrity_violation', [
            'request_id' => $requestId,
            'path'       => $request->getPathInfo(),
            'method'     => $request->getMethod(),
            'reason'     => $reason,
        ]);

        return response()->json([
            'error'      => 'Bad Request: invalid or tampered HTTP headers.',
            'request_id' => $requestId,
        ], 400, ['Cache-Control' => 'no-store']);
    }
}
