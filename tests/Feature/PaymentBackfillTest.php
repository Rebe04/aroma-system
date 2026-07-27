<?php

use App\Models\Branch;
use App\Models\PaymentMethod;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** La migracion de datos, invocable a mano para probar el respaldo. */
function backfillMigration(): object
{
    return require database_path('migrations/2026_07_27_120400_backfill_sales_to_cash_payments.php');
}

/**
 * Una venta como las que existian antes de Fase 4. SaleFactory no crea pagos,
 * asi que basta con devolver subtotal a cero para reproducir el estado que
 * dejo la migracion de columnas sobre las filas viejas.
 */
function legacySale(Shift $shift, float $total): Sale
{
    $sale = Sale::factory()->create([
        'shift_id' => $shift->id,
        'user_id' => $shift->user_id,
        'branch_id' => $shift->branch_id,
        'total' => $total,
    ]);
    DB::table('sales')->where('id', $sale->id)->update(['subtotal' => 0, 'surcharge_total' => 0]);

    return $sale->fresh();
}

it('gives every legacy sale a single cash payment and copies total into subtotal', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['branch_id' => $branch->id]);
    $shift = Shift::factory()->create(['user_id' => $user->id, 'branch_id' => $branch->id]);
    $sale = legacySale($shift, 3070);

    backfillMigration()->up();

    $payments = SalePayment::where('sale_id', $sale->id)->get();

    expect($payments)->toHaveCount(1)
        ->and($payments[0]->payment_method_id)->toBe(PaymentMethod::where('name', 'Efectivo')->value('id'))
        ->and((float) $payments[0]->amount)->toBe(3070.00)
        ->and((float) $payments[0]->surcharge_amount)->toBe(0.00)
        ->and((float) $sale->fresh()->subtotal)->toBe(3070.00);
});

it('does not duplicate payments when run twice', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['branch_id' => $branch->id]);
    $shift = Shift::factory()->create(['user_id' => $user->id, 'branch_id' => $branch->id]);
    $sale = legacySale($shift, 1000);

    backfillMigration()->up();
    backfillMigration()->up();

    expect(SalePayment::where('sale_id', $sale->id)->count())->toBe(1);
});

it('sets cash_total on closed shifts and leaves open ones alone', function () {
    $branch = Branch::factory()->create();

    $closed = Shift::factory()->create([
        'user_id' => User::factory()->create(['branch_id' => $branch->id])->id,
        'branch_id' => $branch->id,
        'closed_at' => now(), 'sales_total' => 4500, 'sales_count' => 2,
    ]);
    $open = Shift::factory()->create([
        'user_id' => User::factory()->create(['branch_id' => $branch->id])->id,
        'branch_id' => $branch->id, 'closed_at' => null,
    ]);
    DB::table('shifts')->whereIn('id', [$closed->id, $open->id])->update(['cash_total' => null]);

    backfillMigration()->up();

    expect((float) $closed->fresh()->cash_total)->toBe(4500.00)
        ->and($open->fresh()->cash_total)->toBeNull();
});
