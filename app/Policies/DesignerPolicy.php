<?php

declare(strict_types=1);

namespace App\Policies;

use App\Support\AdminActor;

final class DesignerPolicy
{
    public function updateContacts(AdminActor $actor): bool
    {
        return $actor->hasAbility('designer.contacts.update');
    }
}
