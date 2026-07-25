<?php

use App\Models\Branch;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->branch = Branch::factory()->create();
});

it('assigns a branch when creating a user', function () {
    $this->actingAs($this->admin)->post('/usuarios', [
        'name' => 'Vendedora Centro',
        'email' => 'centro@aroma.test',
        'role' => 'vendedor',
        'branch_id' => $this->branch->id,
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'is_active' => true,
    ])->assertRedirect(route('users.index'));

    expect(User::where('email', 'centro@aroma.test')->first()->branch_id)->toBe($this->branch->id);
});

it('updates the branch of a user', function () {
    $vendedor = User::factory()->vendedor()->create();

    $this->actingAs($this->admin)->patch("/usuarios/{$vendedor->id}", [
        'name' => $vendedor->name,
        'email' => $vendedor->email,
        'role' => 'vendedor',
        'branch_id' => $this->branch->id,
        'is_active' => true,
    ])->assertRedirect(route('users.index'));

    expect($vendedor->fresh()->branch_id)->toBe($this->branch->id);
});

it('ignores a branch change a user makes to their own account', function () {
    $branchA = Branch::factory()->create();
    $branchB = Branch::factory()->create();
    $admin = User::factory()->admin()->create(['branch_id' => $branchA->id]);

    $this->actingAs($admin)->patch("/usuarios/{$admin->id}", [
        'name' => $admin->name,
        'email' => $admin->email,
        'role' => 'admin',
        'is_active' => true,
        'branch_id' => $branchB->id,
    ])->assertRedirect(route('users.index'));

    expect($admin->fresh()->branch_id)->toBe($branchA->id);
});

it('rejects a branch that does not exist', function () {
    $this->actingAs($this->admin)->post('/usuarios', [
        'name' => 'X',
        'email' => 'x@aroma.test',
        'role' => 'vendedor',
        'branch_id' => 9999,
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertSessionHasErrors('branch_id');
});

it('shares the assigned branch as a prop', function () {
    $vendedor = User::factory()->vendedor()->create(['branch_id' => $this->branch->id]);

    $this->actingAs($vendedor)
        ->get('/dashboard')
        ->assertInertia(fn ($page) => $page
            ->where('auth.user.branch.id', $this->branch->id)
            ->where('auth.user.branch.name', $this->branch->name));
});

it('counts the users assigned to a branch on the list', function () {
    User::factory()->count(2)->create(['branch_id' => $this->branch->id]);

    $this->actingAs($this->admin)
        ->get('/sucursales')
        ->assertInertia(fn ($page) => $page
            ->where('branches.data.0.users_count', 2));
});
