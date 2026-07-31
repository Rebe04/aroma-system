<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Product;
use App\Models\ProductType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Product::class);

        $search = trim((string) $request->string('search'));
        $typeId = (int) $request->integer('type');

        $products = Product::query()
            ->with('productType:id,name')
            // El SKU es el codigo que mira una persona y el que queda impreso:
            // buscar por el tiene que funcionar igual que buscar por nombre.
            // lower(...) LIKE lower(?) en vez de LIKE a secas: LIKE distingue
            // mayusculas en PostgreSQL (produccion) pero no en SQLite
            // (pruebas), asi que "sauvage" no encontraria "Sauvage 100ml" en
            // produccion sin esto. ILIKE queda descartado por no ser
            // portable.
            ->when($search !== '', fn (Builder $q) => $q->where(
                fn (Builder $inner) => $inner
                    ->whereRaw('lower(name) like lower(?)', ["%{$search}%"])
                    ->orWhereRaw('lower(sku) like lower(?)', ["%{$search}%"])
            ))
            ->when($typeId > 0, fn (Builder $q) => $q->where('product_type_id', $typeId))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Product $p) => $this->present($p));

        return Inertia::render('Products/Index', [
            'products' => $products,
            'filters' => ['search' => $search, 'type' => $typeId ?: null],
            'typeOptions' => $this->typeOptions(),
            'stats' => [
                'products' => Product::count(),
                'commissioned' => Product::where('commission_per_unit', '>', 0)->count(),
                'inactive' => Product::where('is_active', false)->count(),
            ],
            'can' => ['create' => $request->user()->can('create', Product::class)],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Product::class);

        return Inertia::render('Products/Create', ['typeOptions' => $this->typeOptions()]);
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        $data = $request->safe()->except('image');

        if ($request->hasFile('image')) {
            $data['image_path'] = $request->file('image')->store('products', 'public');
        }

        Product::create($data);

        return to_route('products.index')->with('success', 'Producto creado.');
    }

    public function edit(Product $product): Response
    {
        $this->authorize('update', $product);

        return Inertia::render('Products/Edit', [
            'product' => $this->present($product),
            'typeOptions' => $this->typeOptions(),
        ]);
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        $data = $request->safe()->except('image');

        if ($request->hasFile('image')) {
            if ($product->image_path !== null) {
                Storage::disk('public')->delete($product->image_path);
            }
            $data['image_path'] = $request->file('image')->store('products', 'public');
        }

        $product->update($data);

        return to_route('products.index')->with('success', 'Producto actualizado.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $this->authorize('delete', $product);

        if ($product->image_path !== null) {
            Storage::disk('public')->delete($product->image_path);
        }

        $product->delete();

        return to_route('products.index')->with('success', 'Producto eliminado.');
    }

    /**
     * Los tipos que el formulario ofrece y el filtro usa.
     *
     * Solo los activos: un tipo apagado sigue clasificando lo que ya
     * clasificaba, pero no se le asigna a nada nuevo.
     *
     * @return array<int, array{value: int, label: string}>
     */
    private function typeOptions(): array
    {
        return ProductType::query()->active()->orderBy('name')->get(['id', 'name'])
            ->map(fn (ProductType $t): array => ['value' => $t->id, 'label' => $t->name])
            ->all();
    }

    /** @return array<string, mixed> */
    private function present(Product $p): array
    {
        return [
            'id' => $p->id,
            'sku' => $p->sku,
            'product_type_id' => $p->product_type_id,
            'type' => $p->productType?->name,
            'name' => $p->name,
            'description' => $p->description,
            'price' => (float) $p->price,
            'commission_per_unit' => (float) $p->commission_per_unit,
            'image_url' => $p->image_path === null ? null : Storage::disk('public')->url($p->image_path),
            'is_active' => $p->is_active,
        ];
    }
}
