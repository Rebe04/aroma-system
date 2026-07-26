<?php

use App\Actions\OpenShift;
use App\Enums\Role;
use App\Models\Branch;
use App\Models\Category;
use App\Models\InventoryItem;
use App\Models\Perfume;
use App\Models\Sale;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
use App\Models\User;

it('shows the open-shift panel when no shift is open', function () {
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);
    $this->actingAs($user)->get(route('pos.index'))->assertOk();
});

it('registers a sale against the open shift and deducts stock', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => $branch->id]);
    app(OpenShift::class)->handle($user, 1000);
    $category = Category::create(['name' => 'Diseñador', 'price_per_oz' => 20]);
    $perfume = Perfume::factory()->create(['category_id' => $category->id]);
    $container = Supply::factory()->container(100, 0)->create();
    InventoryItem::factory()->create(['branch_id' => $branch->id, 'perfume_id' => $perfume->id, 'quantity_oz' => 5]);
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $container->id, 'quantity' => 10]);

    $this->actingAs($user)->post(route('sales.store'), [
        'items' => [['container_id' => $container->id, 'perfume_id' => $perfume->id, 'ounces' => 2, 'pheromone_drops' => 0]],
    ])->assertRedirect();

    expect(Sale::count())->toBe(1)
        ->and((float) InventoryItem::first()->quantity_oz)->toBe(3.00);
});

it('forbids a sale without an open shift', function () {
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);
    $this->actingAs($user)->post(route('sales.store'), [
        'items' => [['container_id' => 1, 'perfume_id' => 1, 'ounces' => 2, 'pheromone_drops' => 0]],
    ])->assertForbidden();
});
