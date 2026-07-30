<?php

use App\Enums\Role;
use App\Models\CompensationProfile;
use App\Models\PayrollPayment;
use App\Models\User;
use App\Support\Arrears;

beforeEach(function (): void {
    // Con hoy = 5 de agosto, el ultimo ciclo cerrado es julio y el piso de
    // doce meses cae en agosto de 2025.
    $this->travelTo('2026-08-05 15:00:00');
});

/**
 * Un vendedor con esquema escrito en el ciclo indicado y rastro de trabajo
 * desde $trailFrom —o desde ese mismo ciclo— hasta julio, el ultimo cerrado.
 *
 * El rastro pesa tanto como la fecha del perfil: Arrears solo reclama meses
 * en que el vendedor vendio o abrio caja.
 */
function sellerConfiguredSince(string $cycle, ?string $trailFrom = null): User
{
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    $profile = CompensationProfile::factory()->commission()->for($seller)->create();
    $profile->forceFill(['created_at' => "{$cycle}-01 12:00:00"])->save();

    workedIn($seller, $trailFrom ?? $cycle);
    workedIn($seller, '2026-07');

    return $seller;
}

it('lists closed cycles with no live payment, newest first', function () {
    $seller = sellerConfiguredSince('2026-05');
    PayrollPayment::factory()->create(['user_id' => $seller->id, 'cycle' => '2026-06']);

    expect(Arrears::forSeller($seller))->toBe(['2026-07', '2026-05']);
});

it('reaches one cycle back from the day the scheme was written, and no further', function () {
    // Rastro desde marzo, esquema escrito el 1 de agosto: se le debe julio
    // —el mes que tenias en la mano al configurarlo— y nada anterior.
    $seller = sellerConfiguredSince('2026-08', '2026-03');

    expect(Arrears::forSeller($seller))->toBe(['2026-07']);
});

it('owes nothing to a seller with no scheme', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);

    // Con rastro sembrado, la lista vacia solo la puede producir la falta de
    // esquema. Sin el, la prueba tambien pasaria por el guardian de "sin
    // rastro" y dejaria de aislar lo que dice su nombre.
    workedIn($seller, '2026-07');

    expect(Arrears::forSeller($seller))->toBe([]);
});

it('counts a voided payment as still owed', function () {
    $seller = sellerConfiguredSince('2026-07');
    PayrollPayment::factory()->voided()->create(['user_id' => $seller->id, 'cycle' => '2026-07']);

    expect(Arrears::forSeller($seller))->toBe(['2026-07']);
});

it('never counts the cycle in progress', function () {
    $seller = sellerConfiguredSince('2026-05');

    // Agosto esta corriendo: todavia no se debe.
    expect(Arrears::forSeller($seller))->not->toContain('2026-08');
});

it('stops twelve cycles back', function () {
    $seller = sellerConfiguredSince('2024-01');

    expect(Arrears::forSeller($seller))
        ->toHaveCount(12)
        ->toContain('2025-08')
        ->not->toContain('2025-07');
});

it('answers the same for many sellers as for one', function () {
    $ana = sellerConfiguredSince('2026-05');
    $beto = sellerConfiguredSince('2026-06');
    PayrollPayment::factory()->create(['user_id' => $ana->id, 'cycle' => '2026-06']);

    $many = Arrears::forSellers(
        User::where('role', Role::Vendedor)->with('compensationProfile')->get()
    );

    expect($many->get($ana->id))->toBe(Arrears::forSeller($ana))
        ->and($many->get($beto->id))->toBe(Arrears::forSeller($beto));
});

it('ignores cycles from before the seller ever worked', function () {
    // Configurado desde enero, pero su primera venta fue en junio.
    $seller = sellerConfiguredSince('2026-01', '2026-06');

    expect(Arrears::forSeller($seller))->toBe(['2026-07', '2026-06']);
});

it('still owes a month with no work inside the window', function () {
    // Junio de vacaciones: cero ventas, cero turnos, y el sueldo se paga.
    $seller = sellerConfiguredSince('2026-04');

    expect(Arrears::forSeller($seller))->toBe(['2026-07', '2026-06', '2026-05', '2026-04']);
});

it('stops an inactive seller at their last month of work', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor, 'is_active' => false]);
    $profile = CompensationProfile::factory()->commission()->for($seller)->create();
    $profile->forceFill(['created_at' => '2026-04-01 12:00:00'])->save();

    workedIn($seller, '2026-04');
    workedIn($seller, '2026-05');

    // Con la baja sellada y ningun regreso: es la forma normal de irse, y no
    // deja hueco porque no hay entre que y que.
    $seller->forceFill(['deactivated_at' => '2026-05-20 15:00:00'])->save();

    // Se fue en mayo: junio y julio ya no son suyos.
    expect(Arrears::forSeller($seller))->toBe(['2026-05', '2026-04']);
});

