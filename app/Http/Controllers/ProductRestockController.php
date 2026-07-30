<?php

namespace App\Http\Controllers;

use App\Actions\RestockProduct;
use App\Http\Requests\RestockProductRequest;
use Illuminate\Http\RedirectResponse;

class ProductRestockController extends Controller
{
    public function store(RestockProductRequest $request, RestockProduct $restocker): RedirectResponse
    {
        $data = $request->validated();
        $restocker->add((int) $data['branch_id'], (int) $data['product_id'], (int) $data['quantity'], $request->user()->id);

        return back()->with('success', 'Reabastecimiento registrado.');
    }
}
