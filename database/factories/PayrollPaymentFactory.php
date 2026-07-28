<?php

namespace Database\Factories;

use App\Enums\CompensationType;
use App\Enums\Role;
use App\Models\PayrollPayment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PayrollPayment> */
class PayrollPaymentFactory extends Factory
{
    protected $model = PayrollPayment::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'cycle' => '2026-07',
            'compensation_type' => CompensationType::Fixed,
            'sales_total' => 15000000,
            'base_salary' => 1400000,
            'commission_total' => 250000,
            'calculated_amount' => 1650000,
            'paid_amount' => 1650000,
            'breakdown' => [
                ['concepto' => 'Salario base', 'detalle' => null, 'monto' => 1400000.0],
                ['concepto' => 'Tope alcanzado', 'detalle' => 'Ventas ≥ $10.000.000', 'monto' => 100000.0],
                ['concepto' => 'Tope alcanzado', 'detalle' => 'Ventas ≥ $15.000.000', 'monto' => 150000.0],
            ],
            'note' => null,
            'paid_at' => now(),
            'paid_by_id' => User::factory()->state(['role' => Role::Admin]),
        ];
    }

    public function voided(string $reason = 'Monto equivocado'): static
    {
        return $this->state(fn (): array => [
            'voided_at' => now(),
            // Admin y no el vendedor por defecto de UserFactory: quien anula
            // es un administrador, y un Vendedor de mas ensucia toda prueba
            // que cuente cuantos hay.
            'voided_by_id' => User::factory()->state(['role' => Role::Admin]),
            'void_reason' => $reason,
        ]);
    }
}
