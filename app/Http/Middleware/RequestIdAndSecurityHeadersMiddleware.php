<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\RequestTelemetry;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Propagates or generates X-Request-ID, issues a per-request cryptographic CSP nonce,
 * attaches strict HTTP security headers (compatible with Cairo/IBM Plex Sans Arabic fonts
 * and direct wa.me/mailto: links), and logs per-layer performance telemetry.
 */
final class RequestIdAndSecurityHeadersMiddleware
{
    public function __construct(
        private readonly RequestTelemetry $telemetry,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $incoming = trim((string) $request->header('X-Request-ID', ''));
        $requestId = preg_match('/^[A-Za-z0-9_-]{8,64}$/', $incoming) === 1
            ? $incoming
            : bin2hex(random_bytes(12));

        $cspNonce = base64_encode(random_bytes(16));

        $this->telemetry->reset($requestId);
        $request->attributes->set('request_id', $requestId);
        $request->attributes->set('csp_nonce', $cspNonce);
        View::share('cspNonce', $cspNonce);
        Log::withContext(['request_id' => $requestId]);

        /** @var Response $response */
        $response = $this->telemetry->measure('service', static fn (): Response => $next($request));

        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$cspNonce}'",
            "style-src 'self' 'nonce-{$cspNonce}' https://fonts.googleapis.com",
            "font-src 'self' https://fonts.gstatic.com",
            "img-src 'self' https: data:",
            "connect-src 'self'",
            "object-src 'none'",
            "frame-ancestors 'self'",
            "base-uri 'self'",
            "form-action 'self'",
        ]);

        $response->headers->set('X-Request-ID', $requestId);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->headers->set('Content-Security-Policy', $csp);
        $response->headers->set('Server-Timing', $this->telemetry->serverTimingHeader());

        Log::info('http.request.completed', array_merge($this->telemetry->summary(), [
            'method' => $request->getMethod(),
            'path'   => $request->getPathInfo(),
            'status' => $response->getStatusCode(),
        ]));

        return $response;
    }
}
