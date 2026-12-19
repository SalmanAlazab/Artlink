<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Repositories\Contracts;

use App\Modules\Catalog\Models\Category;
use Illuminate\Support\Collection;

interface CategoryRepositoryInterface
{
    /** @return Collection<int, Category> */
    public function activeList(): Collection;
}
