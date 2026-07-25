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
