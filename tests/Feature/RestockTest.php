<?php

use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\InventoryLog;
use App\Models\Perfume;
use App\Models\User;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->perfume = Perfume::factory()->create();
    $this->admin = User::factory()->admin()->create();
});

it('creates the stock row and a log on the first restock', function () {
    $this->actingAs($this->admin)->post('/stock/reabastecer', [
        'branch_id' => $this->branch->id,
        'perfume_id' => $this->perfume->id,
        'ounces' => 12.5,
    ])->assertRedirect();

    $item = InventoryItem::where('branch_id', $this->branch->id)->where('perfume_id', $this->perfume->id)->first();
    expect((float) $item->quantity_oz)->toBe(12.5);

    $log = InventoryLog::where('inventory_item_id', $item->id)->first();
    expect($log)->not->toBeNull()
        ->and((float) $log->quantity_before)->toBe(0.0)
        ->and((float) $log->quantity_after)->toBe(12.5)
        ->and($log->user_id)->toBe($this->admin->id);
});

it('adds onto an existing quantity', function () {
    $item = InventoryItem::factory()->create([
        'branch_id' => $this->branch->id,
        'perfume_id' => $this->perfume->id,
        'quantity_oz' => 10,
    ]);

    $this->actingAs($this->admin)->post('/stock/reabastecer', [
        'branch_id' => $this->branch->id,
        'perfume_id' => $this->perfume->id,
        'ounces' => 5.25,
    ]);

    expect((float) $item->fresh()->quantity_oz)->toBe(15.25);
});

it('rejects a non-positive amount', function () {
    $this->actingAs($this->admin)->post('/stock/reabastecer', [
        'branch_id' => $this->branch->id,
        'perfume_id' => $this->perfume->id,
        'ounces' => 0,
    ])->assertSessionHasErrors('ounces');
});

it('forces the branch to the vendedor own branch', function () {
    $ownBranch = Branch::factory()->create();
    $otherBranch = Branch::factory()->create();
    $vendedor = User::factory()->vendedor()->create(['branch_id' => $ownBranch->id]);

    $this->actingAs($vendedor)->post('/stock/reabastecer', [
        'branch_id' => $otherBranch->id,
        'perfume_id' => $this->perfume->id,
        'ounces' => 3,
    ])->assertRedirect();

    expect(InventoryItem::where('branch_id', $ownBranch->id)->where('perfume_id', $this->perfume->id)->exists())->toBeTrue()
        ->and(InventoryItem::where('branch_id', $otherBranch->id)->where('perfume_id', $this->perfume->id)->exists())->toBeFalse();
});

it('refuses a vendedor with no branch', function () {
    $vendedor = User::factory()->vendedor()->create(['branch_id' => null]);

    $this->actingAs($vendedor)->post('/stock/reabastecer', [
        'branch_id' => $this->branch->id,
        'perfume_id' => $this->perfume->id,
        'ounces' => 3,
    ])->assertForbidden();
});

it('rejects restocking a soft-deleted branch', function () {
    $branch = Branch::factory()->create();
    $perfume = Perfume::factory()->create();
    $branch->delete();

    $this->actingAs(User::factory()->admin()->create())
        ->post('/stock/reabastecer', [
            'branch_id' => $branch->id,
            'perfume_id' => $perfume->id,
            'ounces' => 5,
        ])
        ->assertSessionHasErrors('branch_id');
});
