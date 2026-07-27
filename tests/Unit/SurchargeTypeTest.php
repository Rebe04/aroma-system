<?php

use App\Enums\SurchargeType;

it('charges a percentage of the amount paid with the method', function () {
    expect(SurchargeType::Percent->on(25000, 3))->toBe(750.0);
});

it('rounds a percentage to two decimals', function () {
    // 3% de 1.005 = 0.03015 -> 0.03
    expect(SurchargeType::Percent->on(1.005, 3))->toBe(0.03);
});

it('charges a fixed surcharge regardless of the amount', function () {
    expect(SurchargeType::Fixed->on(25000, 2000))->toBe(2000.0)
        ->and(SurchargeType::Fixed->on(1, 2000))->toBe(2000.0);
});

it('exposes labels and options for the form', function () {
    expect(SurchargeType::Percent->label())->toBe('Porcentual')
        ->and(SurchargeType::options())->toBe([
            ['value' => 'porcentual', 'label' => 'Porcentual'],
            ['value' => 'fijo', 'label' => 'Fijo'],
        ]);
});
