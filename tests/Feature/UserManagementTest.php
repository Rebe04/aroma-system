<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->superadmin = User::factory()->superadmin()->create();
    $this->admin = User::factory()->admin()->create();
    $this->vendedor = User::factory()->vendedor()->create();
});

describe('listing', function () {
    it('refuses a vendedor', function () {
        $this->actingAs($this->vendedor)->get('/usuarios')->assertForbidden();
    });

    it('refuses a guest', function () {
        $this->get('/usuarios')->assertRedirect(route('login'));
    });

    it('shows the list to an admin', function () {
        $this->actingAs($this->admin)->get('/usuarios')->assertOk();
    });

    it('filters by search term', function () {
        User::factory()->create(['name' => 'Rosa Mosqueta', 'email' => 'rosa@aroma.test']);

        $this->actingAs($this->admin)
            ->get('/usuarios?search=Mosqueta')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('users.data', 1)
                ->where('users.data.0.name', 'Rosa Mosqueta'));
    });

    it('filters by role', function () {
        $this->actingAs($this->superadmin)
            ->get('/usuarios?role=admin')
            ->assertInertia(fn ($page) => $page
                ->has('users.data', 1)
                ->where('users.data.0.role', 'admin'));
    });

    it('filters by status', function () {
        User::factory()->inactive()->create();
        $trashed = User::factory()->create();
        $trashed->delete();

        $this->actingAs($this->superadmin)
            ->get('/usuarios?status=inactivos')
            ->assertInertia(fn ($page) => $page->has('users.data', 1));

        $this->actingAs($this->superadmin)
            ->get('/usuarios?status=eliminados')
            ->assertInertia(fn ($page) => $page->has('users.data', 1));

        // Default: only active, non-deleted.
        $this->actingAs($this->superadmin)
            ->get('/usuarios')
            ->assertInertia(fn ($page) => $page->has('users.data', 3));
    });

    it('marks the acting user as self and blocks destructive actions on them', function () {
        $this->actingAs($this->admin)
            ->get('/usuarios?search='.$this->admin->email)
            ->assertInertia(fn ($page) => $page
                ->where('users.data.0.is_self', true)
                ->where('users.data.0.can.delete', false)
                ->where('users.data.0.can.toggleStatus', false)
                ->where('users.data.0.can.update', true));
    });
});

