<?php

use App\Models\Product;
use App\Models\ProductType;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('lists product types for an admin', function () {
    ProductType::factory()->create(['name' => 'Splash']);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('product-types.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ProductTypes/Index')
            ->has('productTypes.data', 1)
            ->where('productTypes.data.0.name', 'Splash'));
});

it('counts how many products each type classifies', function () {
    $type = ProductType::factory()->create();
    Product::factory()->count(3)->for($type)->create();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('product-types.index'))
        ->assertInertia(fn (Assert $page) => $page->where('productTypes.data.0.products_count', 3));
});

it('creates a product type', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->post(route('product-types.store'), ['name' => 'Crema', 'is_active' => true])
        ->assertRedirect(route('product-types.index'))
        ->assertSessionHas('success');

    expect(ProductType::where('name', 'Crema')->exists())->toBeTrue();
});

it('updates and deletes a product type', function () {
    $admin = User::factory()->admin()->create();
    $type = ProductType::factory()->create(['name' => 'Cremas']);

    $this->actingAs($admin)
        ->patch(route('product-types.update', $type), ['name' => 'Crema', 'is_active' => false])
        ->assertRedirect(route('product-types.index'));

    expect($type->refresh()->name)->toBe('Crema')
        ->and($type->is_active)->toBeFalse();

    $this->actingAs($admin)->delete(route('product-types.destroy', $type))->assertRedirect();

    expect(ProductType::find($type->id))->toBeNull()
        ->and(ProductType::withTrashed()->find($type->id))->not->toBeNull();
});

// El indice unico de la tabla cuenta los borrados, asi que la validacion
// tambien: excluirlos dejaria pasar un nombre que la base rechaza con un 500
// en vez de un mensaje de formulario.
it('refuses a name already taken by a deleted type', function () {
    ProductType::factory()->create(['name' => 'Original'])->delete();

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('product-types.store'), ['name' => 'Original', 'is_active' => true])
        ->assertSessionHasErrors('name');
});

it('lets a type keep its own name when edited', function () {
    $type = ProductType::factory()->create(['name' => 'Original']);

    $this->actingAs(User::factory()->admin()->create())
        ->patch(route('product-types.update', $type), ['name' => 'Original', 'is_active' => true])
        ->assertSessionHasNoErrors();
});

it('keeps a vendedor out of product types', function () {
    $vendedor = User::factory()->vendedor()->create();
    $type = ProductType::factory()->create();

    $this->actingAs($vendedor)->get(route('product-types.index'))->assertForbidden();
    $this->actingAs($vendedor)->post(route('product-types.store'), ['name' => 'X'])->assertForbidden();
    $this->actingAs($vendedor)->patch(route('product-types.update', $type), ['name' => 'X'])->assertForbidden();
    $this->actingAs($vendedor)->delete(route('product-types.destroy', $type))->assertForbidden();
});

it('shares the manageProducts flag with the front end', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.user.can.manageProducts', true));

    $this->actingAs(User::factory()->vendedor()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.user.can.manageProducts', false));
});
