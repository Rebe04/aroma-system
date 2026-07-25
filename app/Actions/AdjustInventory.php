<?php

namespace App\Actions;

use App\Models\InventoryItem;
use App\Models\InventoryLog;
use Illuminate\Support\Facades\DB;

class AdjustInventory
{
    /**
     * Set a branch's extract stock to an absolute figure (reconcile physical
     * vs system, record mermas). Writes an immutable log carrying the reason.
     * May lower the quantity, unlike RestockInventory which only adds.
     */
    public function handle(int $branchId, int $perfumeId, float $quantity, string $reason, int $actorId): InventoryItem
    {
        return DB::transaction(function () use ($branchId, $perfumeId, $quantity, $reason, $actorId) {
            $item = InventoryItem::query()
                ->where('branch_id', $branchId)
                ->where('perfume_id', $perfumeId)
                ->lockForUpdate()
                ->first();

            $item ??= InventoryItem::create([
                'branch_id' => $branchId,
                'perfume_id' => $perfumeId,
                'quantity_oz' => 0,
            ]);

            $before = (float) $item->quantity_oz;
            $after = round($quantity, 2);

            $item->update(['quantity_oz' => $after]);

            InventoryLog::create([
                'inventory_item_id' => $item->id,
                'user_id' => $actorId,
                'quantity_before' => $before,
                'quantity_after' => $after,
                'note' => $reason,
            ]);

            return $item;
        });
    }
}
