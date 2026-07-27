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
