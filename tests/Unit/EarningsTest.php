<?php

use App\Enums\CommissionType;
use App\Enums\CompensationType;
use App\Models\CommissionTier;
use App\Models\CompensationProfile;
use App\Support\CycleSales;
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

/** Azucar para no repetir new CycleSales(...) en cada prueba. */
function sales(float $total, int $units = 0, float $commission = 0): CycleSales
{
    return new CycleSales($total, $units, $commission);
}

it('pays a pure commission on the whole sales total', function () {
    $result = Earnings::for(profile(CompensationType::Commission, ['commission_rate' => 3]), sales(15000000));

    expect($result['base_salary'])->toBe(0.0)
        ->and($result['commission_total'])->toBe(450000.0)
        ->and($result['total'])->toBe(450000.0)
        ->and($result['breakdown'])->toHaveCount(1)
        ->and($result['breakdown'][0]['concepto'])->toBe('Comisión sobre ventas')
        ->and($result['breakdown'][0]['detalle'])->toBe('3,00% sobre $15.000.000');
});

it('pays nothing on a pure commission with no sales', function () {
    $result = Earnings::for(profile(CompensationType::Commission, ['commission_rate' => 3]), sales(0));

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
        sales(12000000),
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
        sales(8000000),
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
        sales(15000000),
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
        sales(12000000),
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
        sales(15000000),
    );

    expect($result['commission_total'])->toBe(250000.0)
        ->and($result['breakdown'][1]['detalle'])->toBe('Ventas ≥ $10.000.000')
        ->and($result['breakdown'][2]['detalle'])->toBe('Ventas ≥ $15.000.000');
});

it('pays only the base salary when there are no tiers', function () {
    $result = Earnings::for(
        profile(CompensationType::Fixed, ['base_salary' => 1400000, 'tier_type' => null]),
        sales(20000000),
    );

    expect($result['commission_total'])->toBe(0.0)
        ->and($result['total'])->toBe(1400000.0)
        ->and($result['breakdown'])->toHaveCount(1);
});

it('keeps the breakdown adding up to the total', function () {
    // Salario base + producto + tope porcentual: la unica forma donde
    // conviven las tres lineas del desglose a la vez. Mismos numeros que
    // 'pays the product commission on top of the percent tier', mas abajo.
    $result = Earnings::for(
        profile(
            CompensationType::Fixed,
            ['base_salary' => 1000000, 'tier_type' => CommissionType::Percent],
            [[15000000, 5]],
        ),
        sales(16200000, 1, 20000),
    );

    // Invariante que el desprendible y la pantalla de detalle dan por hecho:
    // renderizan las lineas tal cual y no recalculan nada.
    $sum = array_sum(array_column($result['breakdown'], 'monto'));

    expect(round($sum, 2))->toBe($result['total']);
});

// ---------------------------------------------------------------------
// Los tres ejemplos que fijan la regla de la comision por producto.
// ---------------------------------------------------------------------

// Uno: salario fijo con topes fijos acumulables. Vendio $16.000.000 en
// decantados y un producto de $200.000 que comisiona $20.000. El frasco
// entra al total que mide los topes, asi que ayuda a pararlos.
it('adds the product commission and lets the product help reach fixed tiers', function () {
    $result = Earnings::for(
        profile(
            CompensationType::Fixed,
            ['base_salary' => 1000000, 'tier_type' => CommissionType::Fixed],
            [[10000000, 100000], [15000000, 150000]],
        ),
        sales(16200000, 1, 20000),
    );

    expect($result['base_salary'])->toBe(1000000.0)
        ->and($result['commission_total'])->toBe(270000.0)
        ->and($result['total'])->toBe(1270000.0)
        ->and($result['breakdown'])->toHaveCount(4)
        ->and($result['breakdown'][1]['concepto'])->toBe('Comisión por productos')
        ->and($result['breakdown'][1]['detalle'])->toBe('1 unidad')
        ->and($result['breakdown'][1]['monto'])->toBe(20000.0)
        ->and($result['breakdown'][2]['concepto'])->toBe('Tope alcanzado')
        ->and($result['breakdown'][3]['detalle'])->toBe('Ventas ≥ $15.000.000');
});

// Dos: salario fijo con tope porcentual. Los $200.000 del frasco estan
// dentro del excedente, asi que ese tramo paga dos veces: los $20.000 por
// unidad y $10.000 mas por el 5%. Es intencional y coherente con el tope
// fijo, donde el producto tambien ayuda a alcanzarlo y ademas paga sus
// unidades.
it('pays the product commission on top of the percent tier', function () {
    $result = Earnings::for(
        profile(
            CompensationType::Fixed,
            ['base_salary' => 1000000, 'tier_type' => CommissionType::Percent],
            [[15000000, 5]],
        ),
        sales(16200000, 1, 20000),
    );

    expect($result['commission_total'])->toBe(80000.0)
        ->and($result['total'])->toBe(1080000.0)
        ->and($result['breakdown'])->toHaveCount(3)
        ->and($result['breakdown'][1]['concepto'])->toBe('Comisión por productos')
        ->and($result['breakdown'][2]['concepto'])->toBe('Comisión sobre el excedente')
        ->and($result['breakdown'][2]['detalle'])->toBe('5,00% sobre $1.200.000')
        ->and($result['breakdown'][2]['monto'])->toBe(60000.0);
});

// Tres: comision pura. Los $20.000 no se pagan, ya van dentro del 10%. El
// producto le sube el volumen sobre el cual comisiona, y eso es todo lo que
// le da.
it('never pays a product commission on pure commission', function () {
    $result = Earnings::for(
        profile(CompensationType::Commission, ['commission_rate' => 10]),
        sales(2200000, 1, 20000),
    );

    expect($result['commission_total'])->toBe(220000.0)
        ->and($result['total'])->toBe(220000.0)
        ->and($result['breakdown'])->toHaveCount(1)
        ->and($result['breakdown'][0]['concepto'])->toBe('Comisión sobre ventas')
        ->and($result['breakdown'][0]['detalle'])->toBe('10,00% sobre $2.200.000');
});

// Una linea de $0 sugiere un error de calculo donde solo faltaron ventas.
// Misma postura que la linea del excedente.
it('emits no product line when the commission is zero', function () {
    $result = Earnings::for(
        profile(CompensationType::Fixed, ['base_salary' => 1200000]),
        sales(3000000, 0, 0),
    );

    expect($result['breakdown'])->toHaveCount(1)
        ->and($result['breakdown'][0]['concepto'])->toBe('Salario base')
        ->and($result['total'])->toBe(1200000.0);
});

it('says "unidades" in the plural and counts them', function () {
    $result = Earnings::for(
        profile(CompensationType::Fixed, ['base_salary' => 1400000]),
        sales(5000000, 12, 84000),
    );

    expect($result['breakdown'][1]['detalle'])->toBe('12 unidades')
        ->and($result['breakdown'][1]['monto'])->toBe(84000.0)
        ->and($result['commission_total'])->toBe(84000.0);
});
