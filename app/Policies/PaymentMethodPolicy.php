<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

class PaymentMethodPolicy
{
    private function isManager(User $actor): bool
    {
        return in_array($actor->role, [Role::Superadmin, Role::Admin], true);
    }

    public function viewAny(User $actor): bool
    {
        return $this->isManager($actor);
    }

    public function create(User $actor): bool
    {
        return $this->isManager($actor);
    }

    public function update(User $actor): bool
    {
        return $this->isManager($actor);
    }

    public function delete(User $actor): bool
    {
        return $this->isManager($actor);
    }
}
