<?php

use App\Enums\Role;
use App\Models\PayrollPayment;
use App\Models\User;

beforeEach(function (): void {
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->ana = User::factory()->create(['role' => Role::Vendedor, 'name' => 'Ana']);
    $this->juan = User::factory()->create(['role' => Role::Vendedor, 'name' => 'Juan']);
});

it('shows every payment to a manager', function () {
    PayrollPayment::factory()->create(['user_id' => $this->ana->id]);
    PayrollPayment::factory()->create(['user_id' => $this->juan->id]);

    $this->actingAs($this->admin)->get(route('payroll-payments.index'))
        ->assertInertia(fn ($page) => $page
            ->component('PayrollPayments/Index')
            ->where('isManager', true)
            ->has('payments.data', 2));
});

it('shows a seller only their own payments', function () {
    PayrollPayment::factory()->create(['user_id' => $this->ana->id]);
    PayrollPayment::factory()->create(['user_id' => $this->juan->id]);

    // El alcance lo decide el servidor con el rol, no un filtro que el
    // navegador pueda cambiar: pedir el de otra persona no cambia nada.
    $this->actingAs($this->ana)->get(route('payroll-payments.index', ['seller' => $this->juan->id]))
        ->assertInertia(fn ($page) => $page
            ->where('isManager', false)
            ->has('payments.data', 1)
            ->where('payments.data.0.seller', 'Ana'));
});

it('hides voided payments unless asked for them', function () {
    PayrollPayment::factory()->create(['user_id' => $this->ana->id]);
    PayrollPayment::factory()->voided()->create(['user_id' => $this->ana->id]);

    $this->actingAs($this->admin)->get(route('payroll-payments.index'))
        ->assertInertia(fn ($page) => $page->has('payments.data', 1));

    $this->actingAs($this->admin)->get(route('payroll-payments.index', ['voided' => 1]))
        ->assertInertia(fn ($page) => $page->has('payments.data', 2));
});

it('filters by seller and by cycle range', function () {
    PayrollPayment::factory()->create(['user_id' => $this->ana->id, 'cycle' => '2026-05']);
    PayrollPayment::factory()->create(['user_id' => $this->ana->id, 'cycle' => '2026-07']);
    PayrollPayment::factory()->create(['user_id' => $this->juan->id, 'cycle' => '2026-07']);

    $this->actingAs($this->admin)
        ->get(route('payroll-payments.index', ['seller' => $this->ana->id, 'from' => '2026-06', 'to' => '2026-07']))
        ->assertInertia(fn ($page) => $page
            ->has('payments.data', 1)
            ->where('payments.data.0.cycle', '2026-07'));
});

it('exposes the folio, the difference and the void reason', function () {
    $payment = PayrollPayment::factory()->voided('Monto equivocado')->create([
        'user_id' => $this->ana->id,
        'calculated_amount' => 1650000,
        'paid_amount' => 1600000,
        'note' => 'Adelanto del 15',
    ]);

    $this->actingAs($this->admin)->get(route('payroll-payments.index', ['voided' => 1]))
        ->assertInertia(fn ($page) => $page
            ->where('payments.data.0.folio', $payment->folio())
            ->where('payments.data.0.difference', money(-50000))
            ->where('payments.data.0.note', 'Adelanto del 15')
            ->where('payments.data.0.void_reason', 'Monto equivocado'));
});

it('understands the voided flag however the browser serialises it', function () {
    PayrollPayment::factory()->create(['user_id' => $this->ana->id]);
    PayrollPayment::factory()->voided()->create(['user_id' => $this->ana->id]);

    // Una URL no tiene booleanos. El switch de la pantalla viaja como
    // "false" o "true" cuando el navegador arma la consulta, y la regla
    // boolean de Laravel solo acepta 0 y 1: la peticion entera moria en
    // validacion y volvia con todos los filtros en blanco.
    $this->actingAs($this->admin)->get(route('payroll-payments.index', ['from' => '2026-01', 'voided' => 'false']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('payments.data', 1)
            ->where('filters.from', '2026-01')
            ->where('filters.voided', false));

    $this->actingAs($this->admin)->get(route('payroll-payments.index', ['voided' => 'true']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('payments.data', 2)
            ->where('filters.voided', true));
});

it('rejects an inverted cycle range', function () {
    $this->actingAs($this->admin)
        ->get(route('payroll-payments.index', ['from' => '2026-07', 'to' => '2026-05']))
        ->assertSessionHasErrors('to');
});

it('offers the seller filter only to a manager', function () {
    $this->actingAs($this->admin)->get(route('payroll-payments.index'))
        ->assertInertia(fn ($page) => $page->has('sellers', 2));

    $this->actingAs($this->ana)->get(route('payroll-payments.index'))
        ->assertInertia(fn ($page) => $page->has('sellers', 0));
});
