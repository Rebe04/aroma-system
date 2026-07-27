<?php

// tests/Feature/ShiftActionsTest.php
use App\Actions\CloseShift;
use App\Actions\OpenShift;
use App\Models\Branch;
use App\Models\PaymentMethod;
use App\Models\Sale;
use App\Models\SalePayment;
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

it('closes a shift and computes the difference against float plus cash sales', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['branch_id' => $branch->id]);
    $shift = app(OpenShift::class)->handle($user, 1000);

    $cash = PaymentMethod::where('name', 'Efectivo')->value('id');
    foreach ([2500, 500] as $amount) {
        $sale = Sale::factory()->for($shift)->create(['subtotal' => $amount, 'total' => $amount]);
        SalePayment::factory()->create(['sale_id' => $sale->id, 'payment_method_id' => $cash, 'amount' => $amount]);
    }

    $closed = app(CloseShift::class)->handle($user, $shift, 4200, 'ok');

    expect($closed->isOpen())->toBeFalse()
        ->and((float) $closed->sales_total)->toBe(3000.00)
        ->and((float) $closed->cash_total)->toBe(3000.00)
        ->and((float) $closed->difference)->toBe(200.00); // 4200 - (1000 + 3000)
});

it('leaves a non-cash sale out of the drawer', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['branch_id' => $branch->id]);
    $shift = app(OpenShift::class)->handle($user, 1000);

    $sale = Sale::factory()->for($shift)->create(['subtotal' => 3000, 'total' => 3000]);
    SalePayment::factory()->create([
        'sale_id' => $sale->id,
        'payment_method_id' => PaymentMethod::where('name', 'Transferencia')->value('id'),
        'amount' => 3000,
    ]);

    // Facturo 3000, pero en la caja solo esta el fondo. Contar 1000 cuadra.
    $closed = app(CloseShift::class)->handle($user, $shift, 1000, null);

    expect((float) $closed->sales_total)->toBe(3000.00)
        ->and((float) $closed->cash_total)->toBe(0.00)
        ->and((float) $closed->difference)->toBe(0.00);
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
