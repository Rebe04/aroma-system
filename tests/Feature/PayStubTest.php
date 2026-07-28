<?php

use App\Enums\Role;
use App\Models\PayrollPayment;
use App\Models\Setting;
use App\Models\User;
use App\Support\Branding;

afterEach(function (): void {
    (new ReflectionProperty(Setting::class, 'memo'))->setValue(null, null);
});

beforeEach(function (): void {
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->seller = User::factory()->create(['role' => Role::Vendedor]);
    $this->payment = PayrollPayment::factory()->create(['user_id' => $this->seller->id]);
});

it('serves the stub as a pdf', function () {
    $response = $this->actingAs($this->admin)->get(route('payroll-payments.stub', $this->payment));

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf');
});

it('names the file after the folio', function () {
    $this->actingAs($this->admin)->get(route('payroll-payments.stub', $this->payment))
        ->assertHeader('content-disposition', "inline; filename=desprendible-{$this->payment->folio()}.pdf");
});

it('lets a seller download their own stub', function () {
    $this->actingAs($this->seller)->get(route('payroll-payments.stub', $this->payment))->assertOk();
});

it('forbids a seller from downloading someone else stub', function () {
    $other = User::factory()->create(['role' => Role::Vendedor]);

    $this->actingAs($other)->get(route('payroll-payments.stub', $this->payment))->assertForbidden();
});

it('still serves a voided stub', function () {
    // El papel viejo ya circulo: hay que poder mostrar que quedo sin efecto.
    $voided = PayrollPayment::factory()->voided('Monto equivocado')->create(['user_id' => $this->seller->id]);

    $this->actingAs($this->admin)->get(route('payroll-payments.stub', $voided))->assertOk();
});

it('renders the frozen breakdown and not a fresh calculation', function () {
    $payment = PayrollPayment::factory()->create([
        'user_id' => $this->seller->id,
        'breakdown' => [['concepto' => 'Concepto congelado', 'detalle' => 'De marzo', 'monto' => 123456.0]],
        'calculated_amount' => 123456,
        'paid_amount' => 123456,
    ]);

    // Se comprueba sobre la vista, no sobre el binario del PDF: extraer
    // texto de un PDF en una prueba es fragil y no aporta nada.
    $html = view('pdf.pay-stub', [
        'payment' => $payment->load('user', 'paidBy'),
        'branding' => Branding::current(),
        'cycleLabel' => 'Marzo 2026',
    ])->render();

    expect($html)->toContain('Concepto congelado')
        ->and($html)->toContain('De marzo');
});
