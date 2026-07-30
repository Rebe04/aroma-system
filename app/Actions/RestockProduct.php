<?php

namespace App\Actions;

use App\Models\ProductInventoryItem;
use App\Models\ProductInventoryLog;
use Illuminate\Support\Facades\DB;

class RestockProduct
{
    /**
     * Suma unidades al stock de un producto en una sucursal, con un
     * movimiento inmutable. Espejo de RestockSupply; el indice unico
     * (branch_id, product_id) es el respaldo contra una fila duplicada.
     */
    public function add(int $branchId, int $productId, int $quantity, int $actorId): ProductInventoryItem
    {
        return DB::transaction(function () use ($branchId, $productId, $quantity, $actorId) {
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
            $after = $before + $quantity;

            $item->update(['quantity' => $after]);

            ProductInventoryLog::create([
                'product_inventory_item_id' => $item->id,
                'user_id' => $actorId,
                'quantity_before' => $before,
                'quantity_after' => $after,
            ]);

            return $item;
        });
    }
}
