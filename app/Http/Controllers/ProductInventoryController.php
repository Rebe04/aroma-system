<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Branch;
use App\Models\Product;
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
            // El catalogo activo manda la lista, no las filas de inventario:
            // un producto recien creado no tiene fila en ninguna sucursal y
            // aun asi debe listarse, en 0, para poder reabastecerlo.
            $base = Product::query()
                ->active()
                ->when($typeId > 0, fn ($q) => $q->where('product_type_id', $typeId));

            // leftJoin con la condicion de sucursal dentro del ON: si se
            // moviera a un where de afuera, el left join se degradaria a un
            // inner join y el producto sin fila volveria a desaparecer.
            // COALESCE resuelve esa fila ausente a 0.
            $statsBase = (clone $base)->leftJoin('product_inventory_items', function ($join) use ($selectedBranch) {
                $join->on('product_inventory_items.product_id', '=', 'products.id')
                    ->where('product_inventory_items.branch_id', '=', $selectedBranch->id);
            });

            // "Sin stock" es <= 0 —nada vendible— y se solapa a proposito con
            // "Negativos" (< 0), igual que en Extractos e Insumos.
            $stats = [
                'products' => (clone $statsBase)->count(),
                'out_of_stock' => (clone $statsBase)->whereRaw('COALESCE(product_inventory_items.quantity, 0) <= 0')->count(),
                'negative' => (clone $statsBase)->whereRaw('COALESCE(product_inventory_items.quantity, 0) < 0')->count(),
            ];

            $items = (clone $base)
                ->with(['productType:id,name', 'inventoryItems' => fn ($q) => $q->where('branch_id', $selectedBranch->id)])
                ->orderBy('name')
                ->paginate(15)
                ->withQueryString()
                ->through(function (Product $product) {
                    $quantity = (int) ($product->inventoryItems->first()->quantity ?? 0);

                    return [
                        'product_id' => $product->id,
                        'name' => $product->name,
                        'sku' => $product->sku,
                        'type' => $product->productType?->name,
                        'image_url' => $product->image_path === null ? null : Storage::disk('public')->url($product->image_path),
                        'quantity' => $quantity,
                        'is_negative' => $quantity < 0,
                    ];
                });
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
