<?php

use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\InventoryLog;
use App\Models\Perfume;
use App\Models\User;

beforeEach(function () {
    $this->superadmin = User::factory()->superadmin()->create();
    $this->admin = User::factory()->admin()->create();
});

it('shows the movement log to a superadmin', function () {
    $item = InventoryItem::factory()->create([
        'branch_id' => Branch::factory()->create(['name' => 'Centro']),
        'perfume_id' => Perfume::factory()->create(['name' => 'Vainilla']),
    ]);
    InventoryLog::factory()->create([
        'inventory_item_id' => $item->id,
        'user_id' => $this->superadmin->id,
        'quantity_before' => 0,
        'quantity_after' => 10,
    ]);

    $this->actingAs($this->superadmin)
        ->get('/stock/movimientos')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Inventory/Logs', false)
            ->has('logs.data', 1)
            ->where('logs.data.0.branch', 'Centro')
            ->where('logs.data.0.perfume', 'Vainilla')
            ->where('logs.data.0.delta', '10.00'));
});

it('survives a soft-deleted branch or perfume in the history', function () {
    $branch = Branch::factory()->create(['name' => 'Centro']);
    $perfume = Perfume::factory()->create(['name' => 'Vainilla']);
    $item = InventoryItem::factory()->create([
        'branch_id' => $branch->id,
        'perfume_id' => $perfume->id,
    ]);
    InventoryLog::factory()->create([
        'inventory_item_id' => $item->id,
        'user_id' => $this->superadmin->id,
        'quantity_before' => 0,
        'quantity_after' => 10,
    ]);

    $branch->delete();
    $perfume->delete();

    $this->actingAs($this->superadmin)
        ->get('/stock/movimientos')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Inventory/Logs', false)
            ->where('logs.data.0.branch', 'Sucursal eliminada')
            ->where('logs.data.0.perfume', 'Perfume eliminado'));
});

it('refuses the movement log to an admin', function () {
    $this->actingAs($this->admin)->get('/stock/movimientos')->assertForbidden();
});

it('refuses the movement log to a vendedor', function () {
    $this->actingAs(User::factory()->vendedor()->create())
        ->get('/stock/movimientos')
        ->assertForbidden();
});

it('finds a movement made at 8pm Bogota under that day, not the next', function () {
    $log = InventoryLog::factory()->create();
    // 2026-07-28 01:00 UTC = 2026-07-27 20:00 en Bogota.
    $log->forceFill(['created_at' => '2026-07-28 01:00:00'])->save();

    $this->actingAs($this->superadmin)
        ->get(route('inventory-logs.index', ['from' => '2026-07-27', 'to' => '2026-07-27']))
        ->assertInertia(fn ($page) => $page->count('logs.data', 1));

    $this->actingAs($this->superadmin)
        ->get(route('inventory-logs.index', ['from' => '2026-07-28', 'to' => '2026-07-28']))
        ->assertInertia(fn ($page) => $page->count('logs.data', 0));
});

it('filters movements up to a "to" date, excluding a later one', function () {
    // El test de arriba prueba "from" (la segunda peticion solo puede fallar
    // por el limite inferior), pero ninguna prueba aislaba "to": una fila
    // fechada despues del rango, con todo lo demas igual, es la unica forma
    // de probar que ese limite superior hace algo por si solo.
    $item = InventoryItem::factory()->create();
    $target = InventoryLog::factory()->create(['inventory_item_id' => $item->id, 'user_id' => $this->superadmin->id]);
    $target->forceFill(['created_at' => '2026-07-27 12:00:00'])->save();

    // Mismo item, mismo usuario: solo la fecha (despues del limite "hasta") difiere.
    $later = InventoryLog::factory()->create(['inventory_item_id' => $item->id, 'user_id' => $this->superadmin->id]);
    $later->forceFill(['created_at' => '2026-08-05 12:00:00'])->save();

    $this->actingAs($this->superadmin)
        ->get(route('inventory-logs.index', ['to' => '2026-07-30']))
        ->assertInertia(fn ($page) => $page
            ->count('logs.data', 1)
            ->where('logs.data.0.id', $target->id));
});

it('filters movements by user', function () {
    $mine = InventoryLog::factory()->create(['user_id' => $this->superadmin->id]);
    InventoryLog::factory()->create();

    $this->actingAs($this->superadmin)
        ->get(route('inventory-logs.index', ['user' => $this->superadmin->id]))
        ->assertInertia(fn ($page) => $page
            ->count('logs.data', 1)
            ->where('logs.data.0.id', $mine->id));
});

