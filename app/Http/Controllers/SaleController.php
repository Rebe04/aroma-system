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
        ], $request->validated('items') ?? []);

        $productLines = array_map(fn (array $p): array => [
            'product_id' => (int) $p['product_id'],
            'quantity' => (int) $p['quantity'],
        ], $request->validated('products') ?? []);

        $payments = array_map(fn (array $p): array => [
            'payment_method_id' => (int) $p['payment_method_id'],
            'amount' => (float) $p['amount'],
            'reference' => $p['reference'] ?? null,
        ], $request->validated('payments'));

        $result = $register->handle($request->user(), $lines, $productLines, $payments, OunceSource::Manual);

        $message = "Venta {$result['sale']->uuid} registrada.";
        if ($result['shortages'] !== []) {
            $message .= ' Revisa el stock de: '.implode(', ', $result['shortages']).'.';
        }

        return back()->with('success', $message);
    }
}
