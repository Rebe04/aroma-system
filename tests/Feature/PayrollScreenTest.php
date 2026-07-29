<?php

use App\Enums\CommissionType;
use App\Enums\CompensationType;
use App\Enums\Role;
use App\Models\CommissionTier;
use App\Models\CompensationProfile;
use App\Models\PayrollPayment;
use App\Models\Shift;
use App\Models\User;

beforeEach(function (): void {
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->travelTo('2026-08-05 15:00:00');
});

it('opens on the last closed cycle, not the current month', function () {
    // Si hoy es 5 de agosto, lo que hay por pagar es julio.
    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page
            ->component('Payroll/Index')
            ->where('cycle.value', '2026-07')
            ->where('cycle.label', 'Julio 2026')
            ->where('cycle.is_open', false));
});

it('marks the current month as open and offers no payment', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->commission()->for($seller)->create();

    $this->actingAs($this->admin)->get(route('payroll.index', ['cycle' => '2026-08']))
        ->assertInertia(fn ($page) => $page
            ->where('cycle.is_open', true)
            ->where('rows.0.status', 'en_curso'));
});

it('falls back to the last closed cycle for a bogus or future cycle', function () {
    $this->actingAs($this->admin)->get(route('payroll.index', ['cycle' => 'no-es-un-ciclo']))
        ->assertInertia(fn ($page) => $page->where('cycle.value', '2026-07'));

    $this->actingAs($this->admin)->get(route('payroll.index', ['cycle' => '2027-01']))
        ->assertInertia(fn ($page) => $page->where('cycle.value', '2026-07'));
});

it('calculates each seller row with their scheme', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    $profile = CompensationProfile::factory()->fixed(1400000, CommissionType::Fixed)->for($seller)->create();
    CommissionTier::factory()->for($profile, 'profile')->create(['threshold_amount' => 10000000, 'reward_value' => 100000]);
    CommissionTier::factory()->for($profile, 'profile')->create(['threshold_amount' => 15000000, 'reward_value' => 150000]);

    sellerSale($seller, 15000000, '2026-07-15 15:00:00');

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.sales_total', money(15000000))
            ->where('rows.0.calculated', money(1650000))
            ->where('rows.0.status', 'pendiente')
            ->has('rows.0.breakdown', 3));
});

it('shows a seller with no scheme as unconfigured', function () {
    User::factory()->create(['role' => Role::Vendedor]);

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.status', 'sin_configurar')
            ->where('rows.0.calculated', null));
});

it('shows a paid cycle with its folio', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->commission()->for($seller)->create();
    $payment = PayrollPayment::factory()->create(['user_id' => $seller->id, 'cycle' => '2026-07']);

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.status', 'pagado')
            ->where('rows.0.payment.folio', $payment->folio()));
});

it('treats a voided payment as still pending', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->commission()->for($seller)->create();
    workedIn($seller, '2026-07');
    PayrollPayment::factory()->voided()->create(['user_id' => $seller->id, 'cycle' => '2026-07']);

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page->where('rows.0.status', 'pendiente'));
});

it('lists every closed cycle the seller still has unpaid', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    $profile = CompensationProfile::factory()->commission()->for($seller)->create();
    $profile->forceFill(['created_at' => '2026-05-01 12:00:00'])->save();

    workedIn($seller, '2026-05');
    workedIn($seller, '2026-07');

    PayrollPayment::factory()->create(['user_id' => $seller->id, 'cycle' => '2026-06']);

    // Mayo y julio quedaron sin pagar; junio ya se pago.
    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page->where('pendingCycles', [
            ['value' => '2026-07', 'label' => 'Julio 2026'],
            ['value' => '2026-05', 'label' => 'Mayo 2026'],
        ]));
});

