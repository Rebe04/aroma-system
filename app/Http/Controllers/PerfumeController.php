<?php

namespace App\Http\Controllers;

use App\Actions\RestockInventory;
use App\Http\Requests\StorePerfumeRequest;
use App\Http\Requests\UpdatePerfumeRequest;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Perfume;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PerfumeController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Perfume::class);

        $search = trim((string) $request->string('search'));
        $status = $request->string('status')->toString() ?: 'activos';

        $perfumes = Perfume::query()
            ->when($status === 'activos', fn (Builder $q) => $q->where('is_active', true))
            ->when($status === 'inactivos', fn (Builder $q) => $q->where('is_active', false))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner
                ->where('name', 'like', "%{$search}%")
                ->orWhere('uuid', 'like', "%{$search}%")))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Perfume $perfume) => [
                'id' => $perfume->id,
                'uuid' => $perfume->uuid,
                'name' => $perfume->name,
                'description' => $perfume->description,
                'is_active' => $perfume->is_active,
                'created_at' => $perfume->created_at->toIso8601String(),
            ]);

        return Inertia::render('Perfumes/Index', [
            'perfumes' => $perfumes,
            'filters' => ['search' => $search, 'status' => $status],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Perfume::class);

        return Inertia::render('Perfumes/Create', [
            'branchOptions' => Branch::active()->orderBy('name')->get(['id', 'name'])
                ->map(fn (Branch $b) => ['value' => $b->id, 'label' => $b->name])
                ->all(),
            'categoryOptions' => $this->categoryOptions(),
        ]);
    }

    public function store(StorePerfumeRequest $request, RestockInventory $restocker): RedirectResponse
    {
        $attributes = $request->safe()->only(['name', 'description', 'category_id', 'is_active']);

        if (! $request->filled('ounces')) {
            Perfume::create($attributes);

            return to_route('perfumes.index')->with('success', 'Perfume creado.');
        }

        // Create the catalog entry and seed its opening stock as a single unit:
        // if recording the movement fails, the perfume is rolled back too, so we
        // never leave an orphan catalog entry whose "initial" stock was never
        // actually logged. RestockInventory::add opens its own transaction, which
        // nests here as a savepoint.
        DB::transaction(function () use ($request, $restocker, $attributes) {
            $perfume = Perfume::create($attributes);

            $restocker->add(
                branchId: (int) $request->validated('branch_id'),
                perfumeId: $perfume->id,
                ounces: (float) $request->validated('ounces'),
                actorId: $request->user()->id,
            );
        });

        return to_route('perfumes.index')->with('success', 'Perfume creado con stock inicial.');
    }

    public function edit(Perfume $perfume): Response
    {
        $this->authorize('update', $perfume);

        return Inertia::render('Perfumes/Edit', [
            'perfume' => [
                'id' => $perfume->id,
                'uuid' => $perfume->uuid,
                'name' => $perfume->name,
                'description' => $perfume->description,
                'category_id' => $perfume->category_id,
                'is_active' => $perfume->is_active,
            ],
            'categoryOptions' => $this->categoryOptions(),
        ]);
    }

    public function update(UpdatePerfumeRequest $request, Perfume $perfume): RedirectResponse
    {
        $perfume->update($request->safe()->only(['name', 'description', 'category_id', 'is_active']));

        return to_route('perfumes.index')->with('success', 'Perfume actualizado.');
    }

    public function destroy(Perfume $perfume): RedirectResponse
    {
        $this->authorize('delete', $perfume);

        $perfume->delete();

        return to_route('perfumes.index')->with('success', 'Perfume eliminado.');
    }

    /**
     * @return list<array{value: int, label: string}>
     */
    private function categoryOptions(): array
    {
        return Category::active()->orderBy('name')->get(['id', 'name'])
            ->map(fn (Category $c) => ['value' => $c->id, 'label' => $c->name])
            ->all();
    }
}
