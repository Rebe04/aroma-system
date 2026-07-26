<?php

use App\Models\Branch;
use App\Models\Category;
use App\Models\InventoryItem;
use App\Models\Perfume;
use Database\Seeders\DemoSeeder;

it('seeds branches, perfumes and stock', function () {
    $this->seed(DemoSeeder::class);

    expect(Branch::count())->toBeGreaterThanOrEqual(3)
        ->and(Perfume::count())->toBeGreaterThanOrEqual(5)
        ->and(InventoryItem::count())->toBeGreaterThan(0);
});

it('seeds exactly the two expected categories and no orphan category', function () {
    $this->seed(DemoSeeder::class);

    expect(Category::count())->toBe(2)
        ->and(Category::pluck('name')->sort()->values()->all())->toBe(['Diseñador', 'Nicho']);
});
