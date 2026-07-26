<?php

namespace App\Http\Controllers;

use App\Enums\SupplyType;
use App\Http\Requests\UpdateSettingRequest;
use App\Models\Setting;
use App\Models\Supply;
use Illuminate\Http\RedirectResponse;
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
            ],
            'alcoholOptions' => $options(SupplyType::Alcohol),
            'pheromoneOptions' => $options(SupplyType::Pheromone),
        ]);
    }

    public function update(UpdateSettingRequest $request): RedirectResponse
    {
        $data = $request->validated();

        Setting::set('pheromone_price_per_drop', (string) $data['pheromone_price_per_drop']);
        Setting::set('alcohol_supply_id', $data['alcohol_supply_id'] === null ? null : (string) $data['alcohol_supply_id']);
        Setting::set('pheromone_supply_id', $data['pheromone_supply_id'] === null ? null : (string) $data['pheromone_supply_id']);

        return back()->with('success', 'Ajustes guardados.');
    }
}
