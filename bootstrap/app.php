<?php

declare(strict_types=1);

use App\Http\Middleware\AdminCsrfMiddleware;
use App\Http\Middleware\AdminTokenMiddleware;
use App\Http\Middleware\ApiCorsMiddleware;
use App\Http\Middleware\CompressApiResponseMiddleware;
use App\Http\Middleware\HeaderIntegrityMiddleware;
use App\Http\Middleware\RequestIdAndSecurityHeadersMiddleware;
use App\Http\Middleware\RequestSizeGuardMiddleware;
use App\Http\Middleware\SetLocaleMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        apiPrefix: 'api',
        health: null,
        then: static function (): void {
            require __DIR__ . '/../routes/admin.php';
        },
    )
    ->withCommands([
        __DIR__ . '/../app/Console/Commands',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        // Trust Render.com / reverse-proxy X-Forwarded-Proto & X-Forwarded-For headers for HTTPS & client IP
        $middleware->trustProxies(at: '*');

        $middleware->append(RequestIdAndSecurityHeadersMiddleware::class);

        $middleware->group('public_web', [
            HeaderIntegrityMiddleware::class,
            SetLocaleMiddleware::class,
        ]);

        $middleware->alias([
            'locale'           => SetLocaleMiddleware::class,
            'admin.token'      => AdminTokenMiddleware::class,
            'admin.csrf'       => AdminCsrfMiddleware::class,
            'api.cors'         => ApiCorsMiddleware::class,
            'api.compress'     => CompressApiResponseMiddleware::class,
            'header.integrity' => HeaderIntegrityMiddleware::class,
            'request.size'     => RequestSizeGuardMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(static function (Request $request): bool {
            return $request->is('api/*') || $request->is('health') || $request->expectsJson();
        });
    })
    ->create();
