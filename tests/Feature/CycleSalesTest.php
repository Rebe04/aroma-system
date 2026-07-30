<?php

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleProductItem;
use App\Models\User;
use App\Support\CycleSales;

/** Una venta del vendedor con una linea de producto congelada. */
function productSale(User $seller, float $subtotal, string $createdAt, int $quantity, float $unitPrice, float $commissionPerUnit): void
{
    sellerSale($seller, $subtotal, $createdAt);

    SaleProductItem::factory()->create([
        'sale_id' => Sale::query()->where('user_id', $seller->id)->latest('id')->value('id'),
        'product_id' => Product::factory()->create()->id,
        'quantity' => $quantity,
        'unit_price' => $unitPrice,
        'commission_per_unit' => $commissionPerUnit,
        'line_total' => round($quantity * $unitPrice, 2),
    ]);
}

it('gives an empty summary its own identity', function () {
    $empty = CycleSales::empty();

    expect($empty->salesTotal)->toBe(0.0)
        ->and($empty->commissionedUnits)->toBe(0)
        ->and($empty->productCommission)->toBe(0.0);
});

it('adds up sales, commissioned units and product commission per seller', function () {
    $seller = User::factory()->vendedor()->create();

    productSale($seller, 2200000, '2026-07-10 15:00:00', 3, 200000, 20000);
    productSale($seller, 500000, '2026-07-20 15:00:00', 2, 150000, 10000);

    $summary = Sale::summariesByUser('2026-07')->get($seller->id);

    expect($summary->salesTotal)->toBe(2700000.0)
        ->and($summary->commissionedUnits)->toBe(5)
        ->and($summary->productCommission)->toBe(80000.0);
});

// El desprendible dice "12 unidades -> $84.000". Si contara las unidades que
// no comisionan, los dos numeros se contradirian.
it('counts only the units whose frozen commission is above zero', function () {
    $seller = User::factory()->vendedor()->create();

    productSale($seller, 1000000, '2026-07-10 15:00:00', 4, 200000, 0);
    productSale($seller, 400000, '2026-07-11 15:00:00', 2, 200000, 20000);

    $summary = Sale::summariesByUser('2026-07')->get($seller->id);

    expect($summary->commissionedUnits)->toBe(2)
        ->and($summary->productCommission)->toBe(40000.0);
});

it('ignores sales from another cycle', function () {
    $seller = User::factory()->vendedor()->create();

    productSale($seller, 1000000, '2026-06-28 15:00:00', 1, 200000, 20000);
    productSale($seller, 2000000, '2026-07-02 15:00:00', 2, 200000, 20000);

    expect(Sale::summariesByUser('2026-07')->get($seller->id)->productCommission)->toBe(40000.0)
        ->and(Sale::summariesByUser('2026-06')->get($seller->id)->productCommission)->toBe(20000.0);
});

it('returns a summary with zero product figures for a seller who sold no products', function () {
    $seller = User::factory()->vendedor()->create();
    sellerSale($seller, 900000, '2026-07-15 15:00:00');

    $summary = Sale::summariesByUser('2026-07')->get($seller->id);

    expect($summary->salesTotal)->toBe(900000.0)
        ->and($summary->commissionedUnits)->toBe(0)
        ->and($summary->productCommission)->toBe(0.0);
});

it('leaves a seller with no sales out of the map', function () {
    $seller = User::factory()->vendedor()->create();

    expect(Sale::summariesByUser('2026-07')->get($seller->id))->toBeNull();
});

it('narrows to one seller when asked', function () {
    $ana = User::factory()->vendedor()->create();
    $beto = User::factory()->vendedor()->create();

    productSale($ana, 1000000, '2026-07-10 15:00:00', 1, 200000, 20000);
    productSale($beto, 2000000, '2026-07-10 15:00:00', 1, 200000, 20000);

    $only = Sale::summariesByUser('2026-07', $ana->id);

    expect($only)->toHaveCount(1)
        ->and($only->get($ana->id)->salesTotal)->toBe(1000000.0);
});

// El mismo defecto que nomina-ciclo-congelado vino a cerrar: si la nomina
// preguntara el commission_per_unit de hoy, subirlo reescribiria lo que se
// reclama de un mes ya trabajado.
it('does not restate a past cycle when the catalog commission goes up', function () {
    $seller = User::factory()->vendedor()->create();
    productSale($seller, 2000000, '2026-07-10 15:00:00', 2, 200000, 20000);

    $before = Sale::summariesByUser('2026-07')->get($seller->id)->productCommission;

    Product::query()->update(['commission_per_unit' => 50000]);

    expect(Sale::summariesByUser('2026-07')->get($seller->id)->productCommission)->toBe($before)
        ->and($before)->toBe(40000.0);
});
