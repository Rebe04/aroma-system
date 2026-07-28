<?php

namespace App\Actions;

use App\Models\CompensationProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SaveCompensationProfile
{
    /**
     * Crea o actualiza el esquema de un vendedor y reemplaza sus topes.
     *
     * @param  array<string, mixed>  $data  ya validado por UpdateCompensationProfileRequest
     */
    public function handle(User $seller, array $data): CompensationProfile
    {
        return DB::transaction(function () use ($seller, $data): CompensationProfile {
            $profile = CompensationProfile::updateOrCreate(
                ['user_id' => $seller->id],
                [
                    'type' => $data['type'],
                    'base_salary' => $data['base_salary'],
                    'commission_rate' => $data['commission_rate'],
                    'tier_type' => $data['tier_type'],
                    'shows_widget' => $data['shows_widget'] ?? true,
                ],
            );

            // Los topes se reemplazan, no se fusionan: el formulario manda la
            // lista completa, y fusionar dejaria vivos los que el empleador
            // acaba de borrar en pantalla.
            $profile->tiers()->delete();

            $profile->tiers()->createMany(
                collect($data['tiers'] ?? [])
                    ->sortBy(fn (array $tier): float => (float) $tier['threshold_amount'])
                    ->map(fn (array $tier): array => [
                        'threshold_amount' => $tier['threshold_amount'],
                        'reward_value' => $tier['reward_value'],
                    ])
                    ->values()
                    ->all(),
            );

            return $profile->load('tiers');
        });
    }
}
