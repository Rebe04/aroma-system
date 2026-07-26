<?php

use App\Enums\Role;
use App\Models\Category;
use App\Models\User;

it('lists categories for a manager', function () {
    Category::create(['name' => 'Nicho', 'price_per_oz' => 30]);
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->get(route('categories.index'))->assertOk();
});

it('creates a category', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->post(route('categories.store'), ['name' => 'Diseñador', 'price_per_oz' => 20, 'is_active' => true])
        ->assertRedirect(route('categories.index'));
    expect(Category::where('name', 'Diseñador')->exists())->toBeTrue();
});

it('rejects a duplicate name', function () {
    Category::create(['name' => 'Nicho', 'price_per_oz' => 30]);
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->post(route('categories.store'), ['name' => 'Nicho', 'price_per_oz' => 10, 'is_active' => true])
        ->assertSessionHasErrors('name');
});

it('forbids a vendedor', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Vendedor]))
        ->get(route('categories.index'))->assertForbidden();
});

it('allows reusing the name of a soft deleted category', function () {
    $deleted = Category::create(['name' => 'Nicho', 'price_per_oz' => 30]);
    $deleted->delete();

    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->post(route('categories.store'), ['name' => 'Nicho', 'price_per_oz' => 25, 'is_active' => true])
        ->assertRedirect(route('categories.index'));

    expect(Category::where('name', 'Nicho')->exists())->toBeTrue();
});
