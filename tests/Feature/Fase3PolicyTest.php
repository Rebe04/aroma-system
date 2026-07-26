<?php

use App\Enums\Role;
use App\Models\Branch;
use App\Models\Category;
use App\Models\InventoryItem;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
use App\Models\User;

it('lets only managers manage categories, supplies, settings and adjust stock', function () {
    $vendedor = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);
    $admin = User::factory()->create(['role' => Role::Admin]);

    expect($vendedor->can('viewAny', Category::class))->toBeFalse()
        ->and($vendedor->can('adjust', InventoryItem::class))->toBeFalse()
        ->and($vendedor->can('adjust', SupplyInventoryItem::class))->toBeFalse()
        ->and($admin->can('create', Supply::class))->toBeTrue()
        ->and($admin->can('adjust', InventoryItem::class))->toBeTrue();
});

it('lets a vendedor with a branch restock supplies but not without one', function () {
    $withBranch = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);
    $without = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => null]);

    expect($withBranch->can('restock', SupplyInventoryItem::class))->toBeTrue()
        ->and($without->can('restock', SupplyInventoryItem::class))->toBeFalse();
});
