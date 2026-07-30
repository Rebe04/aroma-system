<?php

namespace App\Http\Controllers;

use App\Actions\AdjustProductInventory;
use App\Http\Requests\AdjustProductInventoryRequest;
use Illuminate\Http\RedirectResponse;

class ProductInventoryAdjustmentController extends Controller
{
    public function store(AdjustProductInventoryRequest $request, AdjustProductInventory $adjuster): RedirectResponse
    {
        $data = $request->validated();
        $adjuster->handle((int) $data['branch_id'], (int) $data['product_id'], (int) $data['quantity'], $data['reason'], $request->user()->id);

        return back()->with('success', 'Ajuste registrado.');
    }
}
