<?php

namespace App\Http\Controllers;

use App\Actions\RegisterSale;
use App\Enums\OunceSource;
use App\Http\Requests\StoreSaleRequest;
use Illuminate\Http\RedirectResponse;

class SaleController extends Controller
{
    public function store(StoreSaleRequest $request, RegisterSale $register): RedirectResponse
    {
        $lines = array_map(fn (array $i) => [
            'container_id' => (int) $i['container_id'],
            'perfume_id' => (int) $i['perfume_id'],
            'ounces' => (float) $i['ounces'],
            'pheromone_drops' => (int) $i['pheromone_drops'],
        ], $request->validated('items'));

        $result = $register->handle($request->user(), $lines, OunceSource::Manual);

        $message = "Venta {$result['sale']->uuid} registrada.";
        if ($result['shortages'] !== []) {
            $message .= ' Revisá el stock de: '.implode(', ', $result['shortages']).'.';
        }

        return back()->with('success', $message);
    }
}
