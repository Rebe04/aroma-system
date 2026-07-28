<?php

namespace App\Enums;

/**
 * Como se premia un tope de ventas.
 *
 * Repite los valores de SurchargeType a proposito en vez de reutilizarlo:
 * un recargo es un costo que el negocio le cobra al cliente y una comision
 * es dinero que el negocio le paga a un empleado. Compartir el enum ataria
 * dos conceptos que hoy coinciden por casualidad.
 */
enum CommissionType: string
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

    /** @return array<int, array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(
            fn (self $type): array => ['value' => $type->value, 'label' => $type->label()],
            self::cases(),
        );
    }
}
