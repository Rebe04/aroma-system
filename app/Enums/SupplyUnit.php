<?php

namespace App\Enums;

enum SupplyUnit: string
{
    case Unit = 'unidad';
    case Liter = 'litro';
    case Milliliter = 'ml';
    case Drop = 'gota';
    case Gram = 'gramo';
    case Ounce = 'oz';

    public function label(): string
    {
        return match ($this) {
            self::Unit => 'Unidad',
            self::Liter => 'Litro',
            self::Milliliter => 'Mililitro',
            self::Drop => 'Gota',
            self::Gram => 'Gramo',
            self::Ounce => 'Onza',
        };
    }

    public function abbr(): string
    {
        return match ($this) {
            self::Unit => 'u',
            self::Liter => 'L',
            self::Milliliter => 'ml',
            self::Drop => 'gotas',
            self::Gram => 'g',
            self::Ounce => 'oz',
        };
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $u): array => ['value' => $u->value, 'label' => $u->label()],
            self::cases(),
        );
    }
}