it('keeps owing an active seller past their last month of work', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    $profile = CompensationProfile::factory()->commission()->for($seller)->create();
    $profile->forceFill(['created_at' => '2026-04-01 12:00:00'])->save();

    workedIn($seller, '2026-04');
    workedIn($seller, '2026-05');

    // Sigue contratado: junio y julio de incapacidad se le deben igual.
    expect(Arrears::forSeller($seller))->toBe(['2026-07', '2026-06', '2026-05', '2026-04']);
});

it('reads the scheme date in Bogota time, not UTC', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    $profile = CompensationProfile::factory()->commission()->for($seller)->create();
    // 2 a.m. UTC del 1 de agosto son las 9 p.m. del 31 de julio en Bogota:
    // el esquema se escribio en julio, asi que rige desde junio.
    $profile->forceFill(['created_at' => '2026-08-01 02:00:00'])->save();

    workedIn($seller, '2026-03');
    workedIn($seller, '2026-07');

    expect(Arrears::forSeller($seller))->toBe(['2026-07', '2026-06']);
});

it('skips the cycles a seller spent away from the shop', function () {
    $seller = sellerConfiguredSince('2026-01');

    // Se fue el 20 de febrero y volvio el 10 de junio: marzo, abril y mayo no
    // los trabajo ni un dia. Febrero y junio si, en parte, y se le reclaman.
    $seller->forceFill([
        'deactivated_at' => '2026-02-20 15:00:00',
        'reactivated_at' => '2026-06-10 15:00:00',
    ])->save();

    expect(Arrears::forSeller($seller))->toBe(['2026-07', '2026-06', '2026-02', '2026-01']);
});

it('carves no hole when the switch was flipped and returned the same month', function () {
    $seller = sellerConfiguredSince('2026-05');

    // Un desliz de cinco minutos: sin esto, un piso puesto en el mes del
    // regreso le borraria la mora entera y nadie se enteraria.
    $seller->forceFill([
        'deactivated_at' => '2026-06-10 09:00:00',
        'reactivated_at' => '2026-06-10 09:05:00',
    ])->save();

    expect(Arrears::forSeller($seller))->toBe(['2026-07', '2026-06', '2026-05']);
});

it('carves no hole when the seller left and returned in consecutive months', function () {
    $seller = sellerConfiguredSince('2026-04');

    // Ultimo dia de mayo afuera, primero de junio adentro: no hay un solo mes
    // completo sin trabajar, asi que no falta ninguno.
    $seller->forceFill([
        'deactivated_at' => '2026-05-31 15:00:00',
        'reactivated_at' => '2026-06-01 15:00:00',
    ])->save();

    expect(Arrears::forSeller($seller))->toBe(['2026-07', '2026-06', '2026-05', '2026-04']);
});

it('ignores a return older than the departure, because that seller is out again', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor, 'is_active' => false]);
    $profile = CompensationProfile::factory()->commission()->for($seller)->create();
    $profile->forceFill(['created_at' => '2026-01-01 12:00:00'])->save();

    workedIn($seller, '2026-01');
    workedIn($seller, '2026-05');

    // Volvio en febrero de una primera salida y se fue otra vez en junio. Las
    // dos fechas se sobreescriben, asi que el hueco viejo ya no consta; quien
    // lo detiene es el techo, en su ultimo mes trabajado.
    $seller->forceFill([
        'reactivated_at' => '2026-02-10 15:00:00',
        'deactivated_at' => '2026-06-15 15:00:00',
    ])->save();

    expect(Arrears::forSeller($seller))->toBe(['2026-05', '2026-04', '2026-03', '2026-02', '2026-01']);
});

it('reads the absence dates in Bogota time, not UTC', function () {
    $seller = sellerConfiguredSince('2026-01');

    // 2 a.m. UTC del 1 de marzo son las 9 p.m. del 28 de febrero en Bogota:
    // se fue en febrero, asi que el hueco arranca en marzo. Leyendolo en UTC
    // arrancaria en abril y marzo volveria a la mora.
    $seller->forceFill([
        'deactivated_at' => '2026-03-01 02:00:00',
        'reactivated_at' => '2026-06-10 15:00:00',
    ])->save();

    expect(Arrears::forSeller($seller))->toBe(['2026-07', '2026-06', '2026-02', '2026-01']);
});

it('owes nothing to a seller who never worked', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->commission()->for($seller)->create();

    expect(Arrears::forSeller($seller))->toBe([]);
});
