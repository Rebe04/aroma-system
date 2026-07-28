<?php

use App\Enums\CommissionType;
use App\Enums\CompensationType;
use App\Models\CommissionTier;
use App\Models\CompensationProfile;
use App\Support\Earnings;

/**
 * Arma un perfil en memoria, sin tocar la base de datos: si esta funcion
 * llegara a necesitar una conexion, Earnings dejo de ser pura.
 *
 * @param  array<int, array{0: float, 1: float}>  $tiers  pares [tope, premio]
 */
function profile(CompensationType $type, array $attributes = [], array $tiers = []): CompensationProfile
{
    $profile = new CompensationProfile([...['type' => $type], ...$attributes]);

    $profile->setRelation('tiers', collect($tiers)->map(fn (array $tier) => new CommissionTier([
        'threshold_amount' => $tier[0],
        'reward_value' => $tier[1],
    ])));

    return $profile;
}

it('pays a pure commission on the whole sales total', function () {
    $result = Earnings::for(profile(CompensationType::Commission, ['commission_rate' => 3]), 15000000);

    expect($result['base_salary'])->toBe(0.0)
        ->and($result['commission_total'])->toBe(450000.0)
        ->and($result['total'])->toBe(450000.0)
        ->and($result['breakdown'])->toHaveCount(1)
        ->and($result['breakdown'][0]['concepto'])->toBe('Comisión sobre ventas')
        ->and($result['breakdown'][0]['detalle'])->toBe('3,00% sobre $15.000.000');
});

it('pays nothing on a pure commission with no sales', function () {
    $result = Earnings::for(profile(CompensationType::Commission, ['commission_rate' => 3]), 0);

    expect($result['commission_total'])->toBe(0.0)
        ->and($result['total'])->toBe(0.0);
});

it('pays a percent tier only on the excess above the threshold', function () {
    $result = Earnings::for(
        profile(
            CompensationType::Fixed,
            ['base_salary' => 1400000, 'tier_type' => CommissionType::Percent],
            [[10000000, 5]],
        ),
        12000000,
    );

    // 5% sobre los 2.000.000 que pasan del tope, no sobre los 12.000.000.
    expect($result['base_salary'])->toBe(1400000.0)
        ->and($result['commission_total'])->toBe(100000.0)
        ->and($result['total'])->toBe(1500000.0)
        ->and($result['breakdown'])->toHaveCount(2)
        ->and($result['breakdown'][1]['concepto'])->toBe('Comisión sobre el excedente')
        ->and($result['breakdown'][1]['detalle'])->toBe('5,00% sobre $2.000.000');
});

it('emits no commission line when a percent tier was not reached', function () {
    $result = Earnings::for(
        profile(
            CompensationType::Fixed,
            ['base_salary' => 1400000, 'tier_type' => CommissionType::Percent],
            [[10000000, 5]],
        ),
        8000000,
    );

    // Una linea de $0 sugiere un error de calculo donde en realidad no se
    // alcanzo el tope: mejor no dibujarla.
    expect($result['commission_total'])->toBe(0.0)
        ->and($result['total'])->toBe(1400000.0)
        ->and($result['breakdown'])->toHaveCount(1);
});

it('stacks every fixed tier the seller reached', function () {
    $result = Earnings::for(
        profile(
            CompensationType::Fixed,
            ['base_salary' => 1400000, 'tier_type' => CommissionType::Fixed],
            [[10000000, 100000], [15000000, 150000]],
        ),
        15000000,
    );

    // Los topes fijos son acumulables: quien llega al segundo cobra tambien
    // el primero. Este es el requisito literal del usuario.
    expect($result['commission_total'])->toBe(250000.0)
        ->and($result['total'])->toBe(1650000.0)
        ->and($result['breakdown'])->toHaveCount(3)
        ->and($result['breakdown'][1]['detalle'])->toBe('Ventas ≥ $10.000.000')
        ->and($result['breakdown'][2]['detalle'])->toBe('Ventas ≥ $15.000.000');
});

it('pays only the fixed tiers actually reached', function () {
    $result = Earnings::for(
        profile(
            CompensationType::Fixed,
            ['base_salary' => 1400000, 'tier_type' => CommissionType::Fixed],
            [[10000000, 100000], [15000000, 150000]],
        ),
        12000000,
    );

    expect($result['commission_total'])->toBe(100000.0)
        ->and($result['breakdown'])->toHaveCount(2);
});

it('applies fixed tiers in ascending order however they were written', function () {
    $result = Earnings::for(
        profile(
            CompensationType::Fixed,
            ['base_salary' => 1400000, 'tier_type' => CommissionType::Fixed],
            [[15000000, 150000], [10000000, 100000]],
        ),
        15000000,
    );

    expect($result['commission_total'])->toBe(250000.0)
        ->and($result['breakdown'][1]['detalle'])->toBe('Ventas ≥ $10.000.000')
        ->and($result['breakdown'][2]['detalle'])->toBe('Ventas ≥ $15.000.000');
});

it('pays only the base salary when there are no tiers', function () {
    $result = Earnings::for(
        profile(CompensationType::Fixed, ['base_salary' => 1400000, 'tier_type' => null]),
        20000000,
    );

    expect($result['commission_total'])->toBe(0.0)
        ->and($result['total'])->toBe(1400000.0)
        ->and($result['breakdown'])->toHaveCount(1);
});

it('keeps the breakdown adding up to the total', function () {
    $result = Earnings::for(
        profile(
            CompensationType::Fixed,
            ['base_salary' => 1400000, 'tier_type' => CommissionType::Fixed],
            [[10000000, 100000], [15000000, 150000]],
        ),
        15000000,
    );

    // Invariante que el desprendible y la pantalla de detalle dan por hecho:
    // renderizan las lineas tal cual y no recalculan nada.
    $sum = array_sum(array_column($result['breakdown'], 'monto'));

    expect(round($sum, 2))->toBe($result['total']);
});
