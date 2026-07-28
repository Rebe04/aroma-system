<?php

use App\Enums\Role;
use App\Models\CompensationProfile;
use App\Models\PayrollPayment;
use App\Models\User;

it('lets only managers configure compensation schemes', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $superadmin = User::factory()->create(['role' => Role::Superadmin]);
    $seller = User::factory()->create(['role' => Role::Vendedor]);

    expect($admin->can('viewAny', CompensationProfile::class))->toBeTrue()
        ->and($superadmin->can('update', CompensationProfile::class))->toBeTrue()
        ->and($seller->can('viewAny', CompensationProfile::class))->toBeFalse()
        ->and($seller->can('update', CompensationProfile::class))->toBeFalse();
});

it('lets everyone open the payment history', function () {
    // El alcance lo acota el controlador por rol, no la politica: un
    // vendedor entra pero solo ve los suyos.
    $seller = User::factory()->create(['role' => Role::Vendedor]);

    expect($seller->can('viewAny', PayrollPayment::class))->toBeTrue();
});

it('lets a seller see only their own payment', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    $other = User::factory()->create(['role' => Role::Vendedor]);
    $admin = User::factory()->create(['role' => Role::Admin]);

    $payment = PayrollPayment::factory()->create(['user_id' => $seller->id]);

    expect($seller->can('view', $payment))->toBeTrue()
        ->and($other->can('view', $payment))->toBeFalse()
        ->and($admin->can('view', $payment))->toBeTrue();
});

it('lets only managers pay, void and export', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    $payment = PayrollPayment::factory()->create(['user_id' => $seller->id]);

    expect($admin->can('create', PayrollPayment::class))->toBeTrue()
        ->and($admin->can('void', $payment))->toBeTrue()
        ->and($admin->can('export', PayrollPayment::class))->toBeTrue()
        ->and($seller->can('create', PayrollPayment::class))->toBeFalse()
        ->and($seller->can('void', $payment))->toBeFalse()
        ->and($seller->can('export', PayrollPayment::class))->toBeFalse();
});

it('shares the two new capability keys', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $seller = User::factory()->create(['role' => Role::Vendedor]);

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->where('auth.user.can.viewPayroll', true)
            ->where('auth.user.can.viewPayrollPayments', true));

    $this->actingAs($seller)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->where('auth.user.can.viewPayroll', false)
            ->where('auth.user.can.viewPayrollPayments', true));
});
