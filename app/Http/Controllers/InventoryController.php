<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Branch;
use App\Models\Category;
use App\Models\InventoryItem;
use App\Models\Perfume;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', InventoryItem::class);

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

        $search = trim((string) $request->string('search'));
        $items = collect();
        $stats = ['perfumes' => 0, 'total_oz' => '0.00', 'out_of_stock' => 0];

        if ($selectedBranch !== null) {
            $perfumes = Perfume::query()
                ->active()
                ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('uuid', 'like', "%{$search}%")))
                ->with(['inventoryItems' => fn ($q) => $q->where('branch_id', $selectedBranch->id)])
                ->orderBy('name')
                ->get();

            $items = $perfumes->map(fn (Perfume $perfume) => [
                'perfume_id' => $perfume->id,
                'uuid' => $perfume->uuid,
                'name' => $perfume->name,
                'quantity_oz' => number_format((float) ($perfume->inventoryItems->first()->quantity_oz ?? 0), 2, '.', ''),
            ]);

            $stats = [
                'perfumes' => $items->count(),
                'total_oz' => number_format($items->sum(fn ($i) => (float) $i['quantity_oz']), 2, '.', ''),
                'out_of_stock' => $items->filter(fn ($i) => (float) $i['quantity_oz'] <= 0)->count(),
            ];
        }

        $canManagePerfumes = $actor->can('create', Perfume::class);

        return Inertia::render('Inventory/Index', [
            'branches' => $branches->values(),
            'selectedBranchId' => $selectedBranch?->id,
            'items' => $items->values(),
            'stats' => $stats,
            'filters' => ['search' => $search],
            'canSwitchBranch' => $canSwitchBranch,
            'canManagePerfumes' => $canManagePerfumes,
            'canAdjust' => $actor->can('adjust', InventoryItem::class),
            'restock' => $actor->can('restock', InventoryItem::class),
            // Only fetched for actors who can actually open NewPerfumeDialog —
            // that dialog is the sole consumer of this prop.
            'categoryOptions' => $canManagePerfumes
                ? Category::active()->orderBy('name')->get(['id', 'name'])
                    ->map(fn (Category $c) => ['value' => $c->id, 'label' => $c->name])
                    ->all()
                : [],
        ]);
    }
}
