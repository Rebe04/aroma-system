<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Branch;
use App\Models\ProductInventoryItem;
use App\Models\ProductType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ProductInventoryController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', ProductInventoryItem::class);

        $actor = $request->user();
        $canSwitchBranch = in_array($actor->role, [Role::Superadmin, Role::Admin], true);

        $branches = $canSwitchBranch
            ? Branch::active()->orderBy('name')->get(['id', 'name'])
            : Branch::active()->whereKey($actor->branch_id)->get(['id', 'name']);

        $requested = (int) $request->integer('branch');
        $selectedBranch = $canSwitchBranch
            ? ($branches->firstWhere('id', $requested) ?? $branches->first())
            : $branches->first();

        $typeId = (int) $request->integer('type');

        $items = collect();
        $stats = ['products' => 0, 'out_of_stock' => 0, 'negative' => 0];

        if ($selectedBranch !== null) {
            $base = ProductInventoryItem::query()
                ->join('products', 'products.id', '=', 'product_inventory_items.product_id')
                ->where('product_inventory_items.branch_id', $selectedBranch->id)
                // El join del query builder no arrastra el global scope, asi
                // que un producto borrado seguiria contando aqui aunque
                // ->with('product') (Eloquent, con scope) lo resuelva a null.
                ->whereNull('products.deleted_at')
                ->when($typeId > 0, fn ($q) => $q->where('products.product_type_id', $typeId));

            // "Sin stock" es <= 0 —nada vendible— y se solapa a proposito con
            // "Negativos" (< 0), igual que en Extractos e Insumos.
            $stats = [
                'products' => (clone $base)->count(),
                'out_of_stock' => (clone $base)->where('product_inventory_items.quantity', '<=', 0)->count(),
                'negative' => (clone $base)->where('product_inventory_items.quantity', '<', 0)->count(),
            ];

            $items = (clone $base)
                ->select('product_inventory_items.*')
                ->with('product.productType:id,name')
                ->orderBy('products.name')
                ->paginate(15)
                ->withQueryString()
                ->through(fn (ProductInventoryItem $item) => [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'name' => $item->product?->name,
                    'sku' => $item->product?->sku,
                    'type' => $item->product?->productType?->name,
                    'image_url' => $item->product?->image_path === null ? null : Storage::disk('public')->url($item->product->image_path),
                    'quantity' => (int) $item->quantity,
                    'is_negative' => (int) $item->quantity < 0,
                ]);
        }

        return Inertia::render('ProductInventory/Index', [
            'branches' => $branches->values(),
            'selectedBranchId' => $selectedBranch?->id,
            'items' => $items,
            'stats' => $stats,
            'filters' => ['type' => $typeId ?: null],
            'typeOptions' => ProductType::query()->active()->orderBy('name')->get(['id', 'name'])
                ->map(fn (ProductType $t): array => ['value' => $t->id, 'label' => $t->name])->all(),
            'canSwitchBranch' => $canSwitchBranch,
            'can' => [
                'restock' => $actor->can('restock', ProductInventoryItem::class),
                'adjust' => $actor->can('adjust', ProductInventoryItem::class),
            ],
        ]);
    }
}
