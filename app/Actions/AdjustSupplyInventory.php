<?php

namespace App\Actions;

use App\Models\SupplyInventoryItem;
use App\Models\SupplyInventoryLog;
use Illuminate\Support\Facades\DB;

class AdjustSupplyInventory
{
    /**
     * Set a branch's supply stock to an absolute figure (reconcile physical
     * vs system count). Writes an immutable log carrying the reason. May
     * lower the quantity, unlike RestockSupply which only adds.
     */
    public function handle(int $branchId, int $supplyId, float $quantity, string $reason, int $actorId): SupplyInventoryItem
    {
        return DB::transaction(function () use ($branchId, $supplyId, $quantity, $reason, $actorId) {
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
            $after = round($quantity, 3);

            $item->update(['quantity' => $after]);

            SupplyInventoryLog::create([
                'supply_inventory_item_id' => $item->id,
                'user_id' => $actorId,
                'quantity_before' => $before,
                'quantity_after' => $after,
                'note' => $reason,
            ]);

            return $item;
        });
    }
}
