<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

class ProductInventoryItemPolicy
{
    public function viewAny(User $actor): bool
    {
        return true;
    }

    public function restock(User $actor): bool
    {
        if (in_array($actor->role, [Role::Superadmin, Role::Admin], true)) {
            return true;
        }

        return $actor->role === Role::Vendedor && $actor->branch_id !== null;
    }

    public function adjust(User $actor): bool
    {
        return in_array($actor->role, [Role::Superadmin, Role::Admin], true);
    }
}
