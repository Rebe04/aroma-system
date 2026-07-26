<?php

namespace App\Http\Controllers;

use App\Actions\RestockSupply;
use App\Http\Requests\RestockSupplyRequest;
use Illuminate\Http\RedirectResponse;

class SupplyRestockController extends Controller
{
    public function store(RestockSupplyRequest $request, RestockSupply $restocker): RedirectResponse
    {
        $data = $request->validated();
        $restocker->add((int) $data['branch_id'], (int) $data['supply_id'], (float) $data['quantity'], $request->user()->id);

        return back()->with('success', 'Reabastecimiento registrado.');
    }
}
