<?php

use App\Actions\RestockInventory;
use App\Models\Branch;
use App\Models\Category;
use App\Models\InventoryItem;
use App\Models\InventoryLog;
use App\Models\Perfume;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->vendedor = User::factory()->vendedor()->create();
    $this->category = Category::factory()->create();
});

it('refuses the perfume list to a vendedor', function () {
    $this->actingAs($this->vendedor)->get('/perfumes')->assertForbidden();
});

it('shows the list to an admin', function () {
    Perfume::factory()->create(['name' => 'Ámbar Real']);

    $this->actingAs($this->admin)
        ->get('/perfumes')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Perfumes/Index', false)
            ->has('perfumes.data', 1)
            ->where('perfumes.data.0.name', 'Ámbar Real'));
});

it('lets an admin create a perfume and auto-assigns a uuid', function () {
    $this->actingAs($this->admin)->post('/perfumes', [
        'name' => 'Sándalo Místico',
        'description' => 'Amaderado intenso.',
        'category_id' => $this->category->id,
        'is_active' => true,
    ])->assertRedirect(route('perfumes.index'));

    $perfume = Perfume::where('name', 'Sándalo Místico')->first();
    expect($perfume)->not->toBeNull()->and($perfume->uuid)->not->toBeNull();
});

it('validates the name is required', function () {
    $this->actingAs($this->admin)->post('/perfumes', ['name' => ''])->assertSessionHasErrors('name');
});

it('lets an admin create a perfume with initial stock and records a movement', function () {
    $branch = Branch::factory()->create();

    $this->actingAs($this->admin)->post('/perfumes', [
        'name' => 'Vainilla Negra',
        'description' => 'Dulce y profundo.',
        'category_id' => $this->category->id,
        'is_active' => true,
        'branch_id' => $branch->id,
        'ounces' => 8.5,
    ])->assertRedirect(route('perfumes.index'));

    $perfume = Perfume::where('name', 'Vainilla Negra')->first();
    expect($perfume)->not->toBeNull();

    $item = InventoryItem::where('branch_id', $branch->id)->where('perfume_id', $perfume->id)->first();
    expect($item)->not->toBeNull()
        ->and((float) $item->quantity_oz)->toBe(8.5);

    $log = InventoryLog::where('inventory_item_id', $item->id)->first();
    expect($log)->not->toBeNull()
        ->and((float) $log->quantity_before)->toBe(0.0)
        ->and((float) $log->quantity_after)->toBe(8.5)
        ->and($log->user_id)->toBe($this->admin->id);
});

it('lets an admin create a perfume without initial stock and creates no inventory item', function () {
    $this->actingAs($this->admin)->post('/perfumes', [
        'name' => 'Cedro Puro',
        'category_id' => $this->category->id,
        'is_active' => true,
    ])->assertRedirect(route('perfumes.index'));

    $perfume = Perfume::where('name', 'Cedro Puro')->first();
    expect($perfume)->not->toBeNull();

    expect(InventoryItem::where('perfume_id', $perfume->id)->exists())->toBeFalse();
});

it('requires a branch when ounces are given for initial stock', function () {
    $this->actingAs($this->admin)->post('/perfumes', [
        'name' => 'Rosa Salvaje',
        'is_active' => true,
        'ounces' => 5,
    ])->assertSessionHasErrors('branch_id');

    expect(Perfume::where('name', 'Rosa Salvaje')->exists())->toBeFalse();
});

it('rejects a non-positive amount of initial stock ounces', function () {
    $branch = Branch::factory()->create();

    $this->actingAs($this->admin)->post('/perfumes', [
        'name' => 'Jazmín Blanco',
        'is_active' => true,
        'branch_id' => $branch->id,
        'ounces' => 0,
    ])->assertSessionHasErrors('ounces');
});

it('rejects initial stock targeting a soft-deleted branch', function () {
    $branch = Branch::factory()->create();
    $branch->delete();

    $this->actingAs($this->admin)->post('/perfumes', [
        'name' => 'Musgo Real',
        'is_active' => true,
        'branch_id' => $branch->id,
        'ounces' => 5,
    ])->assertSessionHasErrors('branch_id');
});

it('rolls back the perfume when seeding the initial stock fails', function () {
    $branch = Branch::factory()->create();

    // Force the stock-seeding step to blow up after the perfume row is created,
    // proving the create is atomic — no orphan catalog entry may survive.
    $this->mock(RestockInventory::class)
        ->shouldReceive('add')
        ->andThrow(new RuntimeException('seed failed'));

    $this->withoutExceptionHandling();

    expect(fn () => $this->actingAs($this->admin)->post('/perfumes', [
        'name' => 'Perfume Fantasma',
        'category_id' => $this->category->id,
        'is_active' => true,
        'branch_id' => $branch->id,
        'ounces' => 5,
    ]))->toThrow(RuntimeException::class);

    expect(Perfume::where('name', 'Perfume Fantasma')->exists())->toBeFalse();
});

it('lets an admin update a perfume', function () {
    $perfume = Perfume::factory()->create(['category_id' => $this->category->id]);

    $this->actingAs($this->admin)
        ->patch("/perfumes/{$perfume->id}", ['name' => 'Nuevo Nombre', 'category_id' => $this->category->id, 'is_active' => false])
        ->assertRedirect(route('perfumes.index'));

    expect($perfume->fresh())->name->toBe('Nuevo Nombre')->is_active->toBeFalse();
});

it('soft deletes a perfume', function () {
    $perfume = Perfume::factory()->create();

    $this->actingAs($this->admin)->delete("/perfumes/{$perfume->id}")->assertRedirect();

    expect(Perfume::find($perfume->id))->toBeNull();
});
