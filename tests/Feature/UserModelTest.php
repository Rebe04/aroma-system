<?php

use App\Enums\Role;
use App\Models\User;

it('exposes the three roles with their hierarchy levels', function () {
    expect(Role::Superadmin->level())->toBe(30)
        ->and(Role::Admin->level())->toBe(20)
        ->and(Role::Vendedor->level())->toBe(10);
});

it('labels each role in Spanish', function () {
    expect(Role::Superadmin->label())->toBe('Superadmin')
        ->and(Role::Admin->label())->toBe('Admin')
        ->and(Role::Vendedor->label())->toBe('Vendedor');
});

it('limits which roles each role may assign', function () {
    expect(Role::Superadmin->assignableRoles())
        ->toBe([Role::Superadmin, Role::Admin, Role::Vendedor]);

    expect(Role::Admin->assignableRoles())
        ->toBe([Role::Admin, Role::Vendedor]);

    expect(Role::Vendedor->assignableRoles())->toBe([]);
});

it('shapes roles as select options', function () {
    expect(Role::options(Role::Admin, Role::Vendedor))->toBe([
        ['value' => 'admin', 'label' => 'Admin'],
        ['value' => 'vendedor', 'label' => 'Vendedor'],
    ]);
});

it('defaults new users to vendedor and active', function () {
    $user = User::factory()->create();

    expect($user->role)->toBe(Role::Vendedor)
        ->and($user->is_active)->toBeTrue()
        ->and($user->last_login_at)->toBeNull()
        ->and($user->deleted_at)->toBeNull();
});

it('casts the role column to the enum', function () {
    $user = User::factory()->admin()->create();

    expect($user->role)->toBeInstanceOf(Role::class)
        ->and($user->role)->toBe(Role::Admin);
});

it('scopes to active users only', function () {
    User::factory()->count(2)->create();
    User::factory()->inactive()->create();

    expect(User::active()->count())->toBe(2)
        ->and(User::count())->toBe(3);
});

it('soft deletes without removing the row or touching is_active', function () {
    $user = User::factory()->create();

    $user->delete();

    expect(User::find($user->id))->toBeNull()
        ->and(User::withTrashed()->find($user->id))->not->toBeNull()
        ->and(User::withTrashed()->find($user->id)->is_active)->toBeTrue();
});

it('builds up to two initials from the name', function () {
    expect(User::factory()->make(['name' => 'Ana Gomez'])->initials())->toBe('AG')
        ->and(User::factory()->make(['name' => 'Ana'])->initials())->toBe('A')
        ->and(User::factory()->make(['name' => 'ana maria gomez'])->initials())->toBe('AM');
});

describe('activity timestamps', function () {
    it('stamps the departure when a user is disabled and the return when they come back', function () {
        $user = User::factory()->create();

        $this->travelTo('2026-03-20 15:00:00');
        $user->update(['is_active' => false]);

        $this->travelTo('2026-07-10 15:00:00');
        $user->update(['is_active' => true]);

        expect($user->fresh()->deactivated_at->toDateString())->toBe('2026-03-20')
            ->and($user->fresh()->reactivated_at->toDateString())->toBe('2026-07-10');
    });

    it('leaves both dates alone when is_active is written without changing', function () {
        $user = User::factory()->create();

        $user->update(['name' => 'Nombre Corregido', 'is_active' => true]);

        expect($user->fresh()->deactivated_at)->toBeNull()
            ->and($user->fresh()->reactivated_at)->toBeNull();
    });

    it('does not read a user created disabled as a departure', function () {
        // Nadie se fue: es alguien que todavia no empieza.
        expect(User::factory()->inactive()->create()->deactivated_at)->toBeNull();
    });
});

describe('canManage', function () {
    it('lets a superadmin manage every other user', function () {
        $actor = User::factory()->superadmin()->create();

        expect($actor->canManage(User::factory()->superadmin()->create()))->toBeTrue()
            ->and($actor->canManage(User::factory()->admin()->create()))->toBeTrue()
            ->and($actor->canManage(User::factory()->vendedor()->create()))->toBeTrue();
    });

    it('lets an admin manage everyone except a superadmin', function () {
        $actor = User::factory()->admin()->create();

        expect($actor->canManage(User::factory()->superadmin()->create()))->toBeFalse()
            ->and($actor->canManage(User::factory()->admin()->create()))->toBeTrue()
            ->and($actor->canManage(User::factory()->vendedor()->create()))->toBeTrue();
    });

    it('lets a vendedor manage nobody', function () {
        $actor = User::factory()->vendedor()->create();

        expect($actor->canManage(User::factory()->vendedor()->create()))->toBeFalse();
    });

    it('never lets anyone manage themselves', function () {
        $superadmin = User::factory()->superadmin()->create();

        expect($superadmin->canManage($superadmin))->toBeFalse();
    });
});
