<?php

use App\Enums\Role;
use App\Models\PayrollPayment;
use App\Models\User;

beforeEach(function (): void {
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->seller = User::factory()->create(['role' => Role::Vendedor]);
    $this->payment = PayrollPayment::factory()->create(['user_id' => $this->seller->id, 'cycle' => '2026-07']);
});

it('voids a payment with its author, date and reason', function () {
    $this->actingAs($this->admin)
        ->patch(route('payroll-payments.void', $this->payment), [
            'void_reason' => 'Le pagué de más por error',
        ])->assertRedirect();

    $payment = $this->payment->fresh();

    expect($payment->isVoided())->toBeTrue()
        ->and($payment->voided_by_id)->toBe($this->admin->id)
        ->and($payment->void_reason)->toBe('Le pagué de más por error')
        ->and($payment->voided_at)->not->toBeNull();
});

it('keeps the voided row in the table', function () {
    // El papel viejo ya circulo: hay que poder mostrar que quedo sin efecto,
    // no hacerlo desaparecer.
    $this->actingAs($this->admin)
        ->patch(route('payroll-payments.void', $this->payment), ['void_reason' => 'Error']);

    expect(PayrollPayment::count())->toBe(1)
        ->and(PayrollPayment::live()->count())->toBe(0);
});

it('demands a reason', function () {
    $this->actingAs($this->admin)
        ->patch(route('payroll-payments.void', $this->payment), ['void_reason' => ''])
        ->assertSessionHasErrors('void_reason');

    expect($this->payment->fresh()->isVoided())->toBeFalse();
});

it('refuses to void an already voided payment', function () {
    $voided = PayrollPayment::factory()->voided()->create(['user_id' => $this->seller->id]);

    $this->actingAs($this->admin)
        ->patch(route('payroll-payments.void', $voided), ['void_reason' => 'Otra vez'])
        ->assertSessionHasErrors('void_reason');
});

it('forbids a seller from voiding their own payment', function () {
    $this->actingAs($this->seller)
        ->patch(route('payroll-payments.void', $this->payment), ['void_reason' => 'No me alcanzó'])
        ->assertForbidden();
});
