<?php

use App\Actions\RestockSupply;
use App\Enums\Role;
use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\Perfume;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
use App\Models\User;

it('restocks a supply, forcing a vendedor to their branch', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => $branch->id]);
    $supply = Supply::factory()->alcohol()->create();

    $this->actingAs($user)->post(route('supply-inventory.restock'), [
        'branch_id' => Branch::factory()->create()->id, // should be overwritten
        'supply_id' => $supply->id,
        'quantity' => 3.5,
    ])->assertRedirect();

    expect((float) SupplyInventoryItem::where('branch_id', $branch->id)->where('supply_id', $supply->id)->first()->quantity)->toBe(3.5);
});

it('lets a manager adjust a supply to an absolute quantity with a reason', function () {
    $branch = Branch::factory()->create();
    $supply = Supply::factory()->container()->create();
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $supply->id, 'quantity' => 50]);

    $this->actingAs(User::factory()->create(['role' => Role::Admin]))->post(route('supply-inventory.adjust'), [
        'branch_id' => $branch->id, 'supply_id' => $supply->id, 'quantity' => 42, 'reason' => 'Conteo',
    ])->assertRedirect();

    expect((float) SupplyInventoryItem::first()->quantity)->toBe(42.0);
});

it('forbids a vendedor from adjusting supply stock', function () {
    $branch = Branch::factory()->create();
    $supply = Supply::factory()->container()->create();
    $this->actingAs(User::factory()->create(['role' => Role::Vendedor, 'branch_id' => $branch->id]))
        ->post(route('supply-inventory.adjust'), ['branch_id' => $branch->id, 'supply_id' => $supply->id, 'quantity' => 1, 'reason' => 'x'])
        ->assertForbidden();
});

it('lets a manager adjust extract stock down with a reason', function () {
    $branch = Branch::factory()->create();
    $perfume = Perfume::factory()->create();
    InventoryItem::factory()->create(['branch_id' => $branch->id, 'perfume_id' => $perfume->id, 'quantity_oz' => 10]);
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))->post(route('inventory.adjust'), [
        'branch_id' => $branch->id, 'perfume_id' => $perfume->id, 'quantity' => 8, 'reason' => 'Merma',
    ])->assertRedirect();
    expect((float) InventoryItem::first()->quantity_oz)->toBe(8.00);
});

it('forbids a vendedor from adjusting extract stock', function () {
    $branch = Branch::factory()->create();
    $perfume = Perfume::factory()->create();
    InventoryItem::factory()->create(['branch_id' => $branch->id, 'perfume_id' => $perfume->id, 'quantity_oz' => 10]);

    $this->actingAs(User::factory()->create(['role' => Role::Vendedor, 'branch_id' => $branch->id]))
        ->post(route('inventory.adjust'), ['branch_id' => $branch->id, 'perfume_id' => $perfume->id, 'quantity' => 1, 'reason' => 'x'])
        ->assertForbidden();

    expect((float) InventoryItem::first()->quantity_oz)->toBe(10.0);
});

it('rejects a negative quantity when adjusting supply stock', function () {
    $branch = Branch::factory()->create();
    $supply = Supply::factory()->container()->create();
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $supply->id, 'quantity' => 10]);

    $this->actingAs(User::factory()->create(['role' => Role::Admin]))->post(route('supply-inventory.adjust'), [
        'branch_id' => $branch->id, 'supply_id' => $supply->id, 'quantity' => -1, 'reason' => 'x',
    ])->assertSessionHasErrors(['quantity' => 'La cantidad no puede ser negativa.']);

    expect((float) SupplyInventoryItem::first()->quantity)->toBe(10.0);
});

it('rejects a negative quantity when adjusting extract stock', function () {
    $branch = Branch::factory()->create();
    $perfume = Perfume::factory()->create();
    InventoryItem::factory()->create(['branch_id' => $branch->id, 'perfume_id' => $perfume->id, 'quantity_oz' => 10]);

    $this->actingAs(User::factory()->create(['role' => Role::Admin]))->post(route('inventory.adjust'), [
        'branch_id' => $branch->id, 'perfume_id' => $perfume->id, 'quantity' => -1, 'reason' => 'x',
    ])->assertSessionHasErrors(['quantity' => 'La cantidad no puede ser negativa.']);

    expect((float) InventoryItem::first()->quantity_oz)->toBe(10.0);
});

