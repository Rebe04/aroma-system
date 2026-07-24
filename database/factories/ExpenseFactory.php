<?php

namespace Database\Factories;

use App\Enums\ExpenseCategory;
use App\Models\Branch;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Expense>
 */
class ExpenseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'user_id' => User::factory(),
            'category' => fake()->randomElement(ExpenseCategory::cases()),
            'concept' => fake()->sentence(3),
            'amount' => fake()->randomFloat(2, 100, 50000),
            'quantity' => null,
            'unit' => null,
            'spent_at' => fake()->dateTimeBetween('-1 month', 'now')->format('Y-m-d'),
        ];
    }
}
