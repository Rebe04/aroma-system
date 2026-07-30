<?php

use App\Actions\RegisterSale;
use App\Models\Product;
use App\Models\ProductInventoryItem;
use App\Models\ProductInventoryLog;
use App\Models\Setting;
use App\Models\SupplyInventoryItem;
use Illuminate\Validation\ValidationException;

afterEach(function (): void {
    (new ReflectionProperty(Setting::class, 'memo'))->setValue(null, null);
});

/** Un producto con stock en la sucursal del fixture. */
function stockedProduct(int $branchId, float $price, float $commission = 0, int $quantity = 10): Product
{
    $product = Product::factory()->create(['price' => $price, 'commission_per_unit' => $commission]);
    ProductInventoryItem::factory()->create(['branch_id' => $branchId, 'product_id' => $product->id, 'quantity' => $quantity]);

    return $product;
}

it('prices a product line as quantity times the server price', function () {
    $f = saleFixture();
    $product = stockedProduct($f['branch']->id, 200000);

    $result = app(RegisterSale::class)->handle($f['user'], [], [
        ['product_id' => $product->id, 'quantity' => 3],
    ], cashPayment(600000));

    $sale = $result['sale'];

    expect((float) $sale->subtotal)->toBe(600000.0)
        ->and($sale->productItems)->toHaveCount(1)
        ->and((float) $sale->productItems[0]->line_total)->toBe(600000.0)
        ->and($sale->productItems[0]->quantity)->toBe(3);
});

it('freezes the unit price and the commission on the line', function () {
    $f = saleFixture();
    $product = stockedProduct($f['branch']->id, 200000, 20000);

    $result = app(RegisterSale::class)->handle($f['user'], [], [
        ['product_id' => $product->id, 'quantity' => 1],
    ], cashPayment(200000));

    $product->update(['price' => 300000, 'commission_per_unit' => 30000]);

    $line = $result['sale']->productItems[0];

    expect((float) $line->refresh()->unit_price)->toBe(200000.0)
        ->and((float) $line->commission_per_unit)->toBe(20000.0);
});

it('deducts units from the shift branch and writes one movement per product', function () {
    $f = saleFixture();
    $one = stockedProduct($f['branch']->id, 100000, 0, 10);
    $two = stockedProduct($f['branch']->id, 50000, 0, 4);

    $result = app(RegisterSale::class)->handle($f['user'], [], [
        ['product_id' => $one->id, 'quantity' => 2],
        ['product_id' => $two->id, 'quantity' => 1],
    ], cashPayment(250000));

    $itemOne = ProductInventoryItem::where('product_id', $one->id)->first();
    $itemTwo = ProductInventoryItem::where('product_id', $two->id)->first();

    expect($itemOne->quantity)->toBe(8)
        ->and($itemTwo->quantity)->toBe(3)
        ->and(ProductInventoryLog::count())->toBe(2)
        ->and(ProductInventoryLog::where('product_inventory_item_id', $itemOne->id)->value('note'))
        ->toBe("Venta {$result['sale']->uuid}");
});

it('collapses the same product on two lines into a single deduction', function () {
    $f = saleFixture();
    $product = stockedProduct($f['branch']->id, 100000, 0, 10);

    app(RegisterSale::class)->handle($f['user'], [], [
        ['product_id' => $product->id, 'quantity' => 2],
        ['product_id' => $product->id, 'quantity' => 3],
    ], cashPayment(500000));

    $item = ProductInventoryItem::where('product_id', $product->id)->first();

    expect($item->quantity)->toBe(5)
        ->and($item->logs)->toHaveCount(1);
});

it('never blocks: it leaves the stock negative and reports the shortage', function () {
    $f = saleFixture();
    $product = stockedProduct($f['branch']->id, 100000, 0, 1);

    $result = app(RegisterSale::class)->handle($f['user'], [], [
        ['product_id' => $product->id, 'quantity' => 4],
    ], cashPayment(400000));

    expect(ProductInventoryItem::where('product_id', $product->id)->value('quantity'))->toBe(-3)
        ->and($result['shortages'])->toContain($product->name);
});

// Un producto terminado se vende entero: no consume envase, ni alcohol, ni
// feromonas.
it('touches no container, alcohol or pheromone on a products only sale', function () {
    $f = saleFixture();
    $product = stockedProduct($f['branch']->id, 100000);

    app(RegisterSale::class)->handle($f['user'], [], [
        ['product_id' => $product->id, 'quantity' => 1],
    ], cashPayment(100000));

    expect(SupplyInventoryItem::where('supply_id', $f['alcohol']->id)->value('quantity'))->toBe('5.000')
        ->and(SupplyInventoryItem::where('supply_id', $f['pheromone']->id)->value('quantity'))->toBe('100.000')
        ->and(SupplyInventoryItem::where('supply_id', $f['free']->id)->value('quantity'))->toBe('10.000');
});

it('adds both halves of a mixed cart into the subtotal', function () {
    $f = saleFixture();
    $product = stockedProduct($f['branch']->id, 200000);

    // 2 oz x $20/oz + envase gratis = 40, mas 1 producto de 200.000.
    $result = app(RegisterSale::class)->handle($f['user'], [
        ['container_id' => $f['free']->id, 'perfume_id' => $f['perfumeD']->id, 'ounces' => 2, 'pheromone_drops' => 0],
    ], [
        ['product_id' => $product->id, 'quantity' => 1],
    ], cashPayment(200040));

    expect((float) $result['sale']->subtotal)->toBe(200040.0)
        ->and($result['sale']->items)->toHaveCount(1)
        ->and($result['sale']->productItems)->toHaveCount(1);
});

it('rejects a sale with no line at all', function () {
    $f = saleFixture();

    expect(fn () => app(RegisterSale::class)->handle($f['user'], [], [], cashPayment(0)))
        ->toThrow(ValidationException::class);
});
