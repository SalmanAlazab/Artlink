<?php

declare(strict_types=1);

return [
    App\Providers\AppServiceProvider::class,
    App\Modules\Catalog\Providers\CatalogServiceProvider::class,
    App\Modules\Designers\Providers\DesignersServiceProvider::class,
    App\Modules\Contact\Providers\ContactServiceProvider::class,
    App\Modules\Media\Providers\MediaServiceProvider::class,
];
