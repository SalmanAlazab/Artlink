<?php

declare(strict_types=1);

use App\Modules\Catalog\Http\Controllers\ApiCatalogController;
use App\Modules\Contact\Http\Controllers\ContactClickController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Stateless API v1 Routes (/api/v1/*)
|--------------------------------------------------------------------------
| Strictly read-only catalog & non-blocking click telemetry.
| Admin mutations are completely isolated in routes/admin.php (/api/admin/*).
*/

Route::prefix('v1')->middleware(['header.integrity', 'api.cors', 'locale'])->group(static function (): void {
    // Handle CORS preflight cleanly for all v1 paths
    Route::options('/{any}', static fn () => response('', 204))->where('any', '.*');

    // Public read-only endpoints with gzip compression, ETag, Cache-Control, and Vary: Accept-Language
    Route::middleware(['api.compress'])->group(static function (): void {
        Route::get('/artworks', [ApiCatalogController::class, 'artworks'])
            ->middleware('throttle:artlink-search')
            ->name('api.v1.artworks');

        Route::get('/categories', [ApiCatalogController::class, 'categories'])
            ->name('api.v1.categories');
    });

    // Non-blocking contact click telemetry protected by Request Size Guard & RateLimiter
    Route::post('/contact-clicks', [ContactClickController::class, 'store'])
        ->middleware(['request.size:json', 'throttle:artlink-contact-clicks'])
        ->name('api.v1.contact-clicks');
});
