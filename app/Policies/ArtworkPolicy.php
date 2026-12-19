<?php

declare(strict_types=1);

namespace App\Policies;

use App\Support\AdminActor;

final class ArtworkPolicy
{
    public function create(AdminActor $actor): bool
    {
        return $actor->hasAbility('artwork.create');
    }

    public function update(AdminActor $actor): bool
    {
        return $actor->hasAbility('artwork.update');
    }

    public function archive(AdminActor $actor): bool
    {
        return $actor->hasAbility('artwork.archive');
    }

    public function uploadCover(AdminActor $actor): bool
    {
        return $actor->hasAbility('media.upload');
    }
}
