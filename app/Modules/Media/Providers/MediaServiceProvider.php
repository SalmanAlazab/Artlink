<?php

declare(strict_types=1);

namespace App\Modules\Media\Providers;

use App\Modules\Media\Repositories\Contracts\MediaRepositoryInterface;
use App\Modules\Media\Repositories\LocalMediaRepository;
use App\Modules\Media\Services\MediaService;
use Illuminate\Support\ServiceProvider;

final class MediaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(
            MediaRepositoryInterface::class,
            static fn (): MediaRepositoryInterface => new LocalMediaRepository(public_path()),
        );
        $this->app->singleton(MediaService::class);
    }
}
