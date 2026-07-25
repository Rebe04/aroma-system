<?php

namespace App\Enums;

enum OunceSource: string
{
    case Manual = 'manual';
    case Scale = 'scale';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Manual',
            self::Scale => 'Gramera',
        };
    }
}
