<?php

namespace App\Actions;

use App\Models\SupplyInventoryItem;
use App\Models\SupplyInventoryLog;
use Illuminate\Support\Facades\DB;

class RestockSupply
{
    /**
     * Add quantity to a branch's supply stock, in the supply's own unit,
     * appending an immutable movement. Mirrors RestockInventory; the unique
     * (branch_id, supply_id) index is the backstop against a duplicate row.
     */
    public function add(int $branchId, int $supplyId, float $quantity, int $actorId): SupplyInventoryItem
    {
        return DB::transaction(function () use ($branchId, $supplyId, $quantity, $actorId) {
            $item = SupplyInventoryItem::query()
                ->where('branch_id', $branchId)
                ->where('supply_id', $supplyId)
                ->lockForUpdate()
                ->first();

            $item ??= SupplyInventoryItem::create([
                'branch_id' => $branchId,
                'supply_id' => $supplyId,
                'quantity' => 0,
            ]);

            $before = (float) $item->quantity;
            $after = round($before + $quantity, 3);

            $item->update(['quantity' => $after]);

            SupplyInventoryLog::create([
                'supply_inventory_item_id' => $item->id,
                'user_id' => $actorId,
                'quantity_before' => $before,
                'quantity_after' => $after,
            ]);

            return $item;
        });
    }
}
