<?php

namespace App\Http\Controllers;

use App\Enums\SupplyType;
use App\Models\InventoryItem;
use App\Models\PaymentMethod;
use App\Models\Perfume;
use App\Models\Product;
use App\Models\ProductInventoryItem;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class PosController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $shift = $user->branch_id === null ? null : Shift::query()
            ->where('user_id', $user->id)->open()
            ->with('branch:id,name')->first();

        if ($shift === null) {
            return Inertia::render('Pos/Index', [
                'openShift' => null,
                'canOpen' => $user->can('open', Shift::class),
            ]);
        }

        $branchId = $shift->branch_id;

        // Stock lookups for the branch, keyed by their foreign id.
        $perfumeStock = InventoryItem::query()
            ->where('branch_id', $branchId)->pluck('quantity_oz', 'perfume_id');
        $supplyStock = SupplyInventoryItem::query()
            ->where('branch_id', $branchId)->pluck('quantity', 'supply_id');
        $productStock = ProductInventoryItem::query()
            ->where('branch_id', $branchId)->pluck('quantity', 'product_id');
        $salesCount = $shift->sales()->count();
        $salesTotal = (float) $shift->sales()->sum('total');

        $perfumes = Perfume::query()->active()->with('category:id,name,price_per_oz')
            ->orderBy('name')->get()
            ->map(fn (Perfume $p) => [
                'id' => $p->id,
                'uuid' => $p->uuid,
                'name' => $p->name,
                'category' => $p->category?->name,
                'price_per_oz' => (float) ($p->category?->price_per_oz ?? 0),
                'quantity_oz' => (float) ($perfumeStock[$p->id] ?? 0),
            ]);

        $containers = Supply::query()->active()->ofType(SupplyType::Container)
            ->orderBy('capacity_ml')->get()
            ->map(fn (Supply $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'price' => (float) ($s->price ?? 0),
                'capacity_ml' => $s->capacity_ml,
                'image_url' => $s->image_path === null ? null : Storage::disk('public')->url($s->image_path),
                'quantity' => (float) ($supplyStock[$s->id] ?? 0),
            ]);

        // Sin commission_per_unit a proposito: es dato de nomina y el POS no
        // lo necesita para cobrar. Lo que no se envia no se puede inspeccionar
        // en las herramientas del navegador.
        $products = Product::query()->active()->with('productType:id,name')
            ->orderBy('name')->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'sku' => $p->sku,
                'name' => $p->name,
                'type' => $p->productType?->name,
                'price' => (float) $p->price,
                'image_url' => $p->image_path === null ? null : Storage::disk('public')->url($p->image_path),
                'quantity' => (int) ($productStock[$p->id] ?? 0),
            ]);

        $alcoholId = Setting::get('alcohol_supply_id');
        $pheromoneId = Setting::get('pheromone_supply_id');
        // Fetched (not just the raw id) so the POS can send along the unit the
        // designated supply is actually stocked in — RegisterSale only ever
        // deducts alcohol fill when it's Liter/Milliliter and drops when it's
        // Drop, silently skipping (with a logged warning) anything else. The
        // client mirrors that same unit gate so it never warns about a
        // shortage the server would not have touched in the first place.
        $alcoholSupply = $alcoholId === null ? null : Supply::find((int) $alcoholId);
        $pheromoneSupply = $pheromoneId === null ? null : Supply::find((int) $pheromoneId);

        // Ya vienen ordenados: el diálogo de cobro precarga el primero, asi
        // que el orden es parte del contrato y no un detalle de presentacion.
        $paymentMethods = PaymentMethod::query()->active()->inPosOrder()->get()
            ->map(fn (PaymentMethod $m): array => [
                'id' => $m->id,
                'name' => $m->name,
                'counts_as_cash' => $m->counts_as_cash,
                'collects_reference' => $m->collects_reference,
                'reference_required' => $m->reference_required,
                'surcharge_type' => $m->surcharge_type?->value,
                'surcharge_value' => $m->surcharge_value === null ? null : (float) $m->surcharge_value,
            ]);

        return Inertia::render('Pos/Index', [
            'openShift' => [
                'id' => $shift->id,
                'uuid' => $shift->uuid,
                'branch' => $shift->branch?->name,
                'opened_at' => $shift->opened_at->toIso8601String(),
                'opening_float' => (float) $shift->opening_float, // CloseShiftDialog needs it for "Esperado"
                'sales_count' => $salesCount,
                'sales_total' => $salesTotal,
                'breakdown' => $shift->paymentBreakdown(),
            ],
            'catalog' => [
                'perfumes' => $perfumes,
                'containers' => $containers,
                'products' => $products,
                'paymentMethods' => $paymentMethods,
                'pheromonePricePerDrop' => (float) Setting::get('pheromone_price_per_drop', '0'),
                'designated' => [
                    'alcohol' => $alcoholSupply === null ? null : [
                        'quantity' => (float) ($supplyStock[$alcoholSupply->id] ?? 0),
                        'unit' => $alcoholSupply->unit->value,
                    ],
                    'pheromone' => $pheromoneSupply === null ? null : [
                        'quantity' => (float) ($supplyStock[$pheromoneSupply->id] ?? 0),
                        'unit' => $pheromoneSupply->unit->value,
                    ],
                ],
            ],
        ]);
    }
}
