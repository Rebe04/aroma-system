<?php

namespace App\Enums;

enum Role: string
{
    case Superadmin = 'superadmin';
    case Admin = 'admin';
    case Vendedor = 'vendedor';

    /**
     * Human readable name shown in the interface.
     */
    public function label(): string
    {
        return match ($this) {
            self::Superadmin => 'Superadmin',
            self::Admin => 'Admin',
            self::Vendedor => 'Vendedor',
        };
    }

    /**
     * Hierarchy weight. Higher outranks lower.
     */
    public function level(): int
    {
        return match ($this) {
            self::Superadmin => 30,
            self::Admin => 20,
            self::Vendedor => 10,
        };
    }

    /**
     * Semantic colour token used by the RoleBadge component.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Superadmin => 'secondary',
            self::Admin => 'primary',
            self::Vendedor => 'info',
        };
    }

    /**
     * Roles this role is allowed to assign when creating or editing a user.
     *
     * An Admin cannot mint a Superadmin: doing so would let them escalate
     * past the restriction that keeps Superadmins out of their reach.
     *
     * @return array<int, self>
     */
    public function assignableRoles(): array
    {
        return match ($this) {
            self::Superadmin => [self::Superadmin, self::Admin, self::Vendedor],
            self::Admin => [self::Admin, self::Vendedor],
            self::Vendedor => [],
        };
    }

    /**
     * Shape the given roles for a select input.
     *
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(self ...$roles): array
    {
        return array_map(
            fn (self $role): array => ['value' => $role->value, 'label' => $role->label()],
            $roles,
        );
    }
}
