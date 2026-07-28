<?php

namespace App\Http\Controllers;

use App\Enums\SupplyType;
use App\Http\Requests\UpdateSettingRequest;
use App\Models\Setting;
use App\Models\Supply;
use App\Support\Branding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class SettingController extends Controller
{
    public function edit(): Response
    {
        $this->authorize('viewAny', Setting::class);

        $options = fn (SupplyType $type) => Supply::query()->active()->ofType($type)
            ->orderBy('name')->get(['id', 'name'])
            ->map(fn (Supply $s) => ['value' => $s->id, 'label' => $s->name]);

        return Inertia::render('Settings/Edit', [
            'settings' => [
                'pheromone_price_per_drop' => Setting::get('pheromone_price_per_drop', '0'),
                'alcohol_supply_id' => Setting::get('alcohol_supply_id'),
                'pheromone_supply_id' => Setting::get('pheromone_supply_id'),
                'business_name' => Setting::get('business_name', ''),
                'business_nit' => Setting::get('business_nit', ''),
                'show_earnings_widget' => Setting::get('show_earnings_widget', '1') === '1',
            ],
            'alcoholOptions' => $options(SupplyType::Alcohol),
            'pheromoneOptions' => $options(SupplyType::Pheromone),
            'logoUrl' => Setting::get('business_logo_path') === null
                ? null
                : Storage::disk('public')->url(Setting::get('business_logo_path')),
        ]);
    }

    public function update(UpdateSettingRequest $request): RedirectResponse
    {
        $data = $request->validated();

        Setting::set('pheromone_price_per_drop', (string) $data['pheromone_price_per_drop']);
        Setting::set('alcohol_supply_id', ($data['alcohol_supply_id'] ?? null) === null ? null : (string) $data['alcohol_supply_id']);
        Setting::set('pheromone_supply_id', ($data['pheromone_supply_id'] ?? null) === null ? null : (string) $data['pheromone_supply_id']);
        Setting::set('business_name', trim((string) ($data['business_name'] ?? '')) ?: null);
        Setting::set('business_nit', trim((string) ($data['business_nit'] ?? '')) ?: null);
        Setting::set('show_earnings_widget', ($data['show_earnings_widget'] ?? true) ? '1' : '0');

        $this->saveLogo($request);

        return back()->with('success', 'Ajustes guardados.');
    }

    /**
     * Guarda, reemplaza o quita el logo del negocio.
     *
     * Reemplazarlo borra el archivo anterior, igual que hace
     * SupplyController con las imagenes de insumos: dejarlo en el disco
     * acumula archivos que ya nadie referencia.
     */
    private function saveLogo(Request $request): void
    {
        $current = Setting::get('business_logo_path');

        if ($request->boolean('remove_logo')) {
            if ($current !== null) {
                Storage::disk('public')->delete($current);
            }

            Setting::set('business_logo_path', null);

            return;
        }

        if (! $request->hasFile('logo')) {
            return;
        }

        if ($current !== null) {
            Storage::disk('public')->delete($current);
        }

        Setting::set('business_logo_path', $request->file('logo')->store('branding', 'public'));
    }
}
