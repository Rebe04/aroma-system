<?php

use App\Enums\Role;
use App\Models\Branch;
use App\Models\Category;
use App\Models\InventoryItem;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Shift;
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

it('lets only managers view, create, update and delete categories', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $vendedor = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);

    expect($admin->can('viewAny', Category::class))->toBeTrue()
        ->and($admin->can('create', Category::class))->toBeTrue()
        ->and($admin->can('update', Category::class))->toBeTrue()
        ->and($admin->can('delete', Category::class))->toBeTrue()
        ->and($vendedor->can('viewAny', Category::class))->toBeFalse()
        ->and($vendedor->can('create', Category::class))->toBeFalse()
        ->and($vendedor->can('update', Category::class))->toBeFalse()
        ->and($vendedor->can('delete', Category::class))->toBeFalse();
});

it('lets only managers view, create, update and delete supplies', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $vendedor = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);

    expect($admin->can('viewAny', Supply::class))->toBeTrue()
        ->and($admin->can('create', Supply::class))->toBeTrue()
        ->and($admin->can('update', Supply::class))->toBeTrue()
        ->and($admin->can('delete', Supply::class))->toBeTrue()
        ->and($vendedor->can('viewAny', Supply::class))->toBeFalse()
        ->and($vendedor->can('create', Supply::class))->toBeFalse()
        ->and($vendedor->can('update', Supply::class))->toBeFalse()
        ->and($vendedor->can('delete', Supply::class))->toBeFalse();
});

it('lets only managers view, create, update and delete settings', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $vendedor = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);

    expect($admin->can('viewAny', Setting::class))->toBeTrue()
        ->and($admin->can('create', Setting::class))->toBeTrue()
        ->and($admin->can('update', Setting::class))->toBeTrue()
        ->and($admin->can('delete', Setting::class))->toBeTrue()
        ->and($vendedor->can('viewAny', Setting::class))->toBeFalse()
        ->and($vendedor->can('create', Setting::class))->toBeFalse()
        ->and($vendedor->can('update', Setting::class))->toBeFalse()
        ->and($vendedor->can('delete', Setting::class))->toBeFalse();
});

it('passes the viewAny gate for everyone; narrowing to own shifts happens in the controller, not here', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $vendedor = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);

    expect($admin->can('viewAny', Shift::class))->toBeTrue()
        ->and($vendedor->can('viewAny', Shift::class))->toBeTrue();
});

it('lets the owner or a manager view a single shift, but not another vendedor', function () {
    $owner = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);
    $otherVendedor = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);
    $admin = User::factory()->create(['role' => Role::Admin]);
    $shift = Shift::factory()->create(['user_id' => $owner->id]);

    expect($owner->can('view', $shift))->toBeTrue()
        ->and($admin->can('view', $shift))->toBeTrue()
        ->and($otherVendedor->can('view', $shift))->toBeFalse();
});

it('lets a user with a branch open and close a shift, but not one without a branch', function () {
    $withBranch = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);
    $withoutBranch = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => null]);

    expect($withBranch->can('open', Shift::class))->toBeTrue()
        ->and($withBranch->can('close', Shift::class))->toBeTrue()
        ->and($withoutBranch->can('open', Shift::class))->toBeFalse()
        ->and($withoutBranch->can('close', Shift::class))->toBeFalse();
});

it('lets only managers view all sales', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $vendedor = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);

    expect($admin->can('viewAny', Sale::class))->toBeTrue()
        ->and($vendedor->can('viewAny', Sale::class))->toBeFalse();
});

it('lets a vendedor with an open shift ring up a sale, but not one with a closed shift or no shift at all', function () {
    $branch = Branch::factory()->create();

    $withOpenShift = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => $branch->id]);
    Shift::factory()->create(['user_id' => $withOpenShift->id, 'branch_id' => $branch->id]);

    $withNoShift = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => $branch->id]);

    $withClosedShiftOnly = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => $branch->id]);
    Shift::factory()->closed()->create(['user_id' => $withClosedShiftOnly->id, 'branch_id' => $branch->id]);

    expect($withOpenShift->can('create', Sale::class))->toBeTrue()
        ->and($withNoShift->can('create', Sale::class))->toBeFalse()
        ->and($withClosedShiftOnly->can('create', Sale::class))->toBeFalse();
});

it('lets everyone view supply inventory but only managers adjust it', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $vendedor = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);

    expect($admin->can('viewAny', SupplyInventoryItem::class))->toBeTrue()
        ->and($vendedor->can('viewAny', SupplyInventoryItem::class))->toBeTrue()
        ->and($admin->can('adjust', SupplyInventoryItem::class))->toBeTrue()
        ->and($vendedor->can('adjust', SupplyInventoryItem::class))->toBeFalse();
});
