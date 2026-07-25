<?php

use App\Models\Setting;

it('reads a default when the key is missing and persists on set', function () {
    expect(Setting::get('pheromone_price_per_drop', '0'))->toBe('0');

    Setting::set('pheromone_price_per_drop', '500');

    expect(Setting::get('pheromone_price_per_drop'))->toBe('500')
        ->and(Setting::where('key', 'pheromone_price_per_drop')->count())->toBe(1);
});

it('overwrites an existing key without duplicating the row', function () {
    Setting::set('alcohol_supply_id', '3');
    Setting::set('alcohol_supply_id', '4');
    expect(Setting::get('alcohol_supply_id'))->toBe('4')
        ->and(Setting::where('key', 'alcohol_supply_id')->count())->toBe(1);
});
