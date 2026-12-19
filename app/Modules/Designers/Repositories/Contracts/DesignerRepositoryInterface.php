<?php

declare(strict_types=1);

namespace App\Modules\Designers\Repositories\Contracts;

use App\Modules\Designers\Models\Designer;

interface DesignerRepositoryInterface
{
    public function findActiveBySlug(string $slug): ?Designer;

    public function findById(int $id): ?Designer;
}
