<?php

namespace App\Http\Controllers;

use App\Enums\SupplyType;
use App\Enums\SupplyUnit;
use App\Http\Requests\StoreSupplyRequest;
use App\Http\Requests\UpdateSupplyRequest;
use App\Models\Setting;
use App\Models\Supply;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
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
            // lower(...) LIKE lower(?) en vez de LIKE a secas: LIKE distingue
            // mayusculas en PostgreSQL (produccion) pero no en SQLite
            // (pruebas). ILIKE queda descartado por no ser portable.
            ->when($search !== '', fn (Builder $q) => $q->whereRaw('lower(name) like lower(?)', ["%{$search}%"]))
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

        $this->ensureNotDesignated($supply);

        if ($supply->image_path !== null) {
            Storage::disk('public')->delete($supply->image_path);
        }

        $supply->delete();

        return to_route('supplies.index')->with('success', 'Insumo eliminado.');
    }

    /**
     * A designated alcohol/pheromone supply is referenced by id from
     * Setting, not by a foreign key, so deleting it wouldn't cascade or
     * fail loudly — RegisterSale would just silently stop deducting it on
     * every future sale until someone reopens Ajustes. This is an
     * integrity concern, not a question of authority, so it lives here
     * rather than in the policy.
     *
     * @throws ValidationException
     */
    private function ensureNotDesignated(Supply $supply): void
    {
        $id = (string) $supply->id;

        if ($id !== Setting::get('alcohol_supply_id') && $id !== Setting::get('pheromone_supply_id')) {
            return;
        }

        throw ValidationException::withMessages([
            'supply' => 'No puedes eliminar un insumo designado como alcohol o feromona en Ajustes. Cambia la designación antes de eliminarlo.',
        ]);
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
