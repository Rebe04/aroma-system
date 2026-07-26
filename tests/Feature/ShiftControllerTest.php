<?php

use App\Actions\OpenShift;
use App\Enums\Role;
use App\Models\Branch;
use App\Models\Shift;
use App\Models\User;

it('opens a shift from the POS and redirects to ventas', function () {
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);
    $this->actingAs($user)
        ->post(route('shifts.open'), ['opening_float' => 1000])
        ->assertRedirect(route('pos.index'));
    expect(Shift::where('user_id', $user->id)->open()->exists())->toBeTrue();
});

it('closes an open shift', function () {
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);
    $shift = app(OpenShift::class)->handle($user, 1000);
    $this->actingAs($user)
        ->patch(route('shifts.close', $shift), ['counted_amount' => 1000, 'note' => 'cierre'])
        ->assertRedirect(route('shifts.show', $shift));
    expect($shift->fresh()->isOpen())->toBeFalse();
});

it('lets a vendedor see only their own shifts', function () {
    $mine = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);
    $other = Shift::factory()->create();
    $this->actingAs($mine)->get(route('shifts.show', $other))->assertForbidden();
});
