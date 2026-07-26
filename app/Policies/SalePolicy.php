<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Shift;
use App\Models\User;

class SalePolicy
{
    public function viewAny(User $actor): bool
    {
        return in_array($actor->role, [Role::Superadmin, Role::Admin], true);
    }

    public function create(User $actor): bool
    {
        return $actor->branch_id !== null
            && Shift::query()->where('user_id', $actor->id)->whereNull('closed_at')->exists();
    }
}
