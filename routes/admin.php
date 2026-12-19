<?php

declare(strict_types=1);

use App\Http\Middleware\AdminCsrfMiddleware;
use App\Modules\Catalog\Http\Controllers\AdminArtworkController;
use App\Modules\Contact\Http\Controllers\AdminAnalyticsController;
use App\Modules\Designers\Http\Controllers\AdminDesignerContactController;
use App\Modules\Media\Http\Controllers\ArtworkMediaController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Isolated Protected Admin Routes (/api/admin/*)
|--------------------------------------------------------------------------
| Completely decoupled from public /api/v1/* read routes.
| Protected by: HeaderIntegrity -> AdminToken (RBAC) -> AdminCsrf -> RateLimiter -> RequestSizeGuard.
*/

Route::prefix('api/admin')
    ->middleware(['header.integrity', 'admin.token', 'admin.csrf', 'throttle:artlink-admin-writes'])
    ->group(static function (): void {
        Route::get('/csrf-token', static function (Request $request) {
            $issued = AdminCsrfMiddleware::issueToken((string) config('artlink.security.csrf_secret', ''));
            return response()->json([
                'csrf_token' => $issued['token'],
                'expires_at' => $issued['expires_at'],
                'request_id' => (string) $request->attributes->get('request_id', ''),
            ], 200, ['Cache-Control' => 'no-store'])
                ->cookie(
                    AdminCsrfMiddleware::COOKIE_NAME,
                    $issued['cookie'],
                    120,
                    '/api/admin',
                    null,
                    $request->isSecure(),
                    true,
                    false,
                    'strict',
                );
        });

        // Analytics rollups (analytics.read)
        Route::get('/analytics/rollups', [AdminAnalyticsController::class, 'rollups'])
            ->name('admin.analytics.rollups');

        // JSON mutations guarded by strict 64KB Request Size Guard
        Route::middleware(['request.size:json'])->group(static function (): void {
            Route::post('/artworks', [AdminArtworkController::class, 'store']);
            Route::put('/artworks/{id}', [AdminArtworkController::class, 'update'])->whereNumber('id');
            Route::post('/artworks/{id}/archive', [AdminArtworkController::class, 'archive'])->whereNumber('id');
            Route::delete('/artworks/{id}', [AdminArtworkController::class, 'archive'])->whereNumber('id');
            Route::put('/designers/{id}/contacts', [AdminDesignerContactController::class, 'update'])->whereNumber('id');
        });

        // Multipart cover upload guarded by upload Request Size Guard
        Route::post('/artworks/{slug}/cover', [ArtworkMediaController::class, 'updateCover'])
            ->middleware(['request.size:upload'])
            ->where('slug', '[a-z0-9-]+');
    });
