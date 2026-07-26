<?php

use App\Enums\Role;
use App\Enums\SupplyType;
use App\Enums\SupplyUnit;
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
