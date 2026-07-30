<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductType;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        return [
            'sku' => null,
            'product_type_id' => ProductType::factory(),
            'name' => fake()->words(2, true),
            'description' => null,
            'price' => fake()->randomFloat(2, 50000, 400000),
            // Por omision no comisiona: la comision es la excepcion, y una
            // fabrica que la reparte sola contamina las pruebas de nomina.
            'commission_per_unit' => 0,
            'image_path' => null,
            'is_active' => true,
        ];
    }
}
