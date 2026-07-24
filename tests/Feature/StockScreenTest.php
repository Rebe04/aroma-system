<?php

use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\Perfume;
use App\Models\User;

it('shows the stock of the selected branch to an admin', function () {
    $branch = Branch::factory()->create(['name' => 'Centro']);
    $perfume = Perfume::factory()->create(['name' => 'Vainilla']);
    InventoryItem::factory()->create(['branch_id' => $branch->id, 'perfume_id' => $perfume->id, 'quantity_oz' => 12.5]);

    $this->actingAs(User::factory()->admin()->create())
        ->get("/stock?branch={$branch->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Inventory/Index', false)
            ->where('selectedBranchId', $branch->id)
            ->where('canSwitchBranch', true)
            ->has('items', 1)
            ->where('items.0.name', 'Vainilla')
            ->where('items.0.quantity_oz', '12.50'));
});

it('locks a vendedor to their own branch', function () {
    $own = Branch::factory()->create();
    $other = Branch::factory()->create();
    $vendedor = User::factory()->vendedor()->create(['branch_id' => $own->id]);

    // Even asking for another branch, the screen resolves to their own.
    $this->actingAs($vendedor)
        ->get("/stock?branch={$other->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('selectedBranchId', $own->id)
            ->where('canSwitchBranch', false));
});