it('keeps an inactive seller on the payroll for the month they worked', function () {
    // A alguien que desactivaste el 20 le sigues debiendo el mes.
    $seller = User::factory()->create(['role' => Role::Vendedor, 'is_active' => false]);
    CompensationProfile::factory()->commission()->for($seller)->create();
    workedIn($seller, '2026-07');

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page
            ->has('rows', 1)
            ->where('rows.0.is_active', false)
            ->where('rows.0.status', 'pendiente'));
});

it('leaves deleted sellers out', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->commission()->for($seller)->create();
    $seller->delete();

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page->has('rows', 0));
});

it('forbids a seller', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Vendedor]))
        ->get(route('payroll.index'))->assertForbidden();
});

it('keeps a paid cycle showing the amount it was paid with', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->fixed(1200000, null)->for($seller)->create();

    PayrollPayment::factory()->create([
        'user_id' => $seller->id,
        'cycle' => '2026-07',
        'compensation_type' => CompensationType::Fixed,
        'sales_total' => 7100000,
        'base_salary' => 1200000,
        'commission_total' => 0,
        'calculated_amount' => 1200000,
        'paid_amount' => 1200000,
        'breakdown' => [['concepto' => 'Salario base', 'detalle' => null, 'monto' => 1200000.0]],
    ]);

    // Le suben el sueldo en agosto. Julio ya se pago y el desprendible que
    // recibio dice 1.200.000: la tabla tiene que decir lo mismo.
    $seller->compensationProfile->update(['base_salary' => 1500000]);

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.calculated', money(1200000))
            ->has('rows.0.breakdown', 1));
});

it('keeps a paid cycle showing the scheme it was paid under', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->commission()->for($seller)->create();

    PayrollPayment::factory()->create([
        'user_id' => $seller->id,
        'cycle' => '2026-07',
        'compensation_type' => CompensationType::Commission,
    ]);

    // Lo pasan a salario fijo en agosto: julio se liquido por comision.
    $seller->compensationProfile->update(['type' => CompensationType::Fixed]);

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.scheme', 'Comisión')
            ->where('rows.0.scheme_tone', 'info'));
});

it('shows the calculated amount of a paid cycle, not what was handed over', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->fixed(1300000, null)->for($seller)->create();

    // Se le adelantaron 105.000 a mitad de mes y se descontaron al liquidar.
    PayrollPayment::factory()->create([
        'user_id' => $seller->id,
        'cycle' => '2026-07',
        'calculated_amount' => 1405000,
        'paid_amount' => 1300000,
        'note' => 'Adelanto entregado el 15 en efectivo.',
    ]);

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.calculated', money(1405000))
            ->where('rows.0.payment.paid_amount', money(1300000)));
});

it('takes the sales of a paid cycle from the payment', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->commission()->for($seller)->create();

    PayrollPayment::factory()->create([
        'user_id' => $seller->id,
        'cycle' => '2026-07',
        'sales_total' => 8900000,
    ]);

    // Una venta que aparece despues de liquidar no puede mover el ciclo ya
    // pagado: se cobrara en el siguiente.
    sellerSale($seller, 500000, '2026-07-20 15:00:00');

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page->where('rows.0.sales_total', money(8900000)));
});

it('goes back to recalculating once the payment is voided', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->fixed(1500000, null)->for($seller)->create();

    PayrollPayment::factory()->voided()->create([
        'user_id' => $seller->id,
        'cycle' => '2026-07',
        'calculated_amount' => 1200000,
    ]);

    // Anulado es como si no existiera: vuelve a valer el esquema vigente.
    workedIn($seller, '2026-07');
    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.status', 'pendiente')
            ->where('rows.0.calculated', money(1500000)));
});

it('falls back to the last closed cycle when cycle arrives as an array', function () {
    // Un "?cycle[]=x" desde la URL llega como arreglo: resolveCycle() solo
    // sabe leer una cadena o nulo, y no puede reventar con un 500 por eso.
    $this->actingAs($this->admin)->get('/nomina?cycle[]=x')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('cycle.value', '2026-07'));
});

