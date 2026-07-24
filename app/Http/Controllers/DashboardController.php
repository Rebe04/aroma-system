<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $canSeeMetrics = $request->user()->can('viewAny', User::class);

        return Inertia::render('Dashboard', [
            'stats' => $canSeeMetrics ? $this->stats() : null,
            'roleDistribution' => $canSeeMetrics ? $this->roleDistribution() : null,
            'recentLogins' => $canSeeMetrics ? $this->recentLogins() : null,
        ]);
    }

    /**
     * @return array{total: int, active: int, inactive: int, administrators: int}
     */
    private function stats(): array
    {
        return [
            'total' => User::count(),
            'active' => User::active()->count(),
            'inactive' => User::where('is_active', false)->count(),
            'administrators' => User::whereIn('role', [Role::Superadmin, Role::Admin])->count(),
        ];
    }

    /**
     * @return array<int, array{role: string, label: string, tone: string, count: int}>
     */
    private function roleDistribution(): array
    {
        $counts = User::query()
            ->selectRaw('role, count(*) as aggregate')
            ->groupBy('role')
            ->pluck('aggregate', 'role');

        return array_map(fn (Role $role): array => [
            'role' => $role->value,
            'label' => $role->label(),
            'tone' => $role->tone(),
            'count' => (int) ($counts[$role->value] ?? 0),
        ], Role::cases());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function recentLogins(): array
    {
        return User::query()
            ->whereNotNull('last_login_at')
            ->orderByDesc('last_login_at')
            ->take(5)
            ->get()
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'initials' => $user->initials(),
                'role_label' => $user->role->label(),
                'role_tone' => $user->role->tone(),
                'last_login_at' => $user->last_login_at->toIso8601String(),
            ])
            ->all();
    }
}