describe('creating', function () {
    it('lets an admin create a vendedor', function () {
        $this->actingAs($this->admin)->post('/usuarios', [
            'name' => 'Nueva Vendedora',
            'email' => 'nueva@aroma.test',
            'role' => 'vendedor',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'is_active' => true,
        ])->assertRedirect(route('users.index'));

        expect(User::where('email', 'nueva@aroma.test')->first())
            ->not->toBeNull()
            ->role->toBe(Role::Vendedor);
    });

    it('refuses to let an admin mint a superadmin', function () {
        $this->actingAs($this->admin)->post('/usuarios', [
            'name' => 'Colado',
            'email' => 'colado@aroma.test',
            'role' => 'superadmin',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertSessionHasErrors('role');

        expect(User::where('email', 'colado@aroma.test')->exists())->toBeFalse();
    });

    it('lets a superadmin mint another superadmin', function () {
        $this->actingAs($this->superadmin)->post('/usuarios', [
            'name' => 'Segundo Super',
            'email' => 'super2@aroma.test',
            'role' => 'superadmin',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertRedirect(route('users.index'));

        expect(User::where('email', 'super2@aroma.test')->first()->role)
            ->toBe(Role::Superadmin);
    });

    it('refuses a vendedor', function () {
        $this->actingAs($this->vendedor)->post('/usuarios', [
            'name' => 'X',
            'email' => 'x@aroma.test',
            'role' => 'vendedor',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertForbidden();
    });

    it('rejects an email already used by a soft deleted user', function () {
        $trashed = User::factory()->create(['email' => 'vuelve@aroma.test']);
        $trashed->delete();

        $this->actingAs($this->admin)->post('/usuarios', [
            'name' => 'Otro',
            'email' => 'vuelve@aroma.test',
            'role' => 'vendedor',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertSessionHasErrors('email');
    });
});

describe('updating', function () {
    it('refuses an admin editing a superadmin', function () {
        $this->actingAs($this->admin)
            ->patch("/usuarios/{$this->superadmin->id}", [
                'name' => 'Hackeado',
                'email' => $this->superadmin->email,
                'role' => 'admin',
            ])->assertForbidden();

        expect($this->superadmin->fresh()->role)->toBe(Role::Superadmin);
    });

    it('refuses an admin promoting someone to superadmin', function () {
        $this->actingAs($this->admin)
            ->patch("/usuarios/{$this->vendedor->id}", [
                'name' => $this->vendedor->name,
                'email' => $this->vendedor->email,
                'role' => 'superadmin',
            ])->assertSessionHasErrors('role');

        expect($this->vendedor->fresh()->role)->toBe(Role::Vendedor);
    });

    it('lets an admin edit a vendedor', function () {
        $this->actingAs($this->admin)
            ->patch("/usuarios/{$this->vendedor->id}", [
                'name' => 'Nombre Corregido',
                'email' => $this->vendedor->email,
                'role' => 'vendedor',
            ])->assertRedirect(route('users.index'));

        expect($this->vendedor->fresh()->name)->toBe('Nombre Corregido');
    });

    it('refuses to let the sole active superadmin demote themselves', function () {
        $this->actingAs($this->superadmin)
            ->patch("/usuarios/{$this->superadmin->id}", [
                'name' => $this->superadmin->name,
                'email' => $this->superadmin->email,
                'role' => 'admin',
                'is_active' => true,
            ])->assertRedirect(route('users.index'));

        expect($this->superadmin->fresh()->role)->toBe(Role::Superadmin)
            ->and(User::active()->where('role', Role::Superadmin)->count())->toBe(1);
    });

    it('refuses to let the sole active superadmin disable themselves', function () {
        $this->actingAs($this->superadmin)
            ->patch("/usuarios/{$this->superadmin->id}", [
                'name' => $this->superadmin->name,
                'email' => $this->superadmin->email,
                'role' => 'superadmin',
                'is_active' => false,
            ])->assertRedirect(route('users.index'));

        expect($this->superadmin->fresh()->is_active)->toBeTrue()
            ->and(User::active()->where('role', Role::Superadmin)->count())->toBe(1);
    });

    it('still lets a user change their own name and email', function () {
        $this->actingAs($this->admin)
            ->patch("/usuarios/{$this->admin->id}", [
                'name' => 'Nombre Propio Corregido',
                'email' => 'nuevo-correo@aroma.test',
                'role' => 'admin',
                'is_active' => true,
            ])->assertRedirect(route('users.index'));

        $fresh = $this->admin->fresh();

        expect($fresh->name)->toBe('Nombre Propio Corregido')
            ->and($fresh->email)->toBe('nuevo-correo@aroma.test');
    });

    it('still lets a superadmin change another user role and status', function () {
        $this->actingAs($this->superadmin)
            ->patch("/usuarios/{$this->admin->id}", [
                'name' => $this->admin->name,
                'email' => $this->admin->email,
                'role' => 'vendedor',
                'is_active' => false,
            ])->assertRedirect(route('users.index'));

        $fresh = $this->admin->fresh();

        expect($fresh->role)->toBe(Role::Vendedor)
            ->and($fresh->is_active)->toBeFalse();
    });
});

describe('status toggle', function () {
    it('disables without soft deleting', function () {
        $this->actingAs($this->admin)
            ->patch("/usuarios/{$this->vendedor->id}/estado")
            ->assertRedirect();

        $fresh = $this->vendedor->fresh();

        expect($fresh->is_active)->toBeFalse()
            ->and($fresh->deleted_at)->toBeNull();
    });

    it('re-enables a disabled user', function () {
        $target = User::factory()->inactive()->create();

        $this->actingAs($this->admin)->patch("/usuarios/{$target->id}/estado");

        expect($target->fresh()->is_active)->toBeTrue();
    });

    it('records the date on both sides of the switch', function () {
        // De aqui sale la ausencia que la nomina le descuenta al vendedor. La
        // sella un evento del modelo, asi que hay que probarla por la ruta de
        // verdad: un update del query builder no dispara eventos y dejaria las
        // fechas en null sin que ninguna prueba del modelo se entere.
        $target = User::factory()->create();

        $this->travelTo('2026-03-20 15:00:00');
        $this->actingAs($this->admin)->patch("/usuarios/{$target->id}/estado");

        $this->travelTo('2026-07-10 15:00:00');
        $this->actingAs($this->admin)->patch("/usuarios/{$target->id}/estado");

        expect($target->fresh()->deactivated_at->toDateString())->toBe('2026-03-20')
            ->and($target->fresh()->reactivated_at->toDateString())->toBe('2026-07-10');
    });

    it('refuses to disable oneself', function () {
        $this->actingAs($this->admin)
            ->patch("/usuarios/{$this->admin->id}/estado")
            ->assertForbidden();

        expect($this->admin->fresh()->is_active)->toBeTrue();
    });

    it('allows disabling a superadmin while another active one remains', function () {
        $other = User::factory()->superadmin()->create();

        $this->actingAs($this->superadmin)
            ->patch("/usuarios/{$other->id}/estado")
            ->assertRedirect();

        expect($other->fresh()->is_active)->toBeFalse();
    });

    it('blocks the toggle when only one active superadmin remains', function () {
        $other = User::factory()->superadmin()->create();

        $this->actingAs($other)
            ->patch("/usuarios/{$this->superadmin->id}/estado")
            ->assertRedirect();

        // Now only $other is active. Even a Superadmin — who has authority
        // over every other Superadmin — may not disable the last one: this
        // proves the integrity lock itself, not just the policy. An Admin
        // is not used here because they never have authority over a
        // Superadmin regardless (that would only prove the policy fires).
        $this->actingAs($this->superadmin)
            ->patch("/usuarios/{$other->id}/estado")
            ->assertSessionHasErrors('user');

        expect($other->fresh()->is_active)->toBeTrue();
    });
});

describe('deleting and restoring', function () {
    it('soft deletes without removing the row', function () {
        $this->actingAs($this->admin)
            ->delete("/usuarios/{$this->vendedor->id}")
            ->assertRedirect();

        expect(User::find($this->vendedor->id))->toBeNull()
            ->and(User::withTrashed()->find($this->vendedor->id))->not->toBeNull();
    });

    it('refuses to delete oneself', function () {
        $this->actingAs($this->admin)
            ->delete("/usuarios/{$this->admin->id}")
            ->assertForbidden();

        expect(User::find($this->admin->id))->not->toBeNull();
    });

    it('refuses an admin deleting the last active superadmin (policy)', function () {
        $this->actingAs($this->admin)
            ->delete("/usuarios/{$this->superadmin->id}")
            ->assertForbidden();
    });

    it('blocks deleting the last active superadmin', function () {
        $other = User::factory()->superadmin()->create();

        $this->actingAs($other)
            ->patch("/usuarios/{$this->superadmin->id}/estado");

        // Now only $other is active. Even a Superadmin — who has authority
        // over every other Superadmin — may not delete the last one: this
        // proves the integrity lock itself, not just the policy. An Admin
        // is not used here because they never have authority over a
        // Superadmin regardless (that would only prove the policy fires).
        $this->actingAs($this->superadmin)
            ->delete("/usuarios/{$other->id}")
            ->assertSessionHasErrors('user');

        expect(User::find($other->id))->not->toBeNull();
    });

    it('restores a soft deleted user', function () {
        $this->vendedor->delete();

        $this->actingAs($this->admin)
            ->patch("/usuarios/{$this->vendedor->id}/restaurar")
            ->assertRedirect();

        expect(User::find($this->vendedor->id))->not->toBeNull();
    });

    it('returns 404 when acting on a soft deleted user through a normal route', function () {
        $this->vendedor->delete();

        $this->actingAs($this->admin)
            ->patch("/usuarios/{$this->vendedor->id}/estado")
            ->assertNotFound();
    });
});

describe('password reset by an administrator', function () {
    it('lets an admin reset a vendedor password', function () {
        $this->actingAs($this->admin)
            ->patch("/usuarios/{$this->vendedor->id}/contrasena", [
                'password' => 'NuevaClave123!',
                'password_confirmation' => 'NuevaClave123!',
            ])->assertRedirect();

        expect(Hash::check('NuevaClave123!', $this->vendedor->fresh()->password))
            ->toBeTrue();
    });

    it('refuses an admin resetting a superadmin password', function () {
        $this->actingAs($this->admin)
            ->patch("/usuarios/{$this->superadmin->id}/contrasena", [
                'password' => 'NuevaClave123!',
                'password_confirmation' => 'NuevaClave123!',
            ])->assertForbidden();
    });
});
