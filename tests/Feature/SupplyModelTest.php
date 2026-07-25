<?php

use App\Enums\SupplyType;
use App\Enums\SupplyUnit;
use App\Models\Supply;

it('casts type and unit to enums', function () {
    $supply = Supply::factory()->container()->create();
    expect($supply->type)->toBe(SupplyType::Container)
        ->and($supply->unit)->toBe(SupplyUnit::Unit);
});

it('filters supplies by type with the ofType scope', function () {
    Supply::factory()->container()->create();
    Supply::factory()->alcohol()->create();
    expect(Supply::ofType(SupplyType::Alcohol)->count())->toBe(1);
});
