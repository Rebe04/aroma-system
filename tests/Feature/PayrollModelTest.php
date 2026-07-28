<?php

use App\Enums\CommissionType;
use App\Enums\CompensationType;
use App\Models\CommissionTier;
use App\Models\CompensationProfile;
use App\Models\PayrollPayment;
use App\Models\User;

it('pads the folio to six digits', function () {
    $payment = PayrollPayment::factory()->create();

    expect($payment->folio())->toBe('DP-'.str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT))
        ->and($payment->folio())->toHaveLength(9);
});

it('derives the difference between paid and calculated', function () {
    $discounted = PayrollPayment::factory()->create([
        'calculated_amount' => 1650000,
        'paid_amount' => 1600000,
    ]);

    $bonus = PayrollPayment::factory()->create([
        'calculated_amount' => 1000000,
        'paid_amount' => 1050000,
    ]);

    expect($discounted->difference())->toBe(-50000.0)
        ->and($bonus->difference())->toBe(50000.0);
});

it('keeps voided payments out of the live scope but not out of the table', function () {
    $live = PayrollPayment::factory()->create();
    $voided = PayrollPayment::factory()->voided()->create();

    expect(PayrollPayment::live()->pluck('id')->all())->toBe([$live->id])
        ->and(PayrollPayment::count())->toBe(2)
        ->and($voided->isVoided())->toBeTrue()
        ->and($live->isVoided())->toBeFalse();
});

it('returns tiers ordered by threshold no matter the insertion order', function () {
    $profile = CompensationProfile::factory()->fixed()->create();

    CommissionTier::factory()->for($profile, 'profile')->create(['threshold_amount' => 15000000]);
    CommissionTier::factory()->for($profile, 'profile')->create(['threshold_amount' => 10000000]);

    expect($profile->tiers()->pluck('threshold_amount')->map(fn ($v) => (float) $v)->all())
        ->toBe([10000000.0, 15000000.0]);
});

it('links a seller to a single profile and drops its tiers with it', function () {
    $seller = User::factory()->create();
    $profile = CompensationProfile::factory()->fixed()->for($seller)->create();
    CommissionTier::factory()->for($profile, 'profile')->create();

    expect($seller->fresh()->compensationProfile->id)->toBe($profile->id);

    $profile->delete();

    expect(CommissionTier::count())->toBe(0);
});

it('casts the frozen breakdown back into an array', function () {
    $payment = PayrollPayment::factory()->create([
        'breakdown' => [['concepto' => 'Salario base', 'detalle' => null, 'monto' => 1400000.0]],
    ]);

    expect($payment->fresh()->breakdown)->toBe([
        ['concepto' => 'Salario base', 'detalle' => null, 'monto' => 1400000.0],
    ]);
});

it('casts the enums on both models', function () {
    $profile = CompensationProfile::factory()->fixed()->create(['tier_type' => CommissionType::Fixed]);
    $payment = PayrollPayment::factory()->create(['compensation_type' => CompensationType::Commission]);

    expect($profile->fresh()->type)->toBe(CompensationType::Fixed)
        ->and($profile->fresh()->tier_type)->toBe(CommissionType::Fixed)
        ->and($payment->fresh()->compensation_type)->toBe(CompensationType::Commission);
});
