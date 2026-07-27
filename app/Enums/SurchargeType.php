<?php

namespace App\Enums;

enum SurchargeType: string
{
    case Percent = 'porcentual';
    case Fixed = 'fijo';

    public function label(): string
    {
        return match ($this) {
            self::Percent => 'Porcentual',
            self::Fixed => 'Fijo',
        };
    }

    /**
     * Recargo en pesos sobre el monto pagado con este medio.
     *
     * El calculo vive aqui y no en el modelo para que exista en un solo lugar:
     * lo usan RegisterSale al congelar el pago y el dialogo de cobro al
     * previsualizarlo, y los dos tienen que dar exactamente el mismo numero.
     */
    public function on(float $amount, float $value): float
    {
        return round(match ($this) {
            self::Percent => $amount * $value / 100,
            self::Fixed => $value,
        }, 2);
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $t): array => ['value' => $t->value, 'label' => $t->label()],
            self::cases(),
        );
    }
}