it('shows a month from before the scheme as out of its reach', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->commission()->for($seller)->create();

    // Vendio en marzo, pero el esquema se escribio hoy, 5 de agosto: marzo
    // nunca estuvo cubierto.
    sellerSale($seller, 900000, '2026-03-15 15:00:00');

    $this->actingAs($this->admin)->get(route('payroll.index', ['cycle' => '2026-03']))
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.status', 'sin_esquema')
            ->where('rows.0.sales_total', money(900000))
            ->where('rows.0.can_pay', true));
});

it('shows a month with no work as without activity', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor, 'is_active' => false]);
    $profile = CompensationProfile::factory()->commission()->for($seller)->create();
    $profile->forceFill(['created_at' => '2026-05-01 12:00:00'])->save();

    // Se fue en mayo: julio ya no es suyo. Pero el boton sigue ahi, porque se
    // avisa y no se prohibe.
    workedIn($seller, '2026-05');

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.status', 'sin_actividad')
            ->where('rows.0.can_pay', true));
});

it('offers no payment on a cycle already paid', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->commission()->for($seller)->create();
    PayrollPayment::factory()->create(['user_id' => $seller->id, 'cycle' => '2026-07']);

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page->where('rows.0.can_pay', false));
});

it('offers no payment on a month still in progress', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->commission()->for($seller)->create();
    workedIn($seller, '2026-07');

    $this->actingAs($this->admin)->get(route('payroll.index', ['cycle' => '2026-08']))
        ->assertInertia(fn ($page) => $page->where('rows.0.can_pay', false));
});

it('offers every cycle the arrears warning can name', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    $profile = CompensationProfile::factory()->commission()->for($seller)->create();
    $profile->forceFill(['created_at' => '2024-01-01 12:00:00'])->save();

    // Rastro desde mucho antes del piso de doce meses: la mora llega hasta
    // agosto de 2025 y el selector tiene que llegar igual de lejos.
    workedIn($seller, '2024-06');
    workedIn($seller, '2026-07');

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page
            ->has('pendingCycles', 12)
            ->where('pendingCycles.11.value', '2025-08')
            ->has('cycleOptions', 13)
            ->where('cycleOptions.0.value', '2026-08')
            ->where('cycleOptions.12.value', '2025-08'));
});

it('opens on a cycle the selector offers, even on a brand new install', function () {
    // Instalacion recien estrenada: el unico rastro del negocio es un turno
    // abierto el 3 de agosto y todavia nadie ha vendido. El selector solo
    // puede ofrecer agosto, asi que abrir en julio dejaria el disparador del
    // <Select> en blanco y las filas sin mes que las nombre.
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    Shift::factory()->for($seller)->create(['opened_at' => '2026-08-03 15:00:00']);

    $props = $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertOk()
        ->viewData('page')['props'];

    expect($props['cycle']['value'])->toBe('2026-08')
        ->and(array_column($props['cycleOptions'], 'value'))
        ->toBe(['2026-08'])
        ->toContain($props['cycle']['value']);
});

it('falls back to the default cycle for a cycle below the floor', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    workedIn($seller, '2026-06');

    // "?cycle=2019-05" escrito a mano: bien formado y pasado, pero el selector
    // no baja de junio. Es el mismo trato que recibe un ciclo mal escrito.
    $props = $this->actingAs($this->admin)->get(route('payroll.index', ['cycle' => '2019-05']))
        ->assertOk()
        ->viewData('page')['props'];

    expect($props['cycle']['value'])->toBe('2026-07')
        ->and(array_column($props['cycleOptions'], 'value'))
        ->toContain($props['cycle']['value']);
});

it('reaches a month that only ever had shifts', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    Shift::factory()->for($seller)->create(['opened_at' => '2026-02-10 15:00:00']);

    // Febrero no tuvo ni una venta, pero alguien abrio la caja: es un mes
    // trabajado y la pantalla tiene que poder abrirlo.
    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page
            ->has('cycleOptions', 7)
            ->where('cycleOptions.6.value', '2026-02'));
});
