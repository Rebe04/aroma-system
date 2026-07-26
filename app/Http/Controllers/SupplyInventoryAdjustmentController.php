<?php

namespace App\Http\Controllers;

use App\Actions\AdjustSupplyInventory;
use App\Http\Requests\AdjustSupplyInventoryRequest;
use Illuminate\Http\RedirectResponse;

class SupplyInventoryAdjustmentController extends Controller
{
    public function store(AdjustSupplyInventoryRequest $request, AdjustSupplyInventory $adjuster): RedirectResponse
    {
        $data = $request->validated();
        $adjuster->handle((int) $data['branch_id'], (int) $data['supply_id'], (float) $data['quantity'], $data['reason'], $request->user()->id);

        return back()->with('success', 'Stock ajustado.');
    }
}
