<?php

namespace App\Enums;

enum ExpenseCategory: string
{
    case Alcohol = 'alcohol';
    case Feromonas = 'feromonas';
    case Insumo = 'insumo';
    case General = 'general';

    public function label(): string
    {
        return match ($this) {
            self::Alcohol => 'Alcohol',
            self::Feromonas => 'Feromonas',
            self::Insumo => 'Insumo',
            self::General => 'General',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Alcohol => 'info',
            self::Feromonas => 'secondary',
            self::Insumo => 'primary',
            self::General => 'warning',
        };
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $c): array => ['value' => $c->value, 'label' => $c->label()],
            self::cases(),
        );
    }
}
