<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Compresses JSON API responses (>= 1KB) with gzip when client sends Accept-Encoding: gzip
 * and upstream reverse proxy has not already compressed the payload.
 */
final class CompressApiResponseMiddleware
{
    private const MIN_BYTES = 1024;

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if (
            $response->getStatusCode() === 304
            || $response->headers->has('Content-Encoding')
            || !function_exists('gzencode')
        ) {
            return $response;
        }

        $acceptEncoding = strtolower((string) $request->header('Accept-Encoding', ''));
        if (!str_contains($acceptEncoding, 'gzip')) {
            return $response;
        }

        $content = $response->getContent();
        if (!is_string($content) || strlen($content) < self::MIN_BYTES) {
            return $response;
        }

        $compressed = gzencode($content, 6);
        if (!is_string($compressed)) {
            return $response;
        }

        $response->setContent($compressed);
        $response->headers->set('Content-Encoding', 'gzip');
        $response->headers->set('Content-Length', (string) strlen($compressed));

        $vary = (string) $response->headers->get('Vary', 'Accept-Language');
        if (!str_contains(strtolower($vary), 'accept-encoding')) {
            $response->headers->set('Vary', trim($vary . ', Accept-Encoding', ', '));
        }

        return $response;
    }
}
