<?php

namespace App\Http\Controllers;

use App\Http\Requests\RestockInventoryRequest;
use App\Models\InventoryItem;
use App\Models\InventoryLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class InventoryRestockController extends Controller
{
    public function store(RestockInventoryRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $actorId = $request->user()->id;

        DB::transaction(function () use ($data, $actorId) {
            // Lock the row for the whole read-modify-write so two concurrent
            // restocks cannot both read the same "before" and clobber each
            // other. The unique(branch_id, perfume_id) index is the final
            // backstop against a duplicate row.
            $item = InventoryItem::query()
                ->where('branch_id', $data['branch_id'])
                ->where('perfume_id', $data['perfume_id'])
                ->lockForUpdate()
                ->first();

            $item ??= InventoryItem::create([
                'branch_id' => $data['branch_id'],
                'perfume_id' => $data['perfume_id'],
                'quantity_oz' => 0,
            ]);

            $before = (float) $item->quantity_oz;
            $after = round($before + (float) $data['ounces'], 2);

            $item->update(['quantity_oz' => $after]);

            InventoryLog::create([
                'inventory_item_id' => $item->id,
                'user_id' => $actorId,
                'quantity_before' => $before,
                'quantity_after' => $after,
            ]);
        });

        return back()->with('success', 'Reabastecimiento registrado.');
    }
}
