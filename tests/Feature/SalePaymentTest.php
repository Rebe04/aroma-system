<?php

use App\Actions\RegisterSale;
use App\Models\Category;
use App\Models\PaymentMethod;
use App\Models\Perfume;
use App\Models\Sale;
use App\Models\Setting;
use Illuminate\Validation\ValidationException;

afterEach(function (): void {
    (new ReflectionProperty(Setting::class, 'memo'))->setValue(null, null);
});

/** Una linea de 2 oz del extracto de $20/oz en el envase gratis: subtotal 40. */
function fortyPesoLine(array $f): array
{
    return [['container_id' => $f['free']->id, 'perfume_id' => $f['perfumeD']->id, 'ounces' => 2, 'pheromone_drops' => 0]];
}

it('records a single cash payment and leaves the total equal to the subtotal', function () {
    $f = saleFixture();

    $sale = app(RegisterSale::class)->handle($f['user'], fortyPesoLine($f), [], cashPayment(40))['sale'];

    expect((float) $sale->subtotal)->toBe(40.00)
        ->and((float) $sale->surcharge_total)->toBe(0.00)
        ->and((float) $sale->total)->toBe(40.00)
        ->and($sale->payments)->toHaveCount(1)
        ->and((float) $sale->payments[0]->amount)->toBe(40.00)
        ->and($sale->payments[0]->surcharge_type)->toBeNull();
});

it('charges a percentage surcharge only on the portion paid with that method', function () {
    $f = saleFixture();
    $cash = PaymentMethod::where('name', 'Efectivo')->value('id');
    $card = PaymentMethod::factory()->percent(3)->create(['name' => 'Datáfono Bancolombia']);

    // 40 de subtotal, dividido 25 en efectivo y 15 con tarjeta al 3%.
    // Recargo = 3% de 15 = 0.45. Total = 40.45.
    $sale = app(RegisterSale::class)->handle($f['user'], fortyPesoLine($f), [], [
        ['payment_method_id' => $cash, 'amount' => 25],
        ['payment_method_id' => $card->id, 'amount' => 15],
    ])['sale'];

    expect((float) $sale->subtotal)->toBe(40.00)
        ->and((float) $sale->surcharge_total)->toBe(0.45)
        ->and((float) $sale->total)->toBe(40.45);

    $cardPayment = $sale->payments->firstWhere('payment_method_id', $card->id);
    expect((float) $cardPayment->surcharge_amount)->toBe(0.45)
        ->and($cardPayment->surcharge_type->value)->toBe('porcentual')
        ->and((float) $cardPayment->surcharge_value)->toBe(3.00);
});

it('charges a fixed surcharge once per payment line, not once per sale', function () {
    $f = saleFixture();
    $card = PaymentMethod::factory()->fixed(2)->create(['name' => 'Tarjeta']);

    // Dos tarjetas distintas: dos transacciones, dos recargos fijos.
    $sale = app(RegisterSale::class)->handle($f['user'], fortyPesoLine($f), [], [
        ['payment_method_id' => $card->id, 'amount' => 20],
        ['payment_method_id' => $card->id, 'amount' => 20],
    ])['sale'];

    expect($sale->payments)->toHaveCount(2)
        ->and((float) $sale->surcharge_total)->toBe(4.00)
        ->and((float) $sale->total)->toBe(44.00);
});

it('rejects the whole sale, leaving no trace, when the payments do not add up to the subtotal', function () {
    $f = saleFixture();
    $before = (float) $f['perfumeD']->inventoryItems()->first()?->quantity_oz;

    expect(fn () => app(RegisterSale::class)->handle($f['user'], fortyPesoLine($f), [], cashPayment(39)))
        ->toThrow(ValidationException::class);

    expect(Sale::count())->toBe(0);
    // La transaccion revierte tambien el descuento de stock.
    expect((float) $f['perfumeD']->inventoryItems()->first()->quantity_oz)->toBe($before);
});

