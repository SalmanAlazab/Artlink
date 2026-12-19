<?php

declare(strict_types=1);

use App\Http\Controllers\HealthController;
use App\Modules\Catalog\Http\Controllers\WebCatalogController;
use App\Modules\Designers\Http\Controllers\DesignerProfileController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Stateless Showcase Routes (Zero PHP Session Overhead)
|--------------------------------------------------------------------------
| Uses 'public_web' middleware group (SetLocaleMiddleware only) instead of
| stateful session/CSRF cookies so reverse proxies and concurrent readers
| achieve maximum throughput.
*/

Route::get('/health', HealthController::class)->name('health');

Route::middleware(['public_web', 'throttle:artlink-search'])->group(static function (): void {
    Route::get('/', [WebCatalogController::class, 'index'])->name('catalog.index');
    Route::get('/artworks/{slug}', [WebCatalogController::class, 'show'])
        ->where('slug', '[a-z0-9-]+')
        ->name('catalog.show');
    Route::get('/designers/{slug}', [DesignerProfileController::class, 'show'])
        ->where('slug', '[a-z0-9-]+')
        ->name('designers.show');
});
