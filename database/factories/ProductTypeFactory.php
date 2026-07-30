<?php

namespace Database\Factories;

use App\Models\ProductType;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProductType> */
class ProductTypeFactory extends Factory
{
    protected $model = ProductType::class;

    public function definition(): array
    {
        return [
            // unique() sobre la palabra: el indice unico de la tabla rechaza
            // el segundo tipo homonimo, y una fabrica que choca consigo misma
            // convierte cualquier prueba en un fallo intermitente.
            'name' => ucfirst(fake()->unique()->word()),
            'is_active' => true,
        ];
    }
}
