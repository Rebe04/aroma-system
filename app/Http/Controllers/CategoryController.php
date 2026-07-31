<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCategoryRequest;
use App\Http\Requests\UpdateCategoryRequest;
use App\Models\Category;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Category::class);

        $search = trim((string) $request->string('search'));

        $categories = Category::query()
            ->withCount('perfumes')
            // lower(...) LIKE lower(?) en vez de LIKE a secas: LIKE distingue
            // mayusculas en PostgreSQL (produccion) pero no en SQLite
            // (pruebas). ILIKE queda descartado por no ser portable.
            ->when($search !== '', fn (Builder $q) => $q->whereRaw('lower(name) like lower(?)', ["%{$search}%"]))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Category $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'price_per_oz' => $c->price_per_oz,
                'is_active' => $c->is_active,
                'perfumes_count' => $c->perfumes_count,
            ]);

        return Inertia::render('Categories/Index', [
            'categories' => $categories,
            'filters' => ['search' => $search],
            'can' => ['create' => $request->user()->can('create', Category::class)],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Category::class);

        return Inertia::render('Categories/Create');
    }

    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        Category::create($request->validated());

        return to_route('categories.index')->with('success', 'Categoría creada.');
    }

    public function edit(Category $category): Response
    {
        $this->authorize('update', $category);

        return Inertia::render('Categories/Edit', [
            'category' => [
                'id' => $category->id,
                'name' => $category->name,
                'price_per_oz' => $category->price_per_oz,
                'is_active' => $category->is_active,
            ],
        ]);
    }

    public function update(UpdateCategoryRequest $request, Category $category): RedirectResponse
    {
        $category->update($request->validated());

        return to_route('categories.index')->with('success', 'Categoría actualizada.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        $this->authorize('delete', $category);

        $category->delete();

        return to_route('categories.index')->with('success', 'Categoría eliminada.');
    }
}
