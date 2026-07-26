<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Shift;
use App\Models\User;

class ShiftPolicy
{
    private function isManager(User $actor): bool
    {
        return in_array($actor->role, [Role::Superadmin, Role::Admin], true);
    }

    public function viewAny(User $actor): bool
    {
        return true; // vendedor sees own; controller narrows the query
    }

    public function view(User $actor, Shift $shift): bool
    {
        return $this->isManager($actor) || $shift->user_id === $actor->id;
    }

    public function open(User $actor): bool
    {
        return $actor->branch_id !== null;
    }

    /**
     * Class-level check (CloseShiftRequest, "can I close shifts at all") when
     * $shift is omitted; instance-level check ("can I close this one") when
     * it's given — a manager may view any shift but may only close their own,
     * so viewing and closing are deliberately different gates.
     */
    public function close(User $actor, ?Shift $shift = null): bool
    {
        if ($actor->branch_id === null) {
            return false;
        }

        return $shift === null || $shift->user_id === $actor->id;
    }
}
