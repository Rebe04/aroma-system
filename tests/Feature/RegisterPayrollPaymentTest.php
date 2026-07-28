<?php

use App\Enums\CommissionType;
use App\Enums\CompensationType;
use App\Enums\Role;
use App\Models\CommissionTier;
use App\Models\CompensationProfile;
use App\Models\PayrollPayment;
use App\Models\Sale;
use App\Models\User;

beforeEach(function (): void {
    $this->travelTo('2026-08-05 15:00:00');
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->seller = User::factory()->create(['role' => Role::Vendedor]);
});

/** Salario fijo de 1.400.000 con topes acumulables de 10M/100k y 15M/150k. */
function fixedScheme(User $seller): CompensationProfile
{
    $profile = CompensationProfile::factory()
        ->fixed(1400000, CommissionType::Fixed)->for($seller)->create();

    CommissionTier::factory()->for($profile, 'profile')->create(['threshold_amount' => 10000000, 'reward_value' => 100000]);
    CommissionTier::factory()->for($profile, 'profile')->create(['threshold_amount' => 15000000, 'reward_value' => 150000]);

    return $profile;
}

it('freezes the calculation when the payment is registered', function () {
    fixedScheme($this->seller);
    Sale::factory()->create(['user_id' => $this->seller->id, 'subtotal' => 15000000, 'created_at' => '2026-07-15 15:00:00']);

    $this->actingAs($this->admin)
        ->post(route('payroll-payments.store', $this->seller), [
            'cycle' => '2026-07',
            'paid_amount' => '1650000',
        ])->assertRedirect();

    $payment = PayrollPayment::sole();

    expect($payment->compensation_type)->toBe(CompensationType::Fixed)
        ->and((float) $payment->sales_total)->toBe(15000000.0)
        ->and((float) $payment->base_salary)->toBe(1400000.0)
        ->and((float) $payment->commission_total)->toBe(250000.0)
        ->and((float) $payment->calculated_amount)->toBe(1650000.0)
        ->and((float) $payment->paid_amount)->toBe(1650000.0)
        ->and($payment->breakdown)->toHaveCount(3)
        ->and($payment->paid_by_id)->toBe($this->admin->id)
        ->and($payment->paid_at)->not->toBeNull();
});

it('ignores the amount the browser claims and recomputes it', function () {
    fixedScheme($this->seller);
    Sale::factory()->create(['user_id' => $this->seller->id, 'subtotal' => 15000000, 'created_at' => '2026-07-15 15:00:00']);

    $this->actingAs($this->admin)
        ->post(route('payroll-payments.store', $this->seller), [
            'cycle' => '2026-07',
            'calculated_amount' => '99999999',
            'paid_amount' => '1650000',
        ])->assertRedirect();

    expect((float) PayrollPayment::sole()->calculated_amount)->toBe(1650000.0);
});

it('refuses to liquidate a cycle that has not closed', function () {
    CompensationProfile::factory()->commission()->for($this->seller)->create();

    $this->actingAs($this->admin)
        ->post(route('payroll-payments.store', $this->seller), [
            'cycle' => '2026-08',
            'paid_amount' => '100000',
        ])->assertSessionHasErrors('cycle');

    expect(PayrollPayment::count())->toBe(0);
});

it('demands a justification when the amount differs', function () {
    fixedScheme($this->seller);
    Sale::factory()->create(['user_id' => $this->seller->id, 'subtotal' => 15000000, 'created_at' => '2026-07-15 15:00:00']);

    $this->actingAs($this->admin)
        ->post(route('payroll-payments.store', $this->seller), [
            'cycle' => '2026-07',
            'paid_amount' => '1600000',
        ])->assertSessionHasErrors('note');

    expect(PayrollPayment::count())->toBe(0);
});

it('records the adjustment in both directions with its justification', function () {
    fixedScheme($this->seller);
    Sale::factory()->create(['user_id' => $this->seller->id, 'subtotal' => 15000000, 'created_at' => '2026-07-15 15:00:00']);

    $this->actingAs($this->admin)
        ->post(route('payroll-payments.store', $this->seller), [
            'cycle' => '2026-07',
            'paid_amount' => '1600000',
            'note' => 'Descuento por loción personal',
        ])->assertRedirect();

    $payment = PayrollPayment::sole();

    expect($payment->difference())->toBe(-50000.0)
        ->and($payment->note)->toBe('Descuento por loción personal');
});

it('accepts a payment equal to the calculation with no justification', function () {
    CompensationProfile::factory()->commission(3)->for($this->seller)->create();
    Sale::factory()->create(['user_id' => $this->seller->id, 'subtotal' => 10000000, 'created_at' => '2026-07-15 15:00:00']);

    $this->actingAs($this->admin)
        ->post(route('payroll-payments.store', $this->seller), [
            'cycle' => '2026-07',
            'paid_amount' => '300000',
        ])->assertRedirect();

    expect((float) PayrollPayment::sole()->paid_amount)->toBe(300000.0);
});

it('allows only one live payment per cycle', function () {
    CompensationProfile::factory()->commission()->for($this->seller)->create();
    PayrollPayment::factory()->create(['user_id' => $this->seller->id, 'cycle' => '2026-07']);

    $this->actingAs($this->admin)
        ->post(route('payroll-payments.store', $this->seller), [
            'cycle' => '2026-07',
            'paid_amount' => '0',
        ])->assertSessionHasErrors('cycle');

    expect(PayrollPayment::count())->toBe(1);
});

it('lets a voided cycle be paid again', function () {
    CompensationProfile::factory()->commission()->for($this->seller)->create();
    PayrollPayment::factory()->voided()->create(['user_id' => $this->seller->id, 'cycle' => '2026-07']);

    $this->actingAs($this->admin)
        ->post(route('payroll-payments.store', $this->seller), [
            'cycle' => '2026-07',
            'paid_amount' => '0',
        ])->assertRedirect();

    expect(PayrollPayment::live()->count())->toBe(1)
        ->and(PayrollPayment::count())->toBe(2);
});

it('refuses to pay a seller with no scheme', function () {
    $this->actingAs($this->admin)
        ->post(route('payroll-payments.store', $this->seller), [
            'cycle' => '2026-07',
            'paid_amount' => '100000',
        ])->assertSessionHasErrors('cycle');
});

it('does not change an old payment when the scheme changes later', function () {
    $profile = fixedScheme($this->seller);
    Sale::factory()->create(['user_id' => $this->seller->id, 'subtotal' => 15000000, 'created_at' => '2026-07-15 15:00:00']);

    $this->actingAs($this->admin)
        ->post(route('payroll-payments.store', $this->seller), ['cycle' => '2026-07', 'paid_amount' => '1650000']);

    $profile->update(['base_salary' => 3000000]);
    $profile->tiers()->delete();

    expect((float) PayrollPayment::sole()->calculated_amount)->toBe(1650000.0)
        ->and(PayrollPayment::sole()->breakdown)->toHaveCount(3);
});

it('forbids a seller from paying themselves', function () {
    CompensationProfile::factory()->commission()->for($this->seller)->create();

    $this->actingAs($this->seller)
        ->post(route('payroll-payments.store', $this->seller), [
            'cycle' => '2026-07',
            'paid_amount' => '100000',
        ])->assertForbidden();
});
