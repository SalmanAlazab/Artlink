<?php

declare(strict_types=1);

namespace App\Modules\Designers\Providers;

use App\Modules\Designers\Models\Designer;
use App\Modules\Designers\Observers\DesignerObserver;
use App\Modules\Designers\Repositories\Contracts\DesignerRepositoryInterface;
use App\Modules\Designers\Repositories\EloquentDesignerRepository;
use Illuminate\Support\ServiceProvider;

final class DesignersServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(DesignerRepositoryInterface::class, EloquentDesignerRepository::class);
    }

    public function boot(): void
    {
        Designer::observe(DesignerObserver::class);
    }
}
