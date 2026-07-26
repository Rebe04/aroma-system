<?php

// tests/Feature/SaleModelTest.php
use App\Enums\OunceSource;
use App\Models\Sale;
use App\Models\SaleItem;

it('assigns a uuid ticket number and sums its items', function () {
    $sale = Sale::factory()->create(['total' => 0]);
    SaleItem::factory()->for($sale)->create(['line_total' => 1500]);

    expect($sale->uuid)->not->toBeNull()
        ->and($sale->items()->sum('line_total'))->toEqual(1500);
});

it('casts the ounce source to its enum', function () {
    $item = SaleItem::factory()->create(['ounce_source' => 'manual']);
    expect($item->ounce_source)->toBe(OunceSource::Manual);
});
