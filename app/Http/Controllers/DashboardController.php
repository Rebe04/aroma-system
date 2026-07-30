<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\CompensationProfile;
use App\Models\PayrollPayment;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\User;
use App\Support\CycleSales;
use App\Support\Earnings;
use App\Support\PayCycle;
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
            'earnings' => $this->earnings($request->user()),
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

    /**
     * Lo que el vendedor lleva ganado en el ciclo en curso.
     *
     * Se calcula al renderizar la pagina: no hay refresco automatico.
     *
     * Devuelve null cuando no corresponde mostrarlo, en vez de mandar los
     * datos con una bandera de ocultar: lo que no se envia no se puede
     * inspeccionar en las herramientas del navegador.
     *
     * @return array<string, mixed>|null
     */
    private function earnings(User $user): ?array
    {
        if ($user->role !== Role::Vendedor || Setting::get('show_earnings_widget', '1') !== '1') {
            return null;
        }

        $profile = $user->compensationProfile()->with('tiers')->first();

        if ($profile === null || ! $profile->shows_widget) {
            return null;
        }

        $cycle = PayCycle::current();
        $sales = Sale::summariesByUser($cycle, $user->id)->get($user->id) ?? CycleSales::empty();

        return [
            ...Earnings::for($profile, $sales),
            'cycle_label' => PayCycle::label($cycle),
            'type' => $profile->type->value,
            'next_tier' => $this->nextTier($profile, $sales->salesTotal),
            'pending' => $this->pendingForSeller($user, $profile),
        ];
    }

    /**
     * El proximo tope sin alcanzar y que tan cerca esta.
     *
     * El progreso se mide entre el tope anterior y el siguiente, no desde
     * cero, para que la barra refleje lo que falta y no lo que ya se cobro.
     *
     * @return array{threshold: float, reward: float, progress: float}|null
     */
    private function nextTier(CompensationProfile $profile, float $salesTotal): ?array
    {
        $previous = 0.0;

        foreach ($profile->tiers as $tier) {
            $threshold = (float) $tier->threshold_amount;

            if ($salesTotal < $threshold) {
                $span = $threshold - $previous;

                return [
                    'threshold' => $threshold,
                    'reward' => (float) $tier->reward_value,
                    'progress' => $span <= 0 ? 1.0 : round(min(1, max(0, ($salesTotal - $previous) / $span)), 4),
                ];
            }

            $previous = $threshold;
        }

        return null;
    }

    /**
     * Ciclos cerrados que el vendedor todavia tiene sin cobrar, maximo tres.
     *
     * El monto es una estimacion con el esquema vigente: la cifra
     * autoritativa es la que se congela al liquidar.
     *
     * @return array<int, array{cycle_label: string, total: float}>
     */
    private function pendingForSeller(User $user, CompensationProfile $profile): array
    {
        $lastClosed = PayCycle::lastClosed();
        $from = max(
            PayCycle::shift($lastClosed, -11),
            $profile->created_at->setTimezone(config('aroma.timezone'))->format(PayCycle::FORMAT),
        );

        $paid = PayrollPayment::query()->live()->where('user_id', $user->id)->pluck('cycle')->flip();

        return collect(PayCycle::range($from, $lastClosed))
            ->reverse()
            ->reject(fn (string $cycle): bool => $paid->has($cycle))
            ->take(3)
            ->map(fn (string $cycle): array => [
                'cycle_label' => PayCycle::label($cycle),
                'total' => Earnings::for(
                    $profile,
                    Sale::summariesByUser($cycle, $user->id)->get($user->id) ?? CycleSales::empty(),
                )['total'],
            ])
            ->values()
            ->all();
    }
}
