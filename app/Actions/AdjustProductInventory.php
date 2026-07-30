<?php

namespace App\Actions;

use App\Models\ProductInventoryItem;
use App\Models\ProductInventoryLog;
use Illuminate\Support\Facades\DB;

class AdjustProductInventory
{
    /**
     * Fija el stock de un producto en una cifra absoluta (reconciliar el
     * fisico contra el sistema). Escribe un movimiento inmutable con el
     * motivo. Puede bajar la cantidad, a diferencia de RestockProduct, que
     * solo suma.
     */
    public function handle(int $branchId, int $productId, int $quantity, string $reason, int $actorId): ProductInventoryItem
    {
        return DB::transaction(function () use ($branchId, $productId, $quantity, $reason, $actorId) {
            $item = ProductInventoryItem::query()
                ->where('branch_id', $branchId)
                ->where('product_id', $productId)
                ->lockForUpdate()
                ->first();

            $item ??= ProductInventoryItem::create([
                'branch_id' => $branchId,
                'product_id' => $productId,
                'quantity' => 0,
            ]);

            $before = (int) $item->quantity;

            $item->update(['quantity' => $quantity]);

            ProductInventoryLog::create([
                'product_inventory_item_id' => $item->id,
                'user_id' => $actorId,
                'quantity_before' => $before,
                'quantity_after' => $quantity,
                'note' => $reason,
            ]);

            return $item;
        });
    }
}
