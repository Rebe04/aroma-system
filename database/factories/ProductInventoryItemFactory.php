<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductInventoryItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProductInventoryItem> */
class ProductInventoryItemFactory extends Factory
{
    protected $model = ProductInventoryItem::class;

    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'product_id' => Product::factory(),
            'quantity' => fake()->numberBetween(1, 50),
        ];
    }
}
