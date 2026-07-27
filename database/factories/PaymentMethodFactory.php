<?php

namespace Database\Factories;

use App\Enums\SurchargeType;
use App\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PaymentMethod> */
class PaymentMethodFactory extends Factory
{
    protected $model = PaymentMethod::class;

    public function definition(): array
    {
        return [
            'name' => ucfirst(fake()->unique()->words(2, true)),
            'is_active' => true,
            'counts_as_cash' => false,
            'collects_reference' => false,
            'reference_required' => false,
            'surcharge_type' => null,
            'surcharge_value' => null,
            'sort_order' => 0,
        ];
    }

    public function cash(): static
    {
        return $this->state(fn (): array => ['counts_as_cash' => true]);
    }

    public function percent(float $value): static
    {
        return $this->state(fn (): array => [
            'surcharge_type' => SurchargeType::Percent,
            'surcharge_value' => $value,
        ]);
    }

    public function fixed(float $value): static
    {
        return $this->state(fn (): array => [
            'surcharge_type' => SurchargeType::Fixed,
            'surcharge_value' => $value,
        ]);
    }

    public function withReference(bool $required = true): static
    {
        return $this->state(fn (): array => [
            'collects_reference' => true,
            'reference_required' => $required,
        ]);
    }
}
