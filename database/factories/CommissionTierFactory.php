<?php

namespace Database\Factories;

use App\Models\CommissionTier;
use App\Models\CompensationProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CommissionTier> */
class CommissionTierFactory extends Factory
{
    protected $model = CommissionTier::class;

    public function definition(): array
    {
        return [
            'compensation_profile_id' => CompensationProfile::factory(),
            'threshold_amount' => 10000000,
            'reward_value' => 100000,
        ];
    }
}
