<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Providers;

use App\Modules\Catalog\Models\Artwork;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Observers\ArtworkObserver;
use App\Modules\Catalog\Observers\CategoryObserver;
use App\Modules\Catalog\Repositories\Contracts\ArtworkRepositoryInterface;
use App\Modules\Catalog\Repositories\Contracts\CategoryRepositoryInterface;
use App\Modules\Catalog\Repositories\EloquentArtworkRepository;
use App\Modules\Catalog\Repositories\EloquentCategoryRepository;
use Illuminate\Support\ServiceProvider;

final class CatalogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CategoryRepositoryInterface::class, EloquentCategoryRepository::class);
        $this->app->bind(ArtworkRepositoryInterface::class, EloquentArtworkRepository::class);
    }

    public function boot(): void
    {
        Artwork::observe(ArtworkObserver::class);
        Category::observe(CategoryObserver::class);
    }
}
