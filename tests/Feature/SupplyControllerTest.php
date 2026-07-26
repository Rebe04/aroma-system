<?php

use App\Enums\Role;
use App\Enums\SupplyType;
use App\Enums\SupplyUnit;
use App\Models\Setting;
use App\Models\Supply;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('public'));

it('creates a container supply with an image and capacity', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->post(route('supplies.store'), [
            'type' => SupplyType::Container->value,
            'unit' => SupplyUnit::Unit->value,
            'name' => 'Envase Lujo 100ml',
            'price' => 1500,
            'capacity_ml' => 100,
            'image' => UploadedFile::fake()->image('envase.jpg'),
            'is_active' => true,
        ])->assertRedirect(route('supplies.index'));

    $supply = Supply::first();
    expect($supply->image_path)->not->toBeNull();
    Storage::disk('public')->assertExists($supply->image_path);
});

it('requires capacity_ml for a container', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->post(route('supplies.store'), [
            'type' => SupplyType::Container->value,
            'unit' => SupplyUnit::Unit->value,
            'name' => 'Envase sin capacidad',
        ])->assertSessionHasErrors('capacity_ml');
});

it('allows a non-container supply without capacity or price', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->post(route('supplies.store'), [
            'type' => SupplyType::Alcohol->value,
            'unit' => SupplyUnit::Liter->value,
            'name' => 'Alcohol etílico',
        ])->assertRedirect(route('supplies.index'));
});

it('forbids a vendedor', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Vendedor]))
        ->get(route('supplies.index'))->assertForbidden();
});

it('renders the edit page for a manager', function () {
    $supply = Supply::factory()->alcohol()->create();

    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->get(route('supplies.edit', $supply))
        ->assertOk();
});

it('forbids a vendedor from editing', function () {
    $supply = Supply::factory()->alcohol()->create();

    $this->actingAs(User::factory()->create(['role' => Role::Vendedor]))
        ->get(route('supplies.edit', $supply))
        ->assertForbidden();
});

it('replaces the previous image when updating with a new one', function () {
    $oldPath = UploadedFile::fake()->image('old.jpg')->store('supplies', 'public');
    $supply = Supply::factory()->container()->create(['image_path' => $oldPath]);

    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->patch(route('supplies.update', $supply), [
            'type' => $supply->type->value,
            'unit' => $supply->unit->value,
            'name' => $supply->name,
            'price' => $supply->price,
            'capacity_ml' => $supply->capacity_ml,
            'image' => UploadedFile::fake()->image('new.jpg'),
            'is_active' => true,
        ])->assertRedirect(route('supplies.index'));

    Storage::disk('public')->assertMissing($oldPath);

    $supply->refresh();
    expect($supply->image_path)->not->toBe($oldPath);
    Storage::disk('public')->assertExists($supply->image_path);
});

it('keeps the existing image when updating without a new one', function () {
    $path = UploadedFile::fake()->image('keep.jpg')->store('supplies', 'public');
    $supply = Supply::factory()->container()->create(['image_path' => $path]);

    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->patch(route('supplies.update', $supply), [
            'type' => $supply->type->value,
            'unit' => $supply->unit->value,
            'name' => 'Nombre actualizado',
            'price' => $supply->price,
            'capacity_ml' => $supply->capacity_ml,
            'is_active' => true,
        ])->assertRedirect(route('supplies.index'));

    Storage::disk('public')->assertExists($path);
    expect($supply->refresh()->image_path)->toBe($path);
});

it('deletes the image and soft deletes the supply on destroy', function () {
    $path = UploadedFile::fake()->image('trash.jpg')->store('supplies', 'public');
    $supply = Supply::factory()->container()->create(['image_path' => $path]);

    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->delete(route('supplies.destroy', $supply))
        ->assertRedirect(route('supplies.index'));

    Storage::disk('public')->assertMissing($path);
    expect(Supply::find($supply->id))->toBeNull();
    expect(Supply::withTrashed()->find($supply->id)->trashed())->toBeTrue();
});

it('refuses to delete a supply designated as alcohol or pheromone in Ajustes', function () {
    $alcohol = Supply::factory()->alcohol()->create();
    $pheromone = Supply::factory()->pheromone()->create();
    Setting::set('alcohol_supply_id', (string) $alcohol->id);
    Setting::set('pheromone_supply_id', (string) $pheromone->id);

    $admin = User::factory()->create(['role' => Role::Admin]);

    $this->actingAs($admin)
        ->delete(route('supplies.destroy', $alcohol))
        ->assertSessionHasErrors(['supply' => 'No puedes eliminar un insumo designado como alcohol o feromona en Ajustes. Cambia la designación antes de eliminarlo.']);
    $this->actingAs($admin)
        ->delete(route('supplies.destroy', $pheromone))
        ->assertSessionHasErrors('supply');

    expect(Supply::find($alcohol->id))->not->toBeNull()
        ->and(Supply::find($pheromone->id))->not->toBeNull();

    (new ReflectionProperty(Setting::class, 'memo'))->setValue(null, null);
});

it('persists is_active being toggled off when the key is missing from the update payload', function () {
    $supply = Supply::factory()->alcohol()->create(['is_active' => true]);

    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->patch(route('supplies.update', $supply), [
            'type' => $supply->type->value,
            'unit' => $supply->unit->value,
            'name' => $supply->name,
            // is_active intentionally omitted, as an unchecked checkbox would.
        ])->assertRedirect(route('supplies.index'));

    expect($supply->refresh()->is_active)->toBeFalse();
});
