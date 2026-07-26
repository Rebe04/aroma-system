<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Enums\SupplyType;
use App\Models\Branch;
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
            $base = SupplyInventoryItem::query()
                ->join('supplies', 'supplies.id', '=', 'supply_inventory_items.supply_id')
                ->where('supply_inventory_items.branch_id', $selectedBranch->id)
                // A query-builder join carries no global scope, so a soft-deleted
                // supply would otherwise stay in every count below and in the row
                // list, even though ->with('supply') (Eloquent, scoped) would
                // resolve it to null.
                ->whereNull('supplies.deleted_at')
                ->when($typeEnum !== null, fn ($q) => $q->where('supplies.type', $type));

            // "Sin stock" (out_of_stock) is <= 0 — nothing sellable left. It
            // deliberately overlaps with "negativos" (< 0) — the books
            // reading negative — matching Fase 2's Inventory/Index vocabulary.
            $stats = [
                'supplies' => (clone $base)->count(),
                'out_of_stock' => (clone $base)->where('supply_inventory_items.quantity', '<=', 0)->count(),
                'negative' => (clone $base)->where('supply_inventory_items.quantity', '<', 0)->count(),
            ];

            $items = (clone $base)
                ->select('supply_inventory_items.*')
                ->with('supply')
                ->orderBy('supplies.type')
                ->orderBy('supplies.name')
                ->paginate(15)
                ->withQueryString()
                ->through(fn (SupplyInventoryItem $item) => [
                    'id' => $item->id,
                    'supply_id' => $item->supply_id,
                    'name' => $item->supply?->name,
                    'type' => $item->supply?->type->value,
                    'type_label' => $item->supply?->type->label(),
                    'unit' => $item->supply?->unit->value,
                    'unit_abbr' => $item->supply?->unit->abbr(),
                    'image_url' => $item->supply?->image_path === null ? null : Storage::disk('public')->url($item->supply->image_path),
                    'quantity' => (float) $item->quantity,
                    'is_negative' => (float) $item->quantity < 0,
                ]);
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
