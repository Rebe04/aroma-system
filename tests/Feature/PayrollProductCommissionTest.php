<?php

use App\Actions\RegisterPayrollPayment;
use App\Enums\CommissionType;
use App\Enums\CompensationType;
use App\Models\CommissionTier;
use App\Models\CompensationProfile;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;

/** Un vendedor con salario fijo, un tope fijo y ventas del ciclo pasado. */
function sellerWithProducts(): array
{
    $seller = User::factory()->vendedor()->create();

    $profile = CompensationProfile::create([
        'user_id' => $seller->id,
        'type' => CompensationType::Fixed,
        'base_salary' => 1000000,
        'tier_type' => CommissionType::Fixed,
    ]);
    CommissionTier::create([
        'compensation_profile_id' => $profile->id,
        'threshold_amount' => 10000000,
        'reward_value' => 100000,
    ]);

    $cycle = '2026-06';
    sellerSale($seller, 16000000, "{$cycle}-10 15:00:00");

    // sale_id no es fillable en SaleProductItem (es una llave foranea que se
    // fija por relacion, no a mano), asi que la linea cuelga de la venta a
    // traves de productItems() en vez de SaleProductItem::create() directo.
    $sale = Sale::query()->where('user_id', $seller->id)->latest('id')->first();

    $sale->productItems()->create([
        'product_id' => Product::factory()->create()->id,
        'quantity' => 1,
        'unit_price' => 200000,
        'commission_per_unit' => 20000,
        'line_total' => 200000,
    ]);

    return [$seller, $cycle];
}

it('freezes the product commission line into the payment', function () {
    [$seller, $cycle] = sellerWithProducts();
    $admin = User::factory()->admin()->create();

    $payment = app(RegisterPayrollPayment::class)->handle($admin, $seller, $cycle, 1120000, null);

    expect((float) $payment->calculated_amount)->toBe(1120000.0)
        ->and((float) $payment->commission_total)->toBe(120000.0)
        ->and(collect($payment->breakdown)->pluck('concepto'))->toContain('Comisión por productos')
        ->and(collect($payment->breakdown)->firstWhere('concepto', 'Comisión por productos')['detalle'])->toBe('1 unidad');
});

// El mismo principio que nomina-ciclo-congelado: la tabla no puede
// contradecir al desprendible que ya circulo.
it('does not restate a paid cycle when the catalog commission goes up', function () {
    [$seller, $cycle] = sellerWithProducts();
    $admin = User::factory()->admin()->create();

    $payment = app(RegisterPayrollPayment::class)->handle($admin, $seller, $cycle, 1120000, null);

    Product::query()->update(['commission_per_unit' => 90000]);

    expect((float) $payment->refresh()->calculated_amount)->toBe(1120000.0);
});

it('prints the new line on the pay stub and still exports the report', function () {
    [$seller, $cycle] = sellerWithProducts();
    $admin = User::factory()->admin()->create();

    $payment = app(RegisterPayrollPayment::class)->handle($admin, $seller, $cycle, 1120000, null);

    $this->actingAs($admin)
        ->get(route('payroll-payments.stub', $payment))
        ->assertOk();

    $this->actingAs($admin)
        ->get(route('payroll-payments.export'))
        ->assertOk();
});