it('shows the supply stock of the selected branch to an admin, filterable by type', function () {
    $branch = Branch::factory()->create();
    $alcohol = Supply::factory()->alcohol()->create();
    $container = Supply::factory()->container()->create();
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $alcohol->id, 'quantity' => 5.5]);
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $container->id, 'quantity' => 20]);

    $admin = User::factory()->create(['role' => Role::Admin]);

    $this->actingAs($admin)
        ->get(route('supply-inventory.index', ['branch' => $branch->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('SupplyInventory/Index', false)
            ->where('selectedBranchId', $branch->id)
            ->where('canSwitchBranch', true)
            ->has('items.data', 2)
            ->where('can.restock', true)
            ->where('can.adjust', true));

    $this->actingAs($admin)
        ->get(route('supply-inventory.index', ['branch' => $branch->id, 'type' => 'alcohol']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('SupplyInventory/Index', false)
            ->has('items.data', 1)
            ->where('items.data.0.name', $alcohol->name)
            ->where('items.data.0.quantity', 5.5));
});

it('reports supplies, out_of_stock and negative stock counts for the branch', function () {
    $branch = Branch::factory()->create();
    $positive = Supply::factory()->alcohol()->create();
    $zero = Supply::factory()->container()->create();
    $negative = Supply::factory()->pheromone()->create();

    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $positive->id, 'quantity' => 5]);
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $zero->id, 'quantity' => 0]);
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $negative->id, 'quantity' => -2]);

    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->get(route('supply-inventory.index', ['branch' => $branch->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('stats.supplies', 3)
            ->where('stats.out_of_stock', 2)
            ->where('stats.negative', 1));
});

it('excludes a soft-deleted supply from the stock screen and its stats', function () {
    $branch = Branch::factory()->create();
    $alive = Supply::factory()->alcohol()->create();
    $deleted = Supply::factory()->container()->create();
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $alive->id, 'quantity' => 5]);
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $deleted->id, 'quantity' => 20]);

    $deleted->delete();

    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->get(route('supply-inventory.index', ['branch' => $branch->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('stats.supplies', 1)
            ->where('stats.out_of_stock', 0)
            ->where('stats.negative', 0)
            ->has('items.data', 1)
            ->where('items.data.0.name', $alive->name));
});

it('locks a vendedor to their own branch on the supply stock screen', function () {
    $own = Branch::factory()->create();
    $other = Branch::factory()->create();
    $vendedor = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => $own->id]);

    $this->actingAs($vendedor)
        ->get(route('supply-inventory.index', ['branch' => $other->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('selectedBranchId', $own->id)
            ->where('canSwitchBranch', false)
            ->where('can.adjust', false));
});

it('shows the supply movement log to a superadmin', function () {
    $branch = Branch::factory()->create();
    $supply = Supply::factory()->alcohol()->create();
    $superadmin = User::factory()->create(['role' => Role::Superadmin]);

    app(RestockSupply::class)->add($branch->id, $supply->id, 5, $superadmin->id);

    $this->actingAs($superadmin)
        ->get(route('supply-inventory-logs.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('SupplyInventory/Logs', false)
            ->has('logs.data', 1)
            ->where('logs.data.0.supply', $supply->name)
            ->where('logs.data.0.user', $superadmin->name)
            ->where('logs.data.0.quantity_before', 0)
            ->where('logs.data.0.quantity_after', 5));
});

it('refuses the supply movement log to an admin', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->get(route('supply-inventory-logs.index'))
        ->assertForbidden();
});

it('refuses the supply movement log to a vendedor', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Vendedor]))
        ->get(route('supply-inventory-logs.index'))
        ->assertForbidden();
});

// Reproduce el bug reportado: un insumo recien creado no tiene fila de
// inventario en ninguna sucursal, y aun asi debe listarse en Stock con 0.
it('lists a freshly created supply that has no inventory row at all, at zero stock', function () {
    $branch = Branch::factory()->create();
    $supply = Supply::factory()->alcohol()->create();

    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->get(route('supply-inventory.index', ['branch' => $branch->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('SupplyInventory/Index', false)
            ->has('items.data', 1)
            ->where('items.data.0.supply_id', $supply->id)
            ->where('items.data.0.name', $supply->name)
            ->where('items.data.0.quantity', 0)
            ->where('items.data.0.is_negative', false));
});

it('counts a rowless supply inside out_of_stock, alongside a supply that does have a row', function () {
    $branch = Branch::factory()->create();
    Supply::factory()->alcohol()->create(); // sin fila de inventario
    $withRow = Supply::factory()->container()->create();
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $withRow->id, 'quantity' => 5]);

    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->get(route('supply-inventory.index', ['branch' => $branch->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('stats.supplies', 2)
            ->where('stats.out_of_stock', 1)
            ->where('stats.negative', 0));
});

it('hides a rowless supply when the type filter points elsewhere', function () {
    $branch = Branch::factory()->create();
    Supply::factory()->alcohol()->create();

    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->get(route('supply-inventory.index', ['branch' => $branch->id, 'type' => 'envase']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('items.data', 0));
});

it('restocks a supply that never had an inventory row, end to end', function () {
    $branch = Branch::factory()->create();
    $supply = Supply::factory()->alcohol()->create();
    $admin = User::factory()->create(['role' => Role::Admin]);

    $this->actingAs($admin)
        ->post(route('supply-inventory.restock'), ['branch_id' => $branch->id, 'supply_id' => $supply->id, 'quantity' => 4.25])
        ->assertRedirect();

    expect((float) SupplyInventoryItem::where('branch_id', $branch->id)->where('supply_id', $supply->id)->value('quantity'))->toBe(4.25);
});
