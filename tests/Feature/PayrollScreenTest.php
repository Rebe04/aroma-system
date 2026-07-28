<?php

use App\Enums\CommissionType;
use App\Enums\Role;
use App\Models\CommissionTier;
use App\Models\CompensationProfile;
use App\Models\PayrollPayment;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\User;

beforeEach(function (): void {
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->travelTo('2026-08-05 15:00:00');
});

/**
 * Una venta del vendedor en la fecha dada.
 *
 * Fija el turno al mismo vendedor a proposito: SaleFactory crea un
 * Shift::factory() propio y UserFactory nace con rol Vendedor, asi que
 * dejarlo por defecto sembraria un vendedor fantasma que despues aparece
 * en la nomina y corre las filas de sitio.
 */
function sellerSale(User $seller, float $subtotal, string $createdAt): void
{
    Sale::factory()->create([
        'user_id' => $seller->id,
        'shift_id' => Shift::factory()->for($seller),
        'subtotal' => $subtotal,
        'created_at' => $createdAt,
    ]);
}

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
    PayrollPayment::factory()->voided()->create(['user_id' => $seller->id, 'cycle' => '2026-07']);

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page->where('rows.0.status', 'pendiente'));
});

it('lists every closed cycle the seller still has unpaid', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    $profile = CompensationProfile::factory()->commission()->for($seller)->create();
    $profile->forceFill(['created_at' => '2026-05-01 12:00:00'])->save();

    PayrollPayment::factory()->create(['user_id' => $seller->id, 'cycle' => '2026-06']);

    // Mayo y julio quedaron sin pagar; junio ya se pago.
    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page->where('pendingCycles', ['2026-07', '2026-05']));
});

it('keeps an inactive seller on the payroll', function () {
    // A alguien que desactivaste el 20 le sigues debiendo el mes.
    $seller = User::factory()->create(['role' => Role::Vendedor, 'is_active' => false]);
    CompensationProfile::factory()->commission()->for($seller)->create();

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page->has('rows', 1)->where('rows.0.is_active', false));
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
