<?php

use App\Models\Sale;
use App\Models\User;

it('counts a late-night sale in the cycle it was made in Bogota', function () {
    $seller = User::factory()->create();

    // 2026-08-01 04:50 UTC son las 11:50 p.m. del 31 de julio en Bogota:
    // esa venta es de julio, y pagarsela en agosto seria un mes tarde.
    Sale::factory()->create([
        'user_id' => $seller->id,
        'subtotal' => 50000,
        'created_at' => '2026-08-01 04:50:00',
    ]);

    expect(Sale::summariesByUser('2026-07')->get($seller->id)?->salesTotal)->toBe(50000.0)
        ->and(Sale::summariesByUser('2026-08')->get($seller->id))->toBeNull();
});

it('leaves out a sale made just after the cycle closed', function () {
    $seller = User::factory()->create();

    // 2026-08-01 05:00 UTC es la medianoche del 1 de agosto en Bogota.
    Sale::factory()->create([
        'user_id' => $seller->id,
        'subtotal' => 50000,
        'created_at' => '2026-08-01 05:00:00',
    ]);

    expect(Sale::summariesByUser('2026-07')->get($seller->id))->toBeNull()
        ->and(Sale::summariesByUser('2026-08')->get($seller->id)?->salesTotal)->toBe(50000.0);
});

it('adds up the sales of each seller separately', function () {
    [$ana, $juan] = User::factory()->count(2)->create();

    Sale::factory()->count(2)->create(['user_id' => $ana->id, 'subtotal' => 30000, 'created_at' => '2026-07-10 15:00:00']);
    Sale::factory()->create(['user_id' => $juan->id, 'subtotal' => 45000, 'created_at' => '2026-07-11 15:00:00']);

    $totals = Sale::summariesByUser('2026-07');

    expect($totals->get($ana->id)?->salesTotal)->toBe(60000.0)
        ->and($totals->get($juan->id)?->salesTotal)->toBe(45000.0);
});

it('narrows to a single seller when asked', function () {
    [$ana, $juan] = User::factory()->count(2)->create();

    Sale::factory()->create(['user_id' => $ana->id, 'subtotal' => 30000, 'created_at' => '2026-07-10 15:00:00']);
    Sale::factory()->create(['user_id' => $juan->id, 'subtotal' => 45000, 'created_at' => '2026-07-10 15:00:00']);

    $totals = Sale::summariesByUser('2026-07', $ana->id);

    expect($totals->get($ana->id)?->salesTotal)->toBe(30000.0)
        ->and($totals->has($juan->id))->toBeFalse();
});

it('commissions the subtotal and not the surcharge', function () {
    $seller = User::factory()->create();

    // El recargo del datafono es un costo del medio de pago, no valor
    // vendido: comisionarlo le pagaria al vendedor por el cobro del banco.
    Sale::factory()->create([
        'user_id' => $seller->id,
        'subtotal' => 100000,
        'surcharge_total' => 3000,
        'total' => 103000,
        'created_at' => '2026-07-10 15:00:00',
    ]);

    expect(Sale::summariesByUser('2026-07')->get($seller->id)?->salesTotal)->toBe(100000.0);
});

it('returns an empty collection for a cycle with no sales', function () {
    expect(Sale::summariesByUser('2026-01'))->toBeEmpty();
});
