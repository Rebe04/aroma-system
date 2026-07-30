<?php

use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductInventoryItem;
use App\Models\ProductInventoryLog;
use App\Models\ProductType;
use App\Models\Sale;
use App\Models\SaleProductItem;
use Illuminate\Database\QueryException;

it('relates a product to its type and its stock', function () {
    $type = ProductType::factory()->create(['name' => 'Original']);
    $product = Product::factory()->for($type)->create(['name' => 'Sauvage 100ml']);
    $branch = Branch::factory()->create();

    ProductInventoryItem::factory()->create([
        'branch_id' => $branch->id,
        'product_id' => $product->id,
        'quantity' => 7,
    ]);

    expect($product->productType->name)->toBe('Original')
        ->and($type->products)->toHaveCount(1)
        ->and($product->inventoryItems->first()->quantity)->toBe(7);
});

it('keeps product quantities as signed integers', function () {
    $item = ProductInventoryItem::factory()->create(['quantity' => -3]);

    expect($item->refresh()->quantity)->toBe(-3);
});

it('refuses two stock rows for the same product in the same branch', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create();

    ProductInventoryItem::factory()->create(['branch_id' => $branch->id, 'product_id' => $product->id]);

    expect(fn () => ProductInventoryItem::factory()->create(['branch_id' => $branch->id, 'product_id' => $product->id]))
        ->toThrow(QueryException::class);
});

it('refuses two products with the same sku', function () {
    Product::factory()->create(['sku' => 'ORI-001']);

    expect(fn () => Product::factory()->create(['sku' => 'ORI-001']))->toThrow(QueryException::class);
});

it('lets many products carry no sku at all', function () {
    Product::factory()->create(['sku' => null]);
    Product::factory()->create(['sku' => null]);

    expect(Product::whereNull('sku')->count())->toBe(2);
});

it('keeps the product when its type is deleted', function () {
    $type = ProductType::factory()->create();
    $product = Product::factory()->for($type)->create();

    $type->forceDelete();

    expect($product->refresh()->product_type_id)->toBeNull();
});

// La comision se congela en la linea: subirla en el catalogo despues de
// vender no puede reescribir lo que la nomina reclama de ese mes.
it('freezes price and commission on the sale line', function () {
    $product = Product::factory()->create(['price' => 200000, 'commission_per_unit' => 20000]);
    $sale = Sale::factory()->create();

    $line = SaleProductItem::factory()->for($sale)->for($product)->create([
        'quantity' => 2,
        'unit_price' => 200000,
        'commission_per_unit' => 20000,
        'line_total' => 400000,
    ]);

    $product->update(['price' => 250000, 'commission_per_unit' => 25000]);

    expect((float) $line->refresh()->unit_price)->toBe(200000.0)
        ->and((float) $line->commission_per_unit)->toBe(20000.0)
        ->and($sale->productItems)->toHaveCount(1);
});

it('writes an immutable movement against a stock row', function () {
    $item = ProductInventoryItem::factory()->create(['quantity' => 5]);

    ProductInventoryLog::create([
        'product_inventory_item_id' => $item->id,
        'user_id' => null,
        'quantity_before' => 5,
        'quantity_after' => 2,
        'note' => 'Venta de prueba',
    ]);

    expect($item->logs)->toHaveCount(1)
        ->and($item->logs->first()->quantity_after)->toBe(2);
});
