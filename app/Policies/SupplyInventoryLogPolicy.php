<?php

namespace App\Policies;

use App\Models\User;

class SupplyInventoryLogPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isSuperadmin();
    }
}
