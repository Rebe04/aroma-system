<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\PayrollPayment;
use App\Models\User;

class PayrollPaymentPolicy
{
    private function isManager(User $actor): bool
    {
        return in_array($actor->role, [Role::Superadmin, Role::Admin], true);
    }

    /**
     * Todos entran al historial; el controlador acota la consulta por rol.
     *
     * El alcance se decide en el servidor y no con un filtro que el
     * navegador pueda cambiar.
     */
    public function viewAny(User $actor): bool
    {
        return true;
    }

    public function view(User $actor, PayrollPayment $payment): bool
    {
        return $this->isManager($actor) || $actor->id === $payment->user_id;
    }

    public function create(User $actor): bool
    {
        return $this->isManager($actor);
    }

    public function void(User $actor, PayrollPayment $payment): bool
    {
        return $this->isManager($actor);
    }

    public function export(User $actor): bool
    {
        return $this->isManager($actor);
    }
}
