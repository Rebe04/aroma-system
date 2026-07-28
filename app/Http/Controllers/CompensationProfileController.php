<?php

namespace App\Http\Controllers;

use App\Actions\SaveCompensationProfile;
use App\Enums\CommissionType;
use App\Enums\CompensationType;
use App\Enums\Role;
use App\Http\Requests\UpdateCompensationProfileRequest;
use App\Models\CommissionTier;
use App\Models\CompensationProfile;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class CompensationProfileController extends Controller
{
    public function edit(User $user): Response
    {
        $this->authorize('viewAny', CompensationProfile::class);
        $this->ensureSeller($user);

        $profile = $user->compensationProfile()->with('tiers')->first();

        return Inertia::render('Payroll/Compensation', [
            'seller' => [
                'id' => $user->id,
                'name' => $user->name,
                'branch' => $user->branch?->name,
            ],
            'profile' => $profile === null ? null : [
                'type' => $profile->type->value,
                'base_salary' => (float) $profile->base_salary,
                'commission_rate' => $profile->commission_rate === null ? null : (float) $profile->commission_rate,
                'tier_type' => $profile->tier_type?->value,
                'shows_widget' => $profile->shows_widget,
                'tiers' => $profile->tiers->map(fn (CommissionTier $tier): array => [
                    'threshold_amount' => (float) $tier->threshold_amount,
                    'reward_value' => (float) $tier->reward_value,
                ])->all(),
            ],
            'typeOptions' => CompensationType::options(),
            'tierTypeOptions' => CommissionType::options(),
            'widgetGloballyOn' => Setting::get('show_earnings_widget', '1') === '1',
        ]);
    }

    public function update(
        UpdateCompensationProfileRequest $request,
        User $user,
        SaveCompensationProfile $action,
    ): RedirectResponse {
        $this->ensureSeller($user);

        $action->handle($user, $request->validated());

        return redirect()->route('payroll.index')->with('success', 'Esquema de pago guardado.');
    }

    /**
     * El esquema aplica solo a Vendedores: Admin y Superadmin no se liquidan
     * aqui, y pedir el formulario de uno es pedir algo que no existe.
     */
    private function ensureSeller(User $user): void
    {
        abort_unless($user->role === Role::Vendedor, 404);
    }
}
