<?php

namespace Database\Factories;

use App\Models\InventoryItem;
use App\Models\InventoryLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InventoryLog>
 */
class InventoryLogFactory extends Factory
{
    public function definition(): array
    {
        return [
            'inventory_item_id' => InventoryItem::factory(),
            'user_id' => User::factory(),
            'quantity_before' => 0,
            'quantity_after' => fake()->randomFloat(2, 1, 50),
        ];
    }
}
