<?php

use App\Actions\AdjustInventory;
use App\Actions\AdjustSupplyInventory;
use App\Actions\RestockSupply;
use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\Perfume;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
use App\Models\User;

it('sets an extract stock to an absolute quantity and logs the reason', function () {
    $branch = Branch::factory()->create();
    $perfume = Perfume::factory()->create();
    $actor = User::factory()->create();
    InventoryItem::factory()->create(['branch_id' => $branch->id, 'perfume_id' => $perfume->id, 'quantity_oz' => 10]);

    $item = app(AdjustInventory::class)->handle($branch->id, $perfume->id, 8.5, 'Merma servida de más', $actor->id);

    expect((float) $item->quantity_oz)->toBe(8.50)
        ->and($item->logs()->latest('id')->first()->note)->toBe('Merma servida de más');
});

it('restocks a supply by adding to its quantity', function () {
    $branch = Branch::factory()->create();
    $supply = Supply::factory()->alcohol()->create();
    $actor = User::factory()->create();
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $supply->id, 'quantity' => 2]);

    $item = app(RestockSupply::class)->add($branch->id, $supply->id, 1.5, $actor->id);

    expect((float) $item->quantity)->toBe(3.5);
});

it('adjusts a supply to an absolute quantity, allowing a decrease', function () {
    $branch = Branch::factory()->create();
    $supply = Supply::factory()->container()->create();
    $actor = User::factory()->create();
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $supply->id, 'quantity' => 50]);

    $item = app(AdjustSupplyInventory::class)->handle($branch->id, $supply->id, 42, 'Conteo físico', $actor->id);

    expect((float) $item->quantity)->toBe(42.0);
});
