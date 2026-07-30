<?php

use App\Actions\CloseShift;
use App\Actions\RegisterSale;
use App\Models\PaymentMethod;
use App\Models\Setting;
use App\Models\Shift;

afterEach(function (): void {
    (new ReflectionProperty(Setting::class, 'memo'))->setValue(null, null);
});

it('expects only the cash portion in the drawer', function () {
    $f = saleFixture();
    $cash = PaymentMethod::where('name', 'Efectivo')->value('id');
    $transfer = PaymentMethod::where('name', 'Transferencia')->value('id');

    // Subtotal 40: 25 en efectivo, 15 por transferencia.
    app(RegisterSale::class)->handle($f['user'], [
        ['container_id' => $f['free']->id, 'perfume_id' => $f['perfumeD']->id, 'ounces' => 2, 'pheromone_drops' => 0],
    ], [], [
        ['payment_method_id' => $cash, 'amount' => 25],
        ['payment_method_id' => $transfer, 'amount' => 15],
    ]);

    $shift = Shift::where('user_id', $f['user']->id)->firstOrFail();
    // Fondo 1000 + 25 en efectivo = 1025 esperado. Contar 1025 cuadra.
    $closed = app(CloseShift::class)->handle($f['user'], $shift, 1025, null);

    expect((float) $closed->sales_total)->toBe(40.00)
        ->and((float) $closed->cash_total)->toBe(25.00)
        ->and((float) $closed->difference)->toBe(0.00);
});

it('counts a cash surcharge as money in the drawer', function () {
    $f = saleFixture();
    $cashWithFee = PaymentMethod::factory()->cash()->fixed(5)->create(['name' => 'Efectivo con recargo']);

    app(RegisterSale::class)->handle($f['user'], [
        ['container_id' => $f['free']->id, 'perfume_id' => $f['perfumeD']->id, 'ounces' => 2, 'pheromone_drops' => 0],
    ], [], [
        ['payment_method_id' => $cashWithFee->id, 'amount' => 40],
    ]);

    $shift = Shift::where('user_id', $f['user']->id)->firstOrFail();
    $closed = app(CloseShift::class)->handle($f['user'], $shift, 1045, null);

    expect((float) $closed->cash_total)->toBe(45.00)
        ->and((float) $closed->difference)->toBe(0.00);
});

it('does not change an old arqueo when a method stops counting as cash', function () {
    $f = saleFixture();
    $cash = PaymentMethod::where('name', 'Efectivo')->first();

    app(RegisterSale::class)->handle($f['user'], [
        ['container_id' => $f['free']->id, 'perfume_id' => $f['perfumeD']->id, 'ounces' => 2, 'pheromone_drops' => 0],
    ], [], cashPayment(40));

    $shift = Shift::where('user_id', $f['user']->id)->firstOrFail();
    $closed = app(CloseShift::class)->handle($f['user'], $shift, 1040, null);

    $cash->update(['counts_as_cash' => false]);

    expect((float) $closed->fresh()->cash_total)->toBe(40.00);
});

it('breaks the shift down by payment method in POS order', function () {
    $f = saleFixture();
    $cash = PaymentMethod::where('name', 'Efectivo')->value('id');
    $card = PaymentMethod::where('name', 'Datáfono')->value('id');

    app(RegisterSale::class)->handle($f['user'], [
        ['container_id' => $f['free']->id, 'perfume_id' => $f['perfumeD']->id, 'ounces' => 2, 'pheromone_drops' => 0],
    ], [], [
        ['payment_method_id' => $cash, 'amount' => 20],
        ['payment_method_id' => $card, 'amount' => 20, 'reference' => '001'],
    ]);

    $breakdown = Shift::where('user_id', $f['user']->id)->firstOrFail()->paymentBreakdown();

    expect($breakdown)->toBe([
        ['name' => 'Efectivo', 'counts_as_cash' => true, 'amount' => 20.0, 'surcharge' => 0.0, 'total' => 20.0],
        ['name' => 'Datáfono', 'counts_as_cash' => false, 'amount' => 20.0, 'surcharge' => 0.6, 'total' => 20.6],
    ]);
});

it('returns an empty breakdown for a shift with no sales', function () {
    $f = saleFixture();

    expect(Shift::where('user_id', $f['user']->id)->firstOrFail()->paymentBreakdown())->toBe([]);
});