it('filters movements by branch', function () {
    $branchA = Branch::factory()->create();
    $branchB = Branch::factory()->create();
    $perfume = Perfume::factory()->create();
    $itemA = InventoryItem::factory()->create(['branch_id' => $branchA->id, 'perfume_id' => $perfume->id]);
    $itemB = InventoryItem::factory()->create(['branch_id' => $branchB->id, 'perfume_id' => $perfume->id]);

    // Mismo perfume, mismo usuario: solo la sucursal difiere.
    $target = InventoryLog::factory()->create(['inventory_item_id' => $itemA->id, 'user_id' => $this->superadmin->id]);
    InventoryLog::factory()->create(['inventory_item_id' => $itemB->id, 'user_id' => $this->superadmin->id]);

    $this->actingAs($this->superadmin)
        ->get(route('inventory-logs.index', ['branch' => $branchA->id]))
        ->assertInertia(fn ($page) => $page
            ->count('logs.data', 1)
            ->where('logs.data.0.id', $target->id));
});

it('filters movements by perfume', function () {
    $branch = Branch::factory()->create();
    $perfumeA = Perfume::factory()->create();
    $perfumeB = Perfume::factory()->create();
    $itemA = InventoryItem::factory()->create(['branch_id' => $branch->id, 'perfume_id' => $perfumeA->id]);
    $itemB = InventoryItem::factory()->create(['branch_id' => $branch->id, 'perfume_id' => $perfumeB->id]);

    // Misma sucursal, mismo usuario: solo el perfume difiere.
    $target = InventoryLog::factory()->create(['inventory_item_id' => $itemA->id, 'user_id' => $this->superadmin->id]);
    InventoryLog::factory()->create(['inventory_item_id' => $itemB->id, 'user_id' => $this->superadmin->id]);

    $this->actingAs($this->superadmin)
        ->get(route('inventory-logs.index', ['perfume' => $perfumeA->id]))
        ->assertInertia(fn ($page) => $page
            ->count('logs.data', 1)
            ->where('logs.data.0.id', $target->id));
});

it('rejects a reversed date range instead of showing an unexplained empty list', function () {
    $this->actingAs($this->superadmin)
        ->get(route('inventory-logs.index', ['from' => '2026-07-28', 'to' => '2026-07-27']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Inventory/Logs', false)
            ->where('filterErrors.to', 'La fecha "Hasta" no puede ser anterior a "Desde".'));
});

it('keeps the other filters and the typed dates when the date range is reversed', function () {
    // Antes, un $request->validate() fallido redirigia a la URL anterior:
    // como Inertia manda X-Requested-With en cada visita, la sesion nunca
    // actualiza _previous.url para estas peticiones, asi que el redirect
    // caia en la ultima carga de pagina completa (sin filtros), borrando
    // branch y las fechas escritas por un solo campo invertido.
    $branch = Branch::factory()->create();

    $this->actingAs($this->superadmin)
        ->get(route('inventory-logs.index', ['branch' => $branch->id, 'from' => '2026-07-28', 'to' => '2026-07-27']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Inventory/Logs', false)
            ->where('filters.branch', $branch->id)
            ->where('filters.from', '2026-07-28')
            ->where('filters.to', '2026-07-27')
            ->where('filterErrors.to', 'La fecha "Hasta" no puede ser anterior a "Desde".'));
});

it('offers every active user in the filter, not only those with movements', function () {
    // $this->superadmin y $this->admin del beforeEach ya cuentan como activos:
    // el total esperado no es un numero fijo, es la base mas los dos de aqui.
    $before = User::query()->active()->count();

    User::factory()->create(['name' => 'Beto']);
    User::factory()->create(['name' => 'Carlos', 'is_active' => false]);

    $this->actingAs($this->superadmin)->get(route('inventory-logs.index'))
        ->assertInertia(fn ($page) => $page
            ->count('users', $before + 1)
            ->where('users', fn ($users) => $users->pluck('name')->contains('Beto')
                && ! $users->pluck('name')->contains('Carlos')));
});

it('sends today in the business timezone for the Hoy button', function () {
    $this->travelTo('2026-07-28 02:00:00');

    $this->actingAs($this->superadmin)
        ->get(route('inventory-logs.index'))
        ->assertInertia(fn ($page) => $page->where('today', '2026-07-27'));
});
