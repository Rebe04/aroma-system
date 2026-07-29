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
use App\Support\Arrears;
use App\Support\PayCycle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CompensationProfileController extends Controller
{
    public function edit(Request $request, User $user): Response
    {
        $this->authorize('viewAny', CompensationProfile::class);
        $this->ensureSeller($user);

        $profile = $user->compensationProfile()->with('tiers')->first();

        // Evita que Arrears::forSeller() vuelva a cargar el perfil por la
        // relacion perezosa: ya lo tenemos aqui mismo.
        $user->setRelation('compensationProfile', $profile);

        // query() puede devolver un arreglo con "?cycle[]=x": la prop solo
        // admite una cadena o nulo.
        $requestedCycle = $request->query('cycle');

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
            // Cambiar el esquema ahora reescribe lo que se le debe por estos meses:
            // no se prohibe, pero tiene que estar a la vista antes de guardar.
            'arrears' => collect(Arrears::forSeller($user))
                ->map(fn (string $cycle): array => ['value' => $cycle, 'label' => PayCycle::label($cycle)])
                ->all(),
            // El mes desde el que se entro, para poder volver a el al guardar.
            'cycle' => is_string($requestedCycle) ? $requestedCycle : null,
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

        // Quien estaba revisando abril quiere seguir en abril, no aterrizar en el
        // ciclo por defecto. query() puede devolver un arreglo con
        // "?cycle[]=x", y el redirect solo admite una cadena o nulo.
        $requestedCycle = $request->query('cycle');
        $cycle = is_string($requestedCycle) ? $requestedCycle : null;

        // La condicion es explicita, no necesaria: http_build_query() ya omite
        // las claves con valor nulo por su cuenta, asi que ['cycle' => null]
        // habria dado la misma URL. Se deja explicita porque decirlo en
        // codigo es mas claro que confiar en ese detalle de implementacion.
        return redirect()
            ->route('payroll.index', $cycle === null ? [] : ['cycle' => $cycle])
            ->with('success', 'Esquema de pago guardado.');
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
