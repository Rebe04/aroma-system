<?php

use App\Models\Category;
use App\Models\Perfume;

it('links a perfume to its category and exposes the per-ounce price', function () {
    $category = Category::create(['name' => 'Nicho', 'price_per_oz' => 30]);
    $perfume = Perfume::factory()->create(['category_id' => $category->id]);

    expect($perfume->category->name)->toBe('Nicho')
        ->and((float) $perfume->category->price_per_oz)->toBe(30.00)
        ->and($category->perfumes()->count())->toBe(1);
});

it('hides inactive categories from the active scope', function () {
    Category::create(['name' => 'Diseñador', 'price_per_oz' => 20, 'is_active' => false]);
    expect(Category::active()->count())->toBe(0);
});
