<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SupplyInventoryItem> */
class SupplyInventoryItemFactory extends Factory
{
    protected $model = SupplyInventoryItem::class;

    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'supply_id' => Supply::factory(),
            'quantity' => fake()->randomFloat(3, 0, 100),
        ];
    }
}
