<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Enums\SupplyType;
use App\Models\Branch;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class SupplyInventoryController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', SupplyInventoryItem::class);

        $actor = $request->user();
        $canSwitchBranch = in_array($actor->role, [Role::Superadmin, Role::Admin], true);

        // Admin/Super pick from all active branches; a Vendedor is confined to
        // their own, whatever the query string asks for.
        $branches = $canSwitchBranch
            ? Branch::active()->orderBy('name')->get(['id', 'name'])
            : Branch::active()->whereKey($actor->branch_id)->get(['id', 'name']);

        $requested = (int) $request->integer('branch');
        $selectedBranch = $canSwitchBranch
            ? ($branches->firstWhere('id', $requested) ?? $branches->first())
            : $branches->first();

        $type = $request->string('type')->toString();
        $typeEnum = SupplyType::tryFrom($type);

        $items = collect();
        $stats = ['supplies' => 0, 'out_of_stock' => 0, 'negative' => 0];

        if ($selectedBranch !== null) {
            // El catalogo activo manda la lista, no las filas de inventario:
            // un insumo recien creado no tiene fila en ninguna sucursal y aun
            // asi debe listarse, en 0, para poder reabastecerlo.
            $base = Supply::query()
                ->active()
                ->when($typeEnum !== null, fn ($q) => $q->where('type', $type));

            // leftJoin con la condicion de sucursal dentro del ON: si se
            // moviera a un where de afuera, el left join se degradaria a un
            // inner join y el insumo sin fila volveria a desaparecer.
            // COALESCE resuelve esa fila ausente a 0.
            $statsBase = (clone $base)->leftJoin('supply_inventory_items', function ($join) use ($selectedBranch) {
                $join->on('supply_inventory_items.supply_id', '=', 'supplies.id')
                    ->where('supply_inventory_items.branch_id', '=', $selectedBranch->id);
            });

            // "Sin stock" (out_of_stock) is <= 0 — nothing sellable left. It
            // deliberately overlaps with "negativos" (< 0) — the books
            // reading negative — matching Fase 2's Inventory/Index vocabulary.
            $stats = [
                'supplies' => (clone $statsBase)->count(),
                'out_of_stock' => (clone $statsBase)->whereRaw('COALESCE(supply_inventory_items.quantity, 0) <= 0')->count(),
                'negative' => (clone $statsBase)->whereRaw('COALESCE(supply_inventory_items.quantity, 0) < 0')->count(),
            ];

            $items = (clone $base)
                ->with(['supplyInventoryItems' => fn ($q) => $q->where('branch_id', $selectedBranch->id)])
                ->orderBy('type')
                ->orderBy('name')
                ->paginate(15)
                ->withQueryString()
                ->through(function (Supply $supply) {
                    $quantity = (float) ($supply->supplyInventoryItems->first()->quantity ?? 0);

                    return [
                        'supply_id' => $supply->id,
                        'name' => $supply->name,
                        'type' => $supply->type->value,
                        'type_label' => $supply->type->label(),
                        'unit' => $supply->unit->value,
                        'unit_abbr' => $supply->unit->abbr(),
                        'image_url' => $supply->image_path === null ? null : Storage::disk('public')->url($supply->image_path),
                        'quantity' => $quantity,
                        'is_negative' => $quantity < 0,
                    ];
                });
        }

        return Inertia::render('SupplyInventory/Index', [
            'branches' => $branches->values(),
            'selectedBranchId' => $selectedBranch?->id,
            'items' => $items,
            'stats' => $stats,
            'filters' => ['type' => $type ?: null],
            'typeOptions' => SupplyType::options(),
            'canSwitchBranch' => $canSwitchBranch,
            'can' => [
                'restock' => $actor->can('restock', SupplyInventoryItem::class),
                'adjust' => $actor->can('adjust', SupplyInventoryItem::class),
            ],
        ]);
    }
}
