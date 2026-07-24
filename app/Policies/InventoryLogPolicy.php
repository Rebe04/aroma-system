<?php

namespace App\Policies;

use App\Models\User;

class InventoryLogPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isSuperadmin();
    }
}
