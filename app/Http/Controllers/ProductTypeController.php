<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductTypeRequest;
use App\Http\Requests\UpdateProductTypeRequest;
use App\Models\ProductType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProductTypeController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', ProductType::class);

        $search = trim((string) $request->string('search'));

        $productTypes = ProductType::query()
            ->withCount('products')
            // lower(...) LIKE lower(?) en vez de LIKE a secas: LIKE distingue
            // mayusculas en PostgreSQL (produccion) pero no en SQLite
            // (pruebas). ILIKE queda descartado por no ser portable.
            ->when($search !== '', fn (Builder $q) => $q->whereRaw('lower(name) like lower(?)', ["%{$search}%"]))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (ProductType $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'is_active' => $t->is_active,
                'products_count' => $t->products_count,
            ]);

        return Inertia::render('ProductTypes/Index', [
            'productTypes' => $productTypes,
            'filters' => ['search' => $search],
            'can' => ['create' => $request->user()->can('create', ProductType::class)],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', ProductType::class);

        return Inertia::render('ProductTypes/Create');
    }

    public function store(StoreProductTypeRequest $request): RedirectResponse
    {
        ProductType::create($request->validated());

        return to_route('product-types.index')->with('success', 'Tipo de producto creado.');
    }

    public function edit(ProductType $productType): Response
    {
        $this->authorize('update', $productType);

        return Inertia::render('ProductTypes/Edit', [
            'productType' => [
                'id' => $productType->id,
                'name' => $productType->name,
                'is_active' => $productType->is_active,
            ],
        ]);
    }

    public function update(UpdateProductTypeRequest $request, ProductType $productType): RedirectResponse
    {
        $productType->update($request->validated());

        return to_route('product-types.index')->with('success', 'Tipo de producto actualizado.');
    }

    public function destroy(ProductType $productType): RedirectResponse
    {
        $this->authorize('delete', $productType);

        // Sin guardia de integridad: la FK es nullOnDelete, asi que los
        // productos que clasificaba quedan sin tipo pero siguen vendiendose.
        $productType->delete();

        return to_route('product-types.index')->with('success', 'Tipo de producto eliminado.');
    }
}
