<?php

use App\Models\Branch;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
use App\Models\SupplyInventoryLog;
use App\Models\User;

function supplyLog(Branch $branch, Supply $supply, User $user, string $createdAt): SupplyInventoryLog
{
    $item = SupplyInventoryItem::query()->firstOrCreate(
        ['branch_id' => $branch->id, 'supply_id' => $supply->id],
        ['quantity' => 10]
    );
    $log = SupplyInventoryLog::create([
        'supply_inventory_item_id' => $item->id,
        'user_id' => $user->id,
        'quantity_before' => 0,
        'quantity_after' => 10,
        'note' => 'Prueba',
    ]);

    $log->forceFill(['created_at' => $createdAt])->save();

    return $log;
}

it('filters supply movements by branch, supply, user and date', function () {
    $manager = User::factory()->superadmin()->create();
    $other = User::factory()->create();
    $branchA = Branch::factory()->create();
    $branchB = Branch::factory()->create();
    $envase = Supply::factory()->container(100, 0)->create();
    $alcohol = Supply::factory()->alcohol()->create();

    $target = supplyLog($branchA, $envase, $manager, '2026-07-28 01:00:00'); // 27/07 20:00 Bogota
    supplyLog($branchB, $alcohol, $other, '2026-07-28 01:00:00');
    supplyLog($branchA, $envase, $manager, '2026-07-30 12:00:00');

    $this->actingAs($manager)->get(route('supply-inventory-logs.index', [
        'branch' => $branchA->id, 'supply' => $envase->id, 'user' => $manager->id,
        'from' => '2026-07-27', 'to' => '2026-07-27',
    ]))->assertInertia(fn ($page) => $page
        ->count('logs.data', 1)
        ->where('logs.data.0.id', $target->id));
});

// El test combinado de arriba no aisla nada por si solo: la fila que hay que
// excluir difiere del target en sucursal, insumo Y usuario a la vez, asi que
// borrar cualquiera de esos tres `when()` del controlador (dejando los otros
// dos) la seguiria excluyendo igual. Cada test de aqui abajo cambia una sola
// dimension a la vez para que solo su propio filtro pueda explicar el resultado.

it('filters supply movements by branch only', function () {
    $user = User::factory()->superadmin()->create();
    $supply = Supply::factory()->container(100, 0)->create();
    $branchA = Branch::factory()->create();
    $branchB = Branch::factory()->create();

    // Mismo insumo, mismo usuario, misma fecha: solo la sucursal difiere.
    $target = supplyLog($branchA, $supply, $user, '2026-07-27 12:00:00');
    supplyLog($branchB, $supply, $user, '2026-07-27 12:00:00');

    $this->actingAs($user)->get(route('supply-inventory-logs.index', ['branch' => $branchA->id]))
        ->assertInertia(fn ($page) => $page
            ->count('logs.data', 1)
            ->where('logs.data.0.id', $target->id));
});

it('filters supply movements by supply only', function () {
    $user = User::factory()->superadmin()->create();
    $branch = Branch::factory()->create();
    $supplyA = Supply::factory()->container(100, 0)->create();
    $supplyB = Supply::factory()->alcohol()->create();

    // Misma sucursal, mismo usuario, misma fecha: solo el insumo difiere.
    $target = supplyLog($branch, $supplyA, $user, '2026-07-27 12:00:00');
    supplyLog($branch, $supplyB, $user, '2026-07-27 12:00:00');

    $this->actingAs($user)->get(route('supply-inventory-logs.index', ['supply' => $supplyA->id]))
        ->assertInertia(fn ($page) => $page
            ->count('logs.data', 1)
            ->where('logs.data.0.id', $target->id));
});

