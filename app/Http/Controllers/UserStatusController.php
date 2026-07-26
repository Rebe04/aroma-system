<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class UserStatusController extends Controller
{
    public function update(User $user): RedirectResponse
    {
        $this->authorize('toggleStatus', $user);

        if ($user->is_active) {
            $this->ensureNotTheLastActiveSuperadmin($user);
        }

        $user->update(['is_active' => ! $user->is_active]);

        return back()->with(
            'success',
            $user->is_active ? 'Usuario habilitado.' : 'Usuario deshabilitado.',
        );
    }

    /**
     * @throws ValidationException
     */
    private function ensureNotTheLastActiveSuperadmin(User $user): void
    {
        if (! $user->isSuperadmin()) {
            return;
        }

        if (User::active()->where('role', Role::Superadmin)->count() > 1) {
            return;
        }

        throw ValidationException::withMessages([
            'user' => 'No puedes dejar el sistema sin ningún Superadmin activo.',
        ]);
    }
}
