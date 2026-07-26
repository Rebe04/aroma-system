<?php

use App\Models\Branch;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
use Illuminate\Database\QueryException;

it('stores supply stock per branch with three-decimal precision', function () {
    $item = SupplyInventoryItem::factory()->create([
        'branch_id' => Branch::factory()->create()->id,
        'supply_id' => Supply::factory()->alcohol()->create()->id,
        'quantity' => 2.505,
    ]);
    expect((float) $item->fresh()->quantity)->toBe(2.505);
});

it('rejects a duplicate branch/supply pair', function () {
    $branch = Branch::factory()->create();
    $supply = Supply::factory()->container()->create();
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $supply->id]);

    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $supply->id]);
})->throws(QueryException::class);
