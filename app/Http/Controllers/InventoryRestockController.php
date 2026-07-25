<?php

namespace App\Http\Controllers;

use App\Actions\RestockInventory;
use App\Http\Requests\RestockInventoryRequest;
use Illuminate\Http\RedirectResponse;

class InventoryRestockController extends Controller
{
    public function store(RestockInventoryRequest $request, RestockInventory $restocker): RedirectResponse
    {
        $data = $request->validated();

        $restocker->add(
            branchId: (int) $data['branch_id'],
            perfumeId: (int) $data['perfume_id'],
            ounces: (float) $data['ounces'],
            actorId: $request->user()->id,
        );

        return back()->with('success', 'Reabastecimiento registrado.');
    }
}
