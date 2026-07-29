<?php

use App\Enums\Role;
use App\Models\User;
use App\Support\PayCycle;
use Database\Seeders\PayrollDemoSeeder;

beforeEach(function (): void {
    // El seeder cuenta los ciclos desde hoy. Un reloj congelado a mitad de
    // mes lo deja lejos de los dos bordes: el 1 a las 00:30, el mes en curso
    // no alcanza a tener ventas, y el 31 el recorte a "ahora" no muerde nada.
    $this->travelTo('2026-08-14 15:00:00');

    // El actor de los pagos: si no hay ningun administrador, el seeder crea
    // uno propio, y esta prueba necesita saber con quien entrar.
    $this->admin = User::factory()->admin()->create();
});

/** Las filas de la pantalla de Nomina en el ciclo pedido, indexadas por nombre. */
function payrollRows(string $cycle): array
{
    $props = test()->actingAs(test()->admin)
        ->get(route('payroll.index', ['cycle' => $cycle]))
        ->assertOk()
        ->viewData('page')['props'];

    return collect($props['rows'])->keyBy('name')->all();
}

it('seeds the whole roster with its branches and schemes', function () {
    $this->seed(PayrollDemoSeeder::class);

    expect(User::query()->where('role', Role::Vendedor)->count())->toBe(8);
});

it('produces a seller whose old months fall before their scheme', function () {
    $this->seed(PayrollDemoSeeder::class);

    // Laura vende desde hace cuatro meses y la configuraron este mes: el
    // esquema solo rige desde julio, asi que mayo queda por fuera.
    $rows = payrollRows(PayCycle::shift(PayCycle::current(), -3));

    expect($rows['Laura Cárdenas']['status'])->toBe('sin_esquema')
        ->and($rows['Laura Cárdenas']['sales_total'])->toBeGreaterThan(0)
        // Se avisa, no se prohibe: el boton Pagar sigue vivo.
        ->and($rows['Laura Cárdenas']['can_pay'])->toBeTrue();
});

it('produces an inactive seller with months after their last trail', function () {
    $this->seed(PayrollDemoSeeder::class);

    // Sebastián se fue: su ultima venta fue dos ciclos atras, asi que el
    // ultimo ciclo cerrado ya no es suyo.
    $rows = payrollRows(PayCycle::lastClosed());

    expect($rows['Sebastián Guzmán']['status'])->toBe('sin_actividad')
        ->and($rows['Sebastián Guzmán']['is_active'])->toBeFalse()
        ->and($rows['Sebastián Guzmán']['sales_total'])->toBe(0.0)
        ->and($rows['Sebastián Guzmán']['can_pay'])->toBeTrue();
});

it('can be seeded twice without doubling the payroll', function () {
    $this->seed(PayrollDemoSeeder::class);
    $first = payrollRows(PayCycle::lastClosed());

    $this->seed(PayrollDemoSeeder::class);
    $second = payrollRows(PayCycle::lastClosed());

    expect(User::query()->where('role', Role::Vendedor)->count())->toBe(8)
        ->and(array_map(fn (array $row): float => $row['sales_total'], $second))
        ->toBe(array_map(fn (array $row): float => $row['sales_total'], $first));
});
