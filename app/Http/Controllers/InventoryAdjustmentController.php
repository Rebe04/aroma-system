<?php

namespace App\Http\Controllers;

use App\Actions\AdjustInventory;
use App\Http\Requests\AdjustInventoryRequest;
use Illuminate\Http\RedirectResponse;

class InventoryAdjustmentController extends Controller
{
    public function store(AdjustInventoryRequest $request, AdjustInventory $adjuster): RedirectResponse
    {
        $data = $request->validated();
        $adjuster->handle((int) $data['branch_id'], (int) $data['perfume_id'], (float) $data['quantity'], $data['reason'], $request->user()->id);

        return back()->with('success', 'Stock ajustado.');
    }
}
