<?php

use App\Models\Branch;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->vendedor = User::factory()->vendedor()->create();
});

it('refuses the list to a vendedor', function () {
    $this->actingAs($this->vendedor)->get('/sucursales')->assertForbidden();
});

it('shows the list to an admin', function () {
    Branch::factory()->create(['name' => 'Sucursal Centro']);

    $this->actingAs($this->admin)
        ->get('/sucursales')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Branches/Index', false)
            ->has('branches.data', 1)
            ->where('branches.data.0.name', 'Sucursal Centro'));
});

it('lets an admin create a branch', function () {
    $this->actingAs($this->admin)->post('/sucursales', [
        'name' => 'Sucursal Norte',
        'address' => 'Av. Siempre Viva 742',
        'phone' => '11-5555-5555',
        'is_active' => true,
    ])->assertRedirect(route('branches.index'));

    expect(Branch::where('name', 'Sucursal Norte')->exists())->toBeTrue();
});

it('validates the name is required', function () {
    $this->actingAs($this->admin)->post('/sucursales', ['name' => ''])->assertSessionHasErrors('name');
});

it('lets an admin update a branch', function () {
    $branch = Branch::factory()->create();

    $this->actingAs($this->admin)
        ->patch("/sucursales/{$branch->id}", ['name' => 'Nombre Nuevo', 'is_active' => false])
        ->assertRedirect(route('branches.index'));

    expect($branch->fresh())->name->toBe('Nombre Nuevo')->is_active->toBeFalse();
});

it('soft deletes a branch', function () {
    $branch = Branch::factory()->create();

    $this->actingAs($this->admin)->delete("/sucursales/{$branch->id}")->assertRedirect();

    expect(Branch::find($branch->id))->toBeNull()
        ->and(Branch::withTrashed()->find($branch->id))->not->toBeNull();
});

it('refuses store and destroy to a vendedor', function () {
    $branch = Branch::factory()->create();

    $this->actingAs($this->vendedor)->post('/sucursales', ['name' => 'X'])->assertForbidden();
    $this->actingAs($this->vendedor)->delete("/sucursales/{$branch->id}")->assertForbidden();
});
