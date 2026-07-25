<?php

namespace App\Enums;

enum SupplyType: string
{
    case Container = 'envase';
    case Alcohol = 'alcohol';
    case Pheromone = 'feromona';
    case Other = 'otro';

    public function label(): string
    {
        return match ($this) {
            self::Container => 'Envase',
            self::Alcohol => 'Alcohol',
            self::Pheromone => 'Feromona',
            self::Other => 'Otro',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Container => 'primary',
            self::Alcohol => 'info',
            self::Pheromone => 'secondary',
            self::Other => 'warning',
        };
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