it('filters supply movements by user only', function () {
    $branch = Branch::factory()->create();
    $supply = Supply::factory()->container(100, 0)->create();
    $userA = User::factory()->superadmin()->create();
    $userB = User::factory()->create();

    // Misma sucursal, mismo insumo, misma fecha: solo el usuario difiere.
    $target = supplyLog($branch, $supply, $userA, '2026-07-27 12:00:00');
    supplyLog($branch, $supply, $userB, '2026-07-27 12:00:00');

    $this->actingAs($userA)->get(route('supply-inventory-logs.index', ['user' => $userA->id]))
        ->assertInertia(fn ($page) => $page
            ->count('logs.data', 1)
            ->where('logs.data.0.id', $target->id));
});

// El test combinado tambien envia "from" y "to" juntos, asi que su fila
// distractora (30/07, fuera de ambos) queda excluida por "to" sola: borrar
// solo el when() de "from" del controlador no lo hace fallar. Aislar cada
// limite en su propia peticion (sin el otro parametro) es la unica forma de
// probar que hace algo por si mismo.

it('filters supply movements by "from" only', function () {
    $branch = Branch::factory()->create();
    $supply = Supply::factory()->container(100, 0)->create();
    $user = User::factory()->superadmin()->create();

    // Mismo branch/insumo/usuario: solo la fecha (antes del limite "desde") difiere.
    $target = supplyLog($branch, $supply, $user, '2026-07-27 12:00:00');
    supplyLog($branch, $supply, $user, '2026-07-01 12:00:00');

    $this->actingAs($user)->get(route('supply-inventory-logs.index', ['from' => '2026-07-20']))
        ->assertInertia(fn ($page) => $page
            ->count('logs.data', 1)
            ->where('logs.data.0.id', $target->id));
});

it('filters supply movements by "to" only', function () {
    $branch = Branch::factory()->create();
    $supply = Supply::factory()->container(100, 0)->create();
    $user = User::factory()->superadmin()->create();

    // Mismo branch/insumo/usuario: solo la fecha (despues del limite "hasta") difiere.
    $target = supplyLog($branch, $supply, $user, '2026-07-27 12:00:00');
    supplyLog($branch, $supply, $user, '2026-08-05 12:00:00');

    $this->actingAs($user)->get(route('supply-inventory-logs.index', ['to' => '2026-07-30']))
        ->assertInertia(fn ($page) => $page
            ->count('logs.data', 1)
            ->where('logs.data.0.id', $target->id));
});

it('rejects a reversed date range', function () {
    $this->actingAs(User::factory()->superadmin()->create())
        ->get(route('supply-inventory-logs.index', ['from' => '2026-07-28', 'to' => '2026-07-27']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('SupplyInventory/Logs', false)
            ->where('filterErrors.to', 'La fecha "Hasta" no puede ser anterior a "Desde".'));
});

it('keeps the other filters and the typed dates when the date range is reversed', function () {
    // Sin redirect: branch y las fechas escritas sobreviven al fallo de "to".
    // Una prueba que solo revise el mensaje de error no habria detectado que
    // el redirect de $request->validate() los borraba a todos.
    $branch = Branch::factory()->create();

    $this->actingAs(User::factory()->superadmin()->create())
        ->get(route('supply-inventory-logs.index', ['branch' => $branch->id, 'from' => '2026-07-28', 'to' => '2026-07-27']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('SupplyInventory/Logs', false)
            ->where('filters.branch', $branch->id)
            ->where('filters.from', '2026-07-28')
            ->where('filters.to', '2026-07-27')
            ->where('filterErrors.to', 'La fecha "Hasta" no puede ser anterior a "Desde".'));
});

it('sends the filter options the screen needs', function () {
    $manager = User::factory()->superadmin()->create(['name' => 'Ana']);
    Branch::factory()->create(['name' => 'Centro']);
    Supply::factory()->container(100, 0)->create(['name' => 'Envase 100ml']);

    $this->actingAs($manager)->get(route('supply-inventory-logs.index'))
        ->assertInertia(fn ($page) => $page
            ->has('branches')->has('supplies')->has('users')->has('today')
            ->where('users.0.name', 'Ana'));
});
