<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleProductItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SaleProductItem> */
class SaleProductItemFactory extends Factory
{
    protected $model = SaleProductItem::class;

    public function definition(): array
    {
        $quantity = fake()->numberBetween(1, 3);
        $unitPrice = fake()->randomFloat(2, 50000, 400000);

        return [
            'sale_id' => Sale::factory(),
            'product_id' => Product::factory(),
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'commission_per_unit' => 0,
            'line_total' => round($quantity * $unitPrice, 2),
        ];
    }
}
