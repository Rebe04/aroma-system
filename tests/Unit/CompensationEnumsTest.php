<?php

use App\Enums\CommissionType;
use App\Enums\CompensationType;

it('labels every compensation type', function () {
    expect(CompensationType::Commission->label())->toBe('Comisión')
        ->and(CompensationType::Fixed->label())->toBe('Salario fijo');
});

it('shapes compensation types for a select', function () {
    expect(CompensationType::options())->toBe([
        ['value' => 'comision', 'label' => 'Comisión'],
        ['value' => 'salario_fijo', 'label' => 'Salario fijo'],
    ]);
});

it('labels every commission type', function () {
    expect(CommissionType::Percent->label())->toBe('Porcentual')
        ->and(CommissionType::Fixed->label())->toBe('Fijo');
});

it('shapes commission types for a select', function () {
    expect(CommissionType::options())->toBe([
        ['value' => 'porcentual', 'label' => 'Porcentual'],
        ['value' => 'fijo', 'label' => 'Fijo'],
    ]);
});
