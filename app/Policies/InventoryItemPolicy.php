<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

class InventoryItemPolicy
{
    /**
     * All three roles reach the stock screen. A Vendedor is narrowed to their
     * own branch in the controller, not here.
     */
    public function viewAny(User $actor): bool
    {
        return true;
    }

    /**
     * Superadmin and Admin may restock any branch. A Vendedor may restock, but
     * only once they have a branch assigned — the branch itself is forced to
     * theirs in RestockInventoryRequest.
     */
    public function restock(User $actor): bool
    {
        if (in_array($actor->role, [Role::Superadmin, Role::Admin], true)) {
            return true;
        }

        return $actor->role === Role::Vendedor && $actor->branch_id !== null;
    }

    /**
     * Only Superadmin and Admin may set an absolute quantity (reconcile
     * physical vs system, record mermas). A Vendedor can add but never lower.
     */
    public function adjust(User $actor): bool
    {
        return in_array($actor->role, [Role::Superadmin, Role::Admin], true);
    }
}
