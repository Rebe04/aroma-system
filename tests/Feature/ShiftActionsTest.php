<?php

// tests/Feature/ShiftActionsTest.php
use App\Actions\CloseShift;
use App\Actions\OpenShift;
use App\Models\Branch;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

it('opens a shift for a user with a branch', function () {
    $user = User::factory()->create(['branch_id' => Branch::factory()->create()->id]);
    $shift = app(OpenShift::class)->handle($user, 1500);
    expect($shift->isOpen())->toBeTrue()
        ->and((float) $shift->opening_float)->toBe(1500.00);
});

it('refuses a second open shift for the same user', function () {
    $user = User::factory()->create(['branch_id' => Branch::factory()->create()->id]);
    app(OpenShift::class)->handle($user, 1000);
    app(OpenShift::class)->handle($user, 1000);
})->throws(ValidationException::class);

it('refuses to open without a branch', function () {
    $user = User::factory()->create(['branch_id' => null]);
    app(OpenShift::class)->handle($user, 1000);
})->throws(ValidationException::class);

it('closes a shift and computes the difference against float plus sales', function () {
    $user = User::factory()->create(['branch_id' => Branch::factory()->create()->id]);
    $shift = app(OpenShift::class)->handle($user, 1000);
    Sale::factory()->for($shift)->create(['total' => 2500]);
    Sale::factory()->for($shift)->create(['total' => 500]);

    $closed = app(CloseShift::class)->handle($user, $shift, 4200, 'ok');

    expect($closed->sales_count)->toBe(2)
        ->and((float) $closed->sales_total)->toBe(3000.00)
        ->and((float) $closed->difference)->toBe(200.00) // 4200 - (1000 + 3000)
        ->and($closed->isOpen())->toBeFalse();
});

it('refuses to close an already closed shift', function () {
    $shift = Shift::factory()->closed()->create();
    app(CloseShift::class)->handle($shift->user, $shift, 1000, null);
})->throws(ValidationException::class);

it('refuses to close a shift that belongs to someone else', function () {
    $owner = User::factory()->create(['branch_id' => Branch::factory()->create()->id]);
    $intruder = User::factory()->create(['branch_id' => Branch::factory()->create()->id]);
    $shift = app(OpenShift::class)->handle($owner, 1000);

    app(CloseShift::class)->handle($intruder, $shift, 1000, null);
})->throws(ValidationException::class);

it('the database rejects a second open shift for the same user', function () {
    $user = User::factory()->create(['branch_id' => Branch::factory()->create()->id]);
    Shift::factory()->create(['user_id' => $user->id]); // open (factory default)
    Shift::factory()->create(['user_id' => $user->id]); // second open -> constraint violation
})->throws(QueryException::class);
