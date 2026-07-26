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

    public function close(User $actor): bool
    {
        return $actor->branch_id !== null;
    }
}
