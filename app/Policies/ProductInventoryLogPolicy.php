<?php

namespace App\Policies;

use App\Models\User;

class ProductInventoryLogPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isSuperadmin();
    }
}
