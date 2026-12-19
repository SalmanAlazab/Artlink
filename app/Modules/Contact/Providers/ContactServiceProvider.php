<?php

declare(strict_types=1);

namespace App\Modules\Contact\Providers;

use App\Modules\Contact\Models\ContactChannel;
use App\Modules\Contact\Observers\ContactChannelObserver;
use App\Modules\Contact\Repositories\Contracts\ContactChannelRepositoryInterface;
use App\Modules\Contact\Repositories\Contracts\ContactClickRepositoryInterface;
use App\Modules\Contact\Repositories\EloquentContactChannelRepository;
use App\Modules\Contact\Repositories\EloquentContactClickRepository;
use Illuminate\Support\ServiceProvider;

final class ContactServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ContactChannelRepositoryInterface::class, EloquentContactChannelRepository::class);
        $this->app->bind(ContactClickRepositoryInterface::class, EloquentContactClickRepository::class);
    }

    public function boot(): void
    {
        ContactChannel::observe(ContactChannelObserver::class);
    }
}
