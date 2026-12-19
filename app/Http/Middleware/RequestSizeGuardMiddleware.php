<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces hard payload byte limits BEFORE requests reach Controllers or Queue Jobs.
 * Usage: middleware('request.size:json') or middleware('request.size:upload')
 */
final class RequestSizeGuardMiddleware
{
    public function handle(Request $request, Closure $next, string $profile = 'json'): Response
    {
        if (!in_array($request->getMethod(), ['POST', 'PUT', 'PATCH'], true)) {
            return $next($request);
        }

        $maxBytes = $profile === 'upload'
            ? (int) config('artlink.security.max_upload_request_bytes', 6 * 1024 * 1024)
            : (int) config('artlink.security.max_json_bytes', 65536);

        $declaredLength = $request->headers->get('content-length');
        if ($declaredLength !== null && (!ctype_digit((string) $declaredLength) || (int) $declaredLength > $maxBytes)) {
            return $this->tooLarge($request, $maxBytes, (int) $declaredLength);
        }

        // For non-multipart payloads, also inspect actual body size (guards chunked/missing Content-Length)
        $contentType = strtolower((string) $request->header('content-type', ''));
        if (!str_contains($contentType, 'multipart/form-data')) {
            $actualBytes = strlen((string) $request->getContent());
            if ($actualBytes > $maxBytes) {
                return $this->tooLarge($request, $maxBytes, $actualBytes);
            }
        }

        return $next($request);
    }

    private function tooLarge(Request $request, int $maxBytes, int $observedBytes): Response
    {
        $requestId = (string) $request->attributes->get('request_id', '');

        Log::warning('security.request_payload_too_large', [
            'request_id'     => $requestId,
            'path'           => $request->getPathInfo(),
            'max_bytes'      => $maxBytes,
            'observed_bytes' => $observedBytes,
        ]);

        return response()->json([
            'error'      => 'Payload Too Large.',
            'max_bytes'  => $maxBytes,
            'request_id' => $requestId,
        ], 413, ['Cache-Control' => 'no-store']);
    }
}
