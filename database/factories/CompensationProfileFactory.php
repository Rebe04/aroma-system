<?php

namespace Database\Factories;

use App\Enums\CommissionType;
use App\Enums\CompensationType;
use App\Models\CompensationProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CompensationProfile> */
class CompensationProfileFactory extends Factory
{
    protected $model = CompensationProfile::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => CompensationType::Commission,
            'base_salary' => 0,
            'commission_rate' => 3,
            'tier_type' => null,
            'shows_widget' => true,
        ];
    }

    public function commission(float $rate = 3): static
    {
        return $this->state(fn (): array => [
            'type' => CompensationType::Commission,
            'base_salary' => 0,
            'commission_rate' => $rate,
            'tier_type' => null,
        ]);
    }

    public function fixed(float $baseSalary = 1400000, ?CommissionType $tierType = CommissionType::Fixed): static
    {
        return $this->state(fn (): array => [
            'type' => CompensationType::Fixed,
            'base_salary' => $baseSalary,
            'commission_rate' => null,
            'tier_type' => $tierType,
        ]);
    }

    public function hidden(): static
    {
        return $this->state(fn (): array => ['shows_widget' => false]);
    }
}
