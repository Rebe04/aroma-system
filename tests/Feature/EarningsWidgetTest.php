<?php

use App\Enums\CommissionType;
use App\Enums\Role;
use App\Models\CommissionTier;
use App\Models\CompensationProfile;
use App\Models\PayrollPayment;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\User;

afterEach(function (): void {
    (new ReflectionProperty(Setting::class, 'memo'))->setValue(null, null);
});

beforeEach(function (): void {
    $this->travelTo('2026-08-05 15:00:00');
    $this->seller = User::factory()->create(['role' => Role::Vendedor]);
});

it('shows the seller what they have earned so far this cycle', function () {
    CompensationProfile::factory()->commission(3)->for($this->seller)->create();
    Sale::factory()->create(['user_id' => $this->seller->id, 'subtotal' => 5000000, 'created_at' => '2026-08-03 15:00:00']);

    $this->actingAs($this->seller)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->where('earnings.cycle_label', 'Agosto 2026')
            ->where('earnings.sales_total', money(5000000))
            ->where('earnings.total', money(150000)));
});

it('sends null when the global switch is off', function () {
    Setting::set('show_earnings_widget', '0');
    CompensationProfile::factory()->commission()->for($this->seller)->create();

    $this->actingAs($this->seller)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('earnings', null));
});

it('sends null when the seller switch is off', function () {
    CompensationProfile::factory()->commission()->hidden()->for($this->seller)->create();

    // No manda los datos con una bandera de ocultar: lo que no se envia no
    // se puede inspeccionar en las herramientas del navegador.
    $this->actingAs($this->seller)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('earnings', null));
});

it('sends null for a seller with no scheme and for a manager', function () {
    $this->actingAs($this->seller)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('earnings', null));

    $admin = User::factory()->create(['role' => Role::Admin]);
    $this->actingAs($admin)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('earnings', null));
});

it('measures progress from the previous tier, not from zero', function () {
    $profile = CompensationProfile::factory()->fixed(1400000, CommissionType::Fixed)->for($this->seller)->create();
    CommissionTier::factory()->for($profile, 'profile')->create(['threshold_amount' => 10000000, 'reward_value' => 100000]);
    CommissionTier::factory()->for($profile, 'profile')->create(['threshold_amount' => 20000000, 'reward_value' => 200000]);

    Sale::factory()->create(['user_id' => $this->seller->id, 'subtotal' => 15000000, 'created_at' => '2026-08-03 15:00:00']);

    // Va en 15M: alcanzo el tope de 10M y esta a mitad de camino del de 20M.
    $this->actingAs($this->seller)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->where('earnings.next_tier.threshold', money(20000000))
            ->where('earnings.next_tier.progress', 0.5));
});

it('has no next tier once every tier is reached', function () {
    $profile = CompensationProfile::factory()->fixed(1400000, CommissionType::Fixed)->for($this->seller)->create();
    CommissionTier::factory()->for($profile, 'profile')->create(['threshold_amount' => 1000000, 'reward_value' => 50000]);

    Sale::factory()->create(['user_id' => $this->seller->id, 'subtotal' => 5000000, 'created_at' => '2026-08-03 15:00:00']);

    $this->actingAs($this->seller)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('earnings.next_tier', null));
});

it('lists the closed cycles the seller is still owed', function () {
    $profile = CompensationProfile::factory()->commission(3)->for($this->seller)->create();
    $profile->forceFill(['created_at' => '2026-06-01 12:00:00'])->save();

    Sale::factory()->create(['user_id' => $this->seller->id, 'subtotal' => 1000000, 'created_at' => '2026-07-10 15:00:00']);
    PayrollPayment::factory()->create(['user_id' => $this->seller->id, 'cycle' => '2026-06']);

    $this->actingAs($this->seller)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->has('earnings.pending', 1)
            ->where('earnings.pending.0.cycle_label', 'Julio 2026')
            ->where('earnings.pending.0.total', money(30000)));
});
