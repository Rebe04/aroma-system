<?php

namespace App\Enums;

enum CompensationType: string
{
    case Commission = 'comision';
    case Fixed = 'salario_fijo';

    public function label(): string
    {
        return match ($this) {
            self::Commission => 'Comisión',
            self::Fixed => 'Salario fijo',
        };
    }

    /** Token de color semantico, igual que Role::tone(). */
    public function tone(): string
    {
        return match ($this) {
            self::Commission => 'info',
            self::Fixed => 'primary',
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
