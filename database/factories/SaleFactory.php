<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Sale> */
class SaleFactory extends Factory
{
    protected $model = Sale::class;

    public function definition(): array
    {
        $subtotal = fake()->randomFloat(2, 1000, 20000);

        return [
            'shift_id' => Shift::factory(),
            'user_id' => User::factory(),
            'branch_id' => Branch::factory(),
            'subtotal' => $subtotal,
            'surcharge_total' => 0,
            'total' => $subtotal,
        ];
    }
}
