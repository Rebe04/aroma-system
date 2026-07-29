<?php

use App\Enums\CommissionType;
use App\Enums\CompensationType;
use App\Enums\Role;
use App\Models\CommissionTier;
use App\Models\CompensationProfile;
use App\Models\PayrollPayment;
use App\Models\User;

beforeEach(function (): void {
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->seller = User::factory()->create(['role' => Role::Vendedor]);
});

it('saves a pure commission scheme', function () {
    $this->actingAs($this->admin)
        ->put(route('compensation.update', $this->seller), [
            'type' => CompensationType::Commission->value,
            'commission_rate' => '3.5',
            'shows_widget' => true,
        ])->assertRedirect();

    $profile = $this->seller->fresh()->compensationProfile;

    expect($profile->type)->toBe(CompensationType::Commission)
        ->and((float) $profile->commission_rate)->toBe(3.5)
        ->and((float) $profile->base_salary)->toBe(0.0)
        ->and($profile->tier_type)->toBeNull()
        ->and($profile->tiers)->toHaveCount(0);
});

it('saves a fixed salary with stacking tiers, ordered ascending', function () {
    $this->actingAs($this->admin)
        ->put(route('compensation.update', $this->seller), [
            'type' => CompensationType::Fixed->value,
            'base_salary' => '1400000',
            'tier_type' => CommissionType::Fixed->value,
            'tiers' => [
                ['threshold_amount' => '15000000', 'reward_value' => '150000'],
                ['threshold_amount' => '10000000', 'reward_value' => '100000'],
            ],
            'shows_widget' => true,
        ])->assertRedirect();

    $profile = $this->seller->fresh()->compensationProfile;

    expect((float) $profile->base_salary)->toBe(1400000.0)
        ->and($profile->tiers->pluck('threshold_amount')->map(fn ($v) => (float) $v)->all())
        ->toBe([10000000.0, 15000000.0]);
});

it('replaces the tier list instead of merging it', function () {
    $profile = CompensationProfile::factory()->fixed()->for($this->seller)->create();
    CommissionTier::factory()->for($profile, 'profile')->create(['threshold_amount' => 5000000]);

    $this->actingAs($this->admin)
        ->put(route('compensation.update', $this->seller), [
            'type' => CompensationType::Fixed->value,
            'base_salary' => '1400000',
            'tier_type' => CommissionType::Fixed->value,
            'tiers' => [['threshold_amount' => '10000000', 'reward_value' => '100000']],
            'shows_widget' => true,
        ])->assertRedirect();

    // Fusionar dejaria vivo el tope de 5.000.000 que el empleador acaba de
    // borrar en pantalla.
    expect(CommissionTier::count())->toBe(1)
        ->and((float) CommissionTier::first()->threshold_amount)->toBe(10000000.0);
});

it('demands exactly one tier for a percent scheme', function () {
    $this->actingAs($this->admin)
        ->put(route('compensation.update', $this->seller), [
            'type' => CompensationType::Fixed->value,
            'base_salary' => '1400000',
            'tier_type' => CommissionType::Percent->value,
            'tiers' => [
                ['threshold_amount' => '10000000', 'reward_value' => '5'],
                ['threshold_amount' => '15000000', 'reward_value' => '8'],
            ],
        ])->assertSessionHasErrors('tiers');
});

it('rejects two tiers with the same threshold', function () {
    // Dos topes iguales con premios distintos no tienen lectura correcta.
    $this->actingAs($this->admin)
        ->put(route('compensation.update', $this->seller), [
            'type' => CompensationType::Fixed->value,
            'base_salary' => '1400000',
            'tier_type' => CommissionType::Fixed->value,
            'tiers' => [
                ['threshold_amount' => '10000000', 'reward_value' => '100000'],
                ['threshold_amount' => '10000000', 'reward_value' => '150000'],
            ],
        ])->assertSessionHasErrors('tiers.0.threshold_amount');
});

it('rejects more than ten tiers', function () {
    $tiers = collect(range(1, 11))
        ->map(fn (int $i): array => ['threshold_amount' => (string) ($i * 1000000), 'reward_value' => '50000'])
        ->all();

    $this->actingAs($this->admin)
        ->put(route('compensation.update', $this->seller), [
            'type' => CompensationType::Fixed->value,
            'base_salary' => '1400000',
            'tier_type' => CommissionType::Fixed->value,
            'tiers' => $tiers,
        ])->assertSessionHasErrors('tiers');
});

