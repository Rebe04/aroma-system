<?php

use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\Perfume;
use Database\Seeders\DemoSeeder;

it('seeds branches, perfumes and stock', function () {
    $this->seed(DemoSeeder::class);

    expect(Branch::count())->toBeGreaterThanOrEqual(3)
        ->and(Perfume::count())->toBeGreaterThanOrEqual(5)
        ->and(InventoryItem::count())->toBeGreaterThan(0);
});
