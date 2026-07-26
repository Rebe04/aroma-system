<?php

namespace App\Http\Controllers;

use App\Enums\SupplyType;
use App\Models\InventoryItem;
use App\Models\Perfume;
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
        $salesCount = $shift->sales()->count();
        $salesTotal = (float) $shift->sales()->sum('total');

        $perfumes = Perfume::query()->active()->with('category:id,name,price_per_oz')
            ->orderBy('name')->get()
            ->map(fn (Perfume $p) => [
                'id' => $p->id,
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

        $alcoholId = Setting::get('alcohol_supply_id');
        $pheromoneId = Setting::get('pheromone_supply_id');

        return Inertia::render('Pos/Index', [
            'openShift' => [
                'id' => $shift->id,
                'uuid' => $shift->uuid,
                'branch' => $shift->branch?->name,
                'opened_at' => $shift->opened_at->toIso8601String(),
                'opening_float' => (float) $shift->opening_float, // CloseShiftDialog needs it for "Esperado"
                'sales_count' => $salesCount,
                'sales_total' => $salesTotal,
            ],
            'catalog' => [
                'perfumes' => $perfumes,
                'containers' => $containers,
                'pheromonePricePerDrop' => (float) Setting::get('pheromone_price_per_drop', '0'),
                'designated' => [
                    'alcohol' => $alcoholId === null ? null : ['quantity' => (float) ($supplyStock[(int) $alcoholId] ?? 0)],
                    'pheromone' => $pheromoneId === null ? null : ['quantity' => (float) ($supplyStock[(int) $pheromoneId] ?? 0)],
                ],
            ],
        ]);
    }
}