it('rejects a commission rate above one hundred', function () {
    $this->actingAs($this->admin)
        ->put(route('compensation.update', $this->seller), [
            'type' => CompensationType::Commission->value,
            'commission_rate' => '120',
        ])->assertSessionHasErrors('commission_rate');
});

it('accepts a fixed salary with no tiers at all', function () {
    $this->actingAs($this->admin)
        ->put(route('compensation.update', $this->seller), [
            'type' => CompensationType::Fixed->value,
            'base_salary' => '1400000',
            'tier_type' => null,
            'shows_widget' => true,
        ])->assertRedirect();

    expect($this->seller->fresh()->compensationProfile->tiers)->toHaveCount(0);
});

it('drops the fields of the scheme that was not chosen', function () {
    // Guardar una tasa de comision en un salario fijo dejaria un numero que
    // despues nadie sabe si aplica.
    $this->actingAs($this->admin)
        ->put(route('compensation.update', $this->seller), [
            'type' => CompensationType::Fixed->value,
            'base_salary' => '1400000',
            'commission_rate' => '9',
            'tier_type' => null,
            'shows_widget' => true,
        ])->assertRedirect();

    expect($this->seller->fresh()->compensationProfile->commission_rate)->toBeNull();
});

it('answers 404 for a user who is not a seller', function () {
    $other = User::factory()->create(['role' => Role::Admin]);

    $this->actingAs($this->admin)
        ->get(route('compensation.edit', $other))->assertNotFound();
});

it('forbids a seller from configuring schemes', function () {
    $this->actingAs($this->seller)
        ->get(route('compensation.edit', $this->seller))->assertForbidden();
});

it('renders the form with the saved scheme', function () {
    $profile = CompensationProfile::factory()->fixed()->for($this->seller)->create();
    CommissionTier::factory()->for($profile, 'profile')->create();

    $this->actingAs($this->admin)
        ->get(route('compensation.edit', $this->seller))
        ->assertInertia(fn ($page) => $page
            ->component('Payroll/Compensation')
            ->where('seller.name', $this->seller->name)
            ->where('profile.type', 'salario_fijo')
            ->has('profile.tiers', 1));
});

it('warns about the cycles the seller still has unpaid', function () {
    $this->travelTo('2026-08-05 15:00:00');

    $profile = CompensationProfile::factory()->commission()->for($this->seller)->create();
    $profile->forceFill(['created_at' => '2026-06-01 12:00:00'])->save();

    workedIn($this->seller, '2026-06');
    workedIn($this->seller, '2026-07');

    $this->actingAs($this->admin)
        ->get(route('compensation.edit', $this->seller))
        ->assertInertia(fn ($page) => $page
            ->has('arrears', 2)
            ->where('arrears.0.value', '2026-07')
            ->where('arrears.0.label', 'Julio 2026')
            ->where('arrears.1.value', '2026-06')
            ->where('arrears.1.label', 'Junio 2026'));
});

it('warns about nothing when the seller is up to date', function () {
    $this->travelTo('2026-08-05 15:00:00');

    $profile = CompensationProfile::factory()->commission()->for($this->seller)->create();
    $profile->forceFill(['created_at' => '2026-07-01 12:00:00'])->save();
    workedIn($this->seller, '2026-07');
    PayrollPayment::factory()->create(['user_id' => $this->seller->id, 'cycle' => '2026-07']);

    $this->actingAs($this->admin)
        ->get(route('compensation.edit', $this->seller))
        ->assertInertia(fn ($page) => $page->has('arrears', 0));
});

it('carries the cycle you came from into the form', function () {
    $this->actingAs($this->admin)
        ->get(route('compensation.edit', ['user' => $this->seller, 'cycle' => '2026-04']))
        ->assertInertia(fn ($page) => $page->where('cycle', '2026-04'));
});

it('returns to the cycle you came from after saving', function () {
    $this->actingAs($this->admin)
        ->put(route('compensation.update', ['user' => $this->seller, 'cycle' => '2026-04']), [
            'type' => CompensationType::Commission->value,
            'commission_rate' => '5',
            'shows_widget' => true,
        ])->assertRedirect(route('payroll.index', ['cycle' => '2026-04']));
});

it('returns to the default cycle when it came from nowhere', function () {
    // Sin ciclo la URL no puede quedar con un "?cycle=" vacio colgando.
    $this->actingAs($this->admin)
        ->put(route('compensation.update', $this->seller), [
            'type' => CompensationType::Commission->value,
            'commission_rate' => '5',
            'shows_widget' => true,
        ])->assertRedirect(route('payroll.index'));
});
