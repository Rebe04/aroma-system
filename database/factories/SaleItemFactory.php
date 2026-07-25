<?php

namespace Database\Factories;

use App\Models\Perfume;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Supply;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SaleItem> */
class SaleItemFactory extends Factory
{
    protected $model = SaleItem::class;

    public function definition(): array
    {
        return [
            'sale_id' => Sale::factory(),
            'container_id' => Supply::factory()->container(),
            'perfume_id' => Perfume::factory(),
            'ounces' => 2,
            'pheromone_drops' => 0,
            'price_per_oz' => 20,
            'container_price' => 0,
            'pheromone_price_per_drop' => 500,
            'line_total' => 40,
            'ounce_source' => 'manual',
        ];
    }
}
