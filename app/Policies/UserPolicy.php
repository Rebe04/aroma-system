<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

class UserPolicy
{
    /**
     * Only management roles get to see the user list at all.
     */
    public function viewAny(User $actor): bool
    {
        return in_array($actor->role, [Role::Superadmin, Role::Admin], true);
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    public function view(User $actor, User $target): bool
    {
        return $actor->is($target) || $actor->canManage($target);
    }

    /**
     * Editing allows self, so a user can correct their own record. The
     * destructive abilities below deliberately do not.
     */
    public function update(User $actor, User $target): bool
    {
        return $actor->is($target) || $actor->canManage($target);
    }

    public function delete(User $actor, User $target): bool
    {
        return $actor->canManage($target);
    }

    public function restore(User $actor, User $target): bool
    {
        return $actor->canManage($target);
    }

    public function toggleStatus(User $actor, User $target): bool
    {
        return $actor->canManage($target);
    }

    public function resetPassword(User $actor, User $target): bool
    {
        return $actor->canManage($target);
    }
}
