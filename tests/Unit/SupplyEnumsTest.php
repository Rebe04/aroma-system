<?php

use App\Enums\OunceSource;
use App\Enums\SupplyType;
use App\Enums\SupplyUnit;

it('exposes supply type values and options', function () {
    expect(SupplyType::Container->value)->toBe('envase')
        ->and(SupplyType::Pheromone->value)->toBe('feromona')
        ->and(SupplyType::Container->label())->toBe('Envase')
        ->and(SupplyType::options())->toContain(['value' => 'alcohol', 'label' => 'Alcohol']);
});

it('exposes supply unit abbreviations', function () {
    expect(SupplyUnit::Milliliter->abbr())->toBe('ml')
        ->and(SupplyUnit::Ounce->abbr())->toBe('oz')
        ->and(SupplyUnit::options())->toHaveCount(6);
});

it('exposes ounce source labels', function () {
    expect(OunceSource::Manual->value)->toBe('manual')
        ->and(OunceSource::Scale->label())->toBe('Gramera');
});
