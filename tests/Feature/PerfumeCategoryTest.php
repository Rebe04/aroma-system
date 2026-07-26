<?php

use App\Enums\Role;
use App\Models\Category;
use App\Models\Perfume;
use App\Models\User;

it('requires a category when creating a perfume', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->post(route('perfumes.store'), ['name' => 'Sin categoría', 'is_active' => true])
        ->assertSessionHasErrors('category_id');
});

it('stores the chosen category', function () {
    $category = Category::create(['name' => 'Nicho', 'price_per_oz' => 30]);
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->post(route('perfumes.store'), ['name' => 'Con categoría', 'category_id' => $category->id, 'is_active' => true])
        ->assertRedirect();
    expect(Perfume::where('name', 'Con categoría')->first()->category_id)->toBe($category->id);
});

it('rejects a category that is inactive', function () {
    $category = Category::create(['name' => 'Descontinuada', 'price_per_oz' => 15, 'is_active' => false]);
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->post(route('perfumes.store'), ['name' => 'Con categoría inactiva', 'category_id' => $category->id, 'is_active' => true])
        ->assertSessionHasErrors('category_id');
});

it('requires a category when updating a perfume', function () {
    $perfume = Perfume::factory()->create(['category_id' => Category::factory()->create()->id]);

    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->patch(route('perfumes.update', $perfume), ['name' => 'Editado', 'is_active' => true, 'category_id' => ''])
        ->assertSessionHasErrors('category_id');
});

it('updates the category on an existing perfume', function () {
    $original = Category::factory()->create();
    $newCategory = Category::factory()->create();
    $perfume = Perfume::factory()->create(['category_id' => $original->id]);

    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->patch(route('perfumes.update', $perfume), ['name' => $perfume->name, 'is_active' => true, 'category_id' => $newCategory->id])
        ->assertRedirect();

    expect($perfume->fresh()->category_id)->toBe($newCategory->id);
});

it('passes categoryOptions to the perfume create page', function () {
    $category = Category::create(['name' => 'Nicho', 'price_per_oz' => 30]);
    Category::create(['name' => 'Inactiva', 'price_per_oz' => 10, 'is_active' => false]);

    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->get(route('perfumes.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Perfumes/Create', false)
            ->has('categoryOptions', 1)
            ->where('categoryOptions.0.value', $category->id)
            ->where('categoryOptions.0.label', 'Nicho'));
});

it('passes categoryOptions to the perfume edit page', function () {
    $category = Category::create(['name' => 'Nicho', 'price_per_oz' => 30]);
    $perfume = Perfume::factory()->create(['category_id' => $category->id]);

    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->get(route('perfumes.edit', $perfume))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Perfumes/Edit', false)
            ->has('categoryOptions', 1)
            ->where('perfume.category_id', $category->id));
});

it('passes categoryOptions to the inventory index page for a user who can manage perfumes', function () {
    $category = Category::create(['name' => 'Nicho', 'price_per_oz' => 30]);

    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->get(route('inventory.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Inventory/Index', false)
            ->has('categoryOptions', 1)
            ->where('categoryOptions.0.value', $category->id));
});
