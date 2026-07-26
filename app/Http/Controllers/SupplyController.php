<?php

namespace App\Http\Controllers;

use App\Enums\SupplyType;
use App\Enums\SupplyUnit;
use App\Http\Requests\StoreSupplyRequest;
use App\Http\Requests\UpdateSupplyRequest;
use App\Models\Supply;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class SupplyController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Supply::class);

        $search = trim((string) $request->string('search'));
        $type = $request->string('type')->toString();

        $supplies = Supply::query()
            ->when($search !== '', fn (Builder $q) => $q->where('name', 'like', "%{$search}%"))
            ->when(SupplyType::tryFrom($type) !== null, fn (Builder $q) => $q->where('type', $type))
            ->orderBy('type')->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Supply $s) => $this->present($s));

        return Inertia::render('Supplies/Index', [
            'supplies' => $supplies,
            'filters' => ['search' => $search, 'type' => $type ?: null],
            'typeOptions' => SupplyType::options(),
            'can' => ['create' => $request->user()->can('create', Supply::class)],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Supply::class);

        return Inertia::render('Supplies/Create', [
            'typeOptions' => SupplyType::options(),
            'unitOptions' => SupplyUnit::options(),
        ]);
    }

    public function store(StoreSupplyRequest $request): RedirectResponse
    {
        $data = $request->safe()->except('image');

        if ($request->hasFile('image')) {
            $data['image_path'] = $request->file('image')->store('supplies', 'public');
        }

        Supply::create($data);

        return to_route('supplies.index')->with('success', 'Insumo creado.');
    }

    public function edit(Supply $supply): Response
    {
        $this->authorize('update', $supply);

        return Inertia::render('Supplies/Edit', [
            'supply' => $this->present($supply),
            'typeOptions' => SupplyType::options(),
            'unitOptions' => SupplyUnit::options(),
        ]);
    }

    public function update(UpdateSupplyRequest $request, Supply $supply): RedirectResponse
    {
        $data = $request->safe()->except('image');

        if ($request->hasFile('image')) {
            if ($supply->image_path !== null) {
                Storage::disk('public')->delete($supply->image_path);
            }
            $data['image_path'] = $request->file('image')->store('supplies', 'public');
        }

        $supply->update($data);

        return to_route('supplies.index')->with('success', 'Insumo actualizado.');
    }

    public function destroy(Supply $supply): RedirectResponse
    {
        $this->authorize('delete', $supply);

        if ($supply->image_path !== null) {
            Storage::disk('public')->delete($supply->image_path);
        }

        $supply->delete();

        return to_route('supplies.index')->with('success', 'Insumo eliminado.');
    }

    /** @return array<string, mixed> */
    private function present(Supply $s): array
    {
        return [
            'id' => $s->id,
            'type' => $s->type->value,
            'type_label' => $s->type->label(),
            'type_tone' => $s->type->tone(),
            'unit' => $s->unit->value,
            'unit_label' => $s->unit->label(),
            'name' => $s->name,
            'price' => $s->price,
            'capacity_ml' => $s->capacity_ml,
            'image_url' => $s->image_path === null ? null : Storage::disk('public')->url($s->image_path),
            'is_active' => $s->is_active,
        ];
    }
}
