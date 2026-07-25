<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Shift> */
class ShiftFactory extends Factory
{
    protected $model = Shift::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'branch_id' => Branch::factory(),
            'opened_at' => now()->subHours(2),
            'closed_at' => null,
            'opening_float' => 1000,
        ];
    }

    public function closed(): static
    {
        return $this->state(fn () => [
            'closed_at' => now(),
            'counted_amount' => 1000,
            'sales_total' => 0,
            'sales_count' => 0,
            'difference' => 0,
        ]);
    }
}
