<?php

use App\Enums\SurchargeType;
use App\Models\PaymentMethod;

it('seeds the three base payment methods with their flags', function () {
    $methods = PaymentMethod::query()->inPosOrder()->get();

    expect($methods->pluck('name')->all())->toBe(['Efectivo', 'Transferencia', 'Datáfono']);

    $cash = $methods->firstWhere('name', 'Efectivo');
    expect($cash->counts_as_cash)->toBeTrue()
        ->and($cash->collects_reference)->toBeFalse()
        ->and($cash->surcharge_type)->toBeNull();

    $card = $methods->firstWhere('name', 'Datáfono');
    expect($card->counts_as_cash)->toBeFalse()
        ->and($card->collects_reference)->toBeTrue()
        ->and($card->reference_required)->toBeTrue()
        ->and($card->surcharge_type)->toBe(SurchargeType::Percent)
        ->and((float) $card->surcharge_value)->toBe(3.00);
});

it('computes no surcharge when the method has no type', function () {
    expect(PaymentMethod::factory()->create()->surchargeOn(50000))->toBe(0.0);
});

it('computes a percentage surcharge on the amount paid with the method', function () {
    expect(PaymentMethod::factory()->percent(3)->create()->surchargeOn(25000))->toBe(750.0);
});

it('computes a fixed surcharge on the amount paid with the method', function () {
    expect(PaymentMethod::factory()->fixed(2000)->create()->surchargeOn(25000))->toBe(2000.0);
});

it('lists only active methods in POS order, breaking ties by name', function () {
    PaymentMethod::factory()->create(['name' => 'Zelle', 'sort_order' => 9]);
    PaymentMethod::factory()->create(['name' => 'Bono', 'sort_order' => 9]);
    PaymentMethod::factory()->create(['name' => 'Cheque', 'sort_order' => 9, 'is_active' => false]);

    expect(PaymentMethod::query()->active()->inPosOrder()->pluck('name')->all())
        ->toBe(['Efectivo', 'Transferencia', 'Datáfono', 'Bono', 'Zelle']);
});
