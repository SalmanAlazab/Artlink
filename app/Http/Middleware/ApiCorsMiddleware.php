<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Strict Origin-whitelisted CORS middleware for /api/v1/* endpoints.
 */
final class ApiCorsMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $origin = rtrim(trim((string) $request->header('Origin', '')), '/');
        /** @var list<string> $allowed */
        $allowed = array_map(
            static fn (string $o): string => rtrim(trim($o), '/'),
            (array) config('cors.allowed_origins', []),
        );

        $isAllowed = $origin !== '' && (in_array('*', $allowed, true) || in_array($origin, $allowed, true));

        if ($request->isMethod('OPTIONS')) {
            if (!$isAllowed) {
                return response('', 403, ['Vary' => 'Origin', 'Cache-Control' => 'no-store']);
            }

            return response('', 204, $this->buildHeaders($origin, $allowed, isPreflight: true));
        }

        /** @var Response $response */
        $response = $next($request);

        if ($isAllowed) {
            foreach ($this->buildHeaders($origin, $allowed, isPreflight: false) as $name => $value) {
                $response->headers->set($name, $value);
            }
        } else {
            $vary = (string) $response->headers->get('Vary', 'Accept-Language');
            if (!str_contains(strtolower($vary), 'origin')) {
                $response->headers->set('Vary', trim('Origin, ' . $vary, ', '));
            }
        }

        return $response;
    }

    /**
     * @param list<string> $allowed
     * @return array<string, string>
     */
    private function buildHeaders(string $origin, array $allowed, bool $isPreflight): array
    {
        $headers = [
            'Access-Control-Allow-Origin'   => in_array('*', $allowed, true) ? '*' : $origin,
            'Access-Control-Expose-Headers' => implode(', ', (array) config('cors.exposed_headers', [])),
            'Vary'                          => 'Origin, Accept-Language, Accept-Encoding',
        ];

        if ($isPreflight) {
            $headers['Access-Control-Allow-Methods'] = implode(', ', (array) config('cors.allowed_methods', []));
            $headers['Access-Control-Allow-Headers'] = implode(', ', (array) config('cors.allowed_headers', []));
            $headers['Access-Control-Max-Age'] = (string) config('cors.max_age', 600);
        }

        return $headers;
    }
}