it('includes the server-computed subtotal in the payments mismatch message', function () {
    // Sin la cifra en el mensaje, un desajuste de un centavo (p. ej. por un
    // redondeo de medio centavo que el cliente resolvio distinto que el
    // servidor) deja al cajero sin forma de saber que monto exacto espera
    // el servidor.
    $f = saleFixture();

    try {
        app(RegisterSale::class)->handle($f['user'], fortyPesoLine($f), [], cashPayment(39));
        $this->fail('Se esperaba una ValidationException por el desajuste de pagos.');
    } catch (ValidationException $e) {
        expect($e->errors()['payments'][0])
            ->toBe('El total de los pagos no coincide con el de la venta ($40.00). Vuelve a abrir el cobro.');
    }
});

it('rejects a payment missing a reference the method requires', function () {
    $f = saleFixture();
    $card = PaymentMethod::factory()->withReference()->create(['name' => 'Datáfono Davivienda']);

    expect(fn () => app(RegisterSale::class)->handle($f['user'], fortyPesoLine($f), [], [
        ['payment_method_id' => $card->id, 'amount' => 40],
    ]))->toThrow(ValidationException::class);

    expect(Sale::count())->toBe(0);
});

it('stores the reference for a method that collects one and discards it for a method that does not', function () {
    $f = saleFixture();
    $cash = PaymentMethod::where('name', 'Efectivo')->value('id');
    $card = PaymentMethod::factory()->withReference()->create(['name' => 'Datáfono BBVA']);

    $sale = app(RegisterSale::class)->handle($f['user'], fortyPesoLine($f), [], [
        ['payment_method_id' => $cash, 'amount' => 20, 'reference' => '  0099  '],
        ['payment_method_id' => $card->id, 'amount' => 20, 'reference' => ' 004512 '],
    ])['sale'];

    expect($sale->payments->firstWhere('payment_method_id', $cash)->reference)->toBeNull()
        ->and($sale->payments->firstWhere('payment_method_id', $card->id)->reference)->toBe('004512');
});

it('does not restate an old sale when the surcharge rate changes afterwards', function () {
    $f = saleFixture();
    $card = PaymentMethod::factory()->percent(3)->create(['name' => 'Datáfono Falabella']);

    $sale = app(RegisterSale::class)->handle($f['user'], fortyPesoLine($f), [], [
        ['payment_method_id' => $card->id, 'amount' => 40],
    ])['sale'];

    $card->update(['surcharge_value' => 10]);

    $sale->refresh()->load('payments');
    expect((float) $sale->total)->toBe(41.20)
        ->and((float) $sale->payments[0]->surcharge_value)->toBe(3.00)
        ->and((float) $sale->payments[0]->surcharge_amount)->toBe(1.20);
});

it('rejects a payment referencing a payment method that does not exist', function () {
    // Solo alcanzable desde un llamador directo (DemoSeeder, pruebas):
    // StoreSaleRequest ya exige que el medio exista y este activo antes de
    // llegar aqui. Sin el guardia en resolvePayments(), un id que no
    // resuelve a nada produce un error fatal en vez de este
    // ValidationException limpio.
    $f = saleFixture();

    expect(fn () => app(RegisterSale::class)->handle($f['user'], fortyPesoLine($f), [], [
        ['payment_method_id' => 999999, 'amount' => 40],
    ]))->toThrow(ValidationException::class);

    expect(Sale::count())->toBe(0);
});

it('rejects an empty payments array even when the subtotal is zero', function () {
    // Un contenedor gratis y una categoria a $0/oz dan un subtotal de 0, lo
    // que vaciaria el chequeo de suma (0 == 0) si no hubiera un rechazo
    // explicito para el arreglo vacio. El argumento obligatorio de handle()
    // existe justamente para impedir una venta sin pagos; un arreglo vacio
    // es el mismo silencio con otra forma.
    $f = saleFixture();
    $category = Category::create(['name' => 'Gratis', 'price_per_oz' => 0]);
    $perfume = Perfume::factory()->create(['category_id' => $category->id]);
    $line = [['container_id' => $f['free']->id, 'perfume_id' => $perfume->id, 'ounces' => 1, 'pheromone_drops' => 0]];

    expect(fn () => app(RegisterSale::class)->handle($f['user'], $line, [], []))
        ->toThrow(ValidationException::class);

    expect(Sale::count())->toBe(0);
});
