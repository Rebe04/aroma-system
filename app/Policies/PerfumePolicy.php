<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Perfume;
use App\Models\User;

class PerfumePolicy
{
    private function manages(User $actor): bool
    {
        return in_array($actor->role, [Role::Superadmin, Role::Admin], true);
    }

    public function viewAny(User $actor): bool
    {
        return $this->manages($actor);
    }

    public function create(User $actor): bool
    {
        return $this->manages($actor);
    }

    public function update(User $actor, Perfume $perfume): bool
    {
        return $this->manages($actor);
    }

    public function delete(User $actor, Perfume $perfume): bool
    {
        return $this->manages($actor);
    }
}
