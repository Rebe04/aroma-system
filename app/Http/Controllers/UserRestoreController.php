<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;

class UserRestoreController extends Controller
{
    public function update(User $user): RedirectResponse
    {
        $this->authorize('restore', $user);

        $user->restore();

        return back()->with('success', 'Usuario restaurado.');
    }
}
