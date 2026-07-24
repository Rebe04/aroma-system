<?php

use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\InventoryLog;
use App\Models\User;

beforeEach(function () {
    $this->superadmin = User::factory()->superadmin()->create();
    $this->admin = User::factory()->admin()->create();
    $this->vendedorConSucursal = User::factory()->vendedor()->create(['branch_id' => Branch::factory()]);
    $this->vendedorSinSucursal = User::factory()->vendedor()->create(['branch_id' => null]);
});

it('lets every role view the stock', function () {
    expect($this->superadmin->can('viewAny', InventoryItem::class))->toBeTrue()
        ->and($this->admin->can('viewAny', InventoryItem::class))->toBeTrue()
        ->and($this->vendedorConSucursal->can('viewAny', InventoryItem::class))->toBeTrue();
});

it('lets superadmin, admin and a vendedor with a branch restock', function () {
    expect($this->superadmin->can('restock', InventoryItem::class))->toBeTrue()
        ->and($this->admin->can('restock', InventoryItem::class))->toBeTrue()
        ->and($this->vendedorConSucursal->can('restock', InventoryItem::class))->toBeTrue();
});

it('stops a vendedor with no branch from restocking', function () {
    expect($this->vendedorSinSucursal->can('restock', InventoryItem::class))->toBeFalse();
});

it('lets only the superadmin view movement logs', function () {
    expect($this->superadmin->can('viewAny', InventoryLog::class))->toBeTrue()
        ->and($this->admin->can('viewAny', InventoryLog::class))->toBeFalse()
        ->and($this->vendedorConSucursal->can('viewAny', InventoryLog::class))->toBeFalse();
});
