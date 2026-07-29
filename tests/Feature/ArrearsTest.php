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
 * Un vendedor con esquema creado en el ciclo indicado.
 *
 * La fecha del perfil importa: Arrears no cobra meses anteriores a que el
 * vendedor tuviera esquema, porque antes de eso no habia nada que pagarle.
 */
function sellerConfiguredSince(string $cycle): User
{
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    $profile = CompensationProfile::factory()->commission()->for($seller)->create();
    $profile->forceFill(['created_at' => "{$cycle}-01 12:00:00"])->save();

    return $seller;
}

it('lists closed cycles with no live payment, newest first', function () {
    $seller = sellerConfiguredSince('2026-05');
    PayrollPayment::factory()->create(['user_id' => $seller->id, 'cycle' => '2026-06']);

    expect(Arrears::forSeller($seller))->toBe(['2026-07', '2026-05']);
});

it('ignores cycles from before the scheme existed', function () {
    $seller = sellerConfiguredSince('2026-07');

    expect(Arrears::forSeller($seller))->toBe(['2026-07']);
});

it('owes nothing to a seller with no scheme', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);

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
