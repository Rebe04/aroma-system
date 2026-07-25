<?php

namespace App\Actions;

use App\Models\InventoryItem;
use App\Models\InventoryLog;
use Illuminate\Support\Facades\DB;

class RestockInventory
{
    /**
     * Add ounces to a branch's stock of a perfume, appending an immutable
     * movement log. Locks the row for the whole read-modify-write so two
     * concurrent restocks cannot both read the same "before" and clobber
     * each other; the unique (branch_id, perfume_id) index is the final
     * backstop against a duplicate row.
     */
    public function add(int $branchId, int $perfumeId, float $ounces, int $actorId): InventoryItem
    {
        return DB::transaction(function () use ($branchId, $perfumeId, $ounces, $actorId) {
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
            $after = round($before + $ounces, 2);

            $item->update(['quantity_oz' => $after]);

            InventoryLog::create([
                'inventory_item_id' => $item->id,
                'user_id' => $actorId,
                'quantity_before' => $before,
                'quantity_after' => $after,
            ]);

            return $item;
        });
    }
}
