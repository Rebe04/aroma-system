<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    /**
     * Columns the list may be ordered by, mapped to their database column.
     * Anything not in this map is ignored, which keeps the sort parameter
     * from reaching the query builder unchecked.
     *
     * @var array<string, string>
     */
    private const SORTABLE = [
        'name' => 'name',
        'role' => 'role',
        'last_login_at' => 'last_login_at',
        'created_at' => 'created_at',
    ];

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', User::class);

        $actor = $request->user();

        $search = trim((string) $request->string('search'));
        $role = $request->string('role')->toString();
        $status = $request->string('status')->toString() ?: 'activos';
        $sort = $request->string('sort')->toString();
        $sort = array_key_exists($sort, self::SORTABLE) ? $sort : 'name';
        $direction = $request->string('direction')->toString() === 'desc' ? 'desc' : 'asc';

        $users = User::query()
            ->when($status === 'eliminados', fn (Builder $q) => $q->onlyTrashed())
            ->when($status === 'activos', fn (Builder $q) => $q->where('is_active', true))
            ->when($status === 'inactivos', fn (Builder $q) => $q->where('is_active', false))
            ->when($search !== '', fn (Builder $q) => $q->where(
                fn (Builder $inner) => $inner
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
            ))
            ->when(
                Role::tryFrom($role) !== null,
                fn (Builder $q) => $q->where('role', $role)
            )
            ->orderBy(self::SORTABLE[$sort], $direction)
            ->paginate(15)
            ->withQueryString()
            ->through(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'initials' => $user->initials(),
                'role' => $user->role->value,
                'role_label' => $user->role->label(),
                'role_tone' => $user->role->tone(),
                'is_active' => $user->is_active,
                'is_self' => $actor->is($user),
                'deleted_at' => $user->deleted_at?->toIso8601String(),
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'created_at' => $user->created_at->toIso8601String(),
                'can' => [
                    'update' => $actor->can('update', $user),
                    'delete' => $actor->can('delete', $user),
                    'restore' => $actor->can('restore', $user),
                    'toggleStatus' => $actor->can('toggleStatus', $user),
                    'resetPassword' => $actor->can('resetPassword', $user),
                ],
            ]);

        return Inertia::render('Users/Index', [
            'users' => $users,
            'filters' => [
                'search' => $search,
                'role' => $role,
                'status' => $status,
                'sort' => $sort,
                'direction' => $direction,
            ],
            'roleOptions' => Role::options(...$actor->role->assignableRoles()),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', User::class);

        return Inertia::render('Users/Create', [
            'roleOptions' => Role::options(...$request->user()->role->assignableRoles()),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $this->authorize('create', User::class);

        User::create($request->safe()->only(['name', 'email', 'password', 'role', 'is_active']));

        return to_route('users.index')->with('success', 'Usuario creado.');
    }

    public function edit(Request $request, User $user): Response
    {
        $this->authorize('update', $user);

        return Inertia::render('Users/Edit', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
                'is_active' => $user->is_active,
            ],
            'roleOptions' => Role::options(...$request->user()->role->assignableRoles()),
            'canResetPassword' => $request->user()->can('resetPassword', $user),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $user->update($request->safe()->only(['name', 'email', 'role', 'is_active']));

        return to_route('users.index')->with('success', 'Usuario actualizado.');
    }

    public function destroy(User $user): RedirectResponse
    {
        $this->authorize('delete', $user);

        $this->ensureNotTheLastActiveSuperadmin($user);

        $user->delete();

        return to_route('users.index')->with('success', 'Usuario eliminado.');
    }

    /**
     * The system must always keep one Superadmin able to sign in. This is
     * not a question of authority — not even a legitimate Superadmin may
     * do it — so it lives here rather than in the policy.
     *
     * @throws ValidationException
     */
    private function ensureNotTheLastActiveSuperadmin(User $user): void
    {
        if (! $user->isSuperadmin() || ! $user->is_active) {
            return;
        }

        if (User::active()->where('role', Role::Superadmin)->count() > 1) {
            return;
        }

        throw ValidationException::withMessages([
            'user' => 'No podés dejar el sistema sin ningún Superadmin activo.',
        ]);
    }
}
