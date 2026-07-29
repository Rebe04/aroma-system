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

it('owes nothing to a seller who never worked', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->commission()->for($seller)->create();

    expect(Arrears::forSeller($seller))->toBe([]);
});
