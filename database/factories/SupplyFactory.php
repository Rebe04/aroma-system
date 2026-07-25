<?php

namespace Database\Factories;

use App\Enums\SupplyType;
use App\Enums\SupplyUnit;
use App\Models\Supply;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Supply> */
class SupplyFactory extends Factory
{
    protected $model = Supply::class;

    public function definition(): array
    {
        return [
            'type' => SupplyType::Other,
            'unit' => SupplyUnit::Unit,
            'name' => fake()->words(2, true),
            'price' => null,
            'capacity_ml' => null,
            'image_path' => null,
            'is_active' => true,
        ];
    }

    public function container(int $capacityMl = 100, float $price = 0): static
    {
        return $this->state(fn () => [
            'type' => SupplyType::Container,
            'unit' => SupplyUnit::Unit,
            'name' => "Envase {$capacityMl}ml",
            'price' => $price,
            'capacity_ml' => $capacityMl,
        ]);
    }

    public function alcohol(): static
    {
        return $this->state(fn () => [
            'type' => SupplyType::Alcohol,
            'unit' => SupplyUnit::Liter,
            'name' => 'Alcohol etílico',
        ]);
    }

    public function pheromone(): static
    {
        return $this->state(fn () => [
            'type' => SupplyType::Pheromone,
            'unit' => SupplyUnit::Drop,
            'name' => 'Feromona',
        ]);
    }
}
