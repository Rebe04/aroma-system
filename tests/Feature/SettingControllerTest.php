<?php

use App\Enums\Role;
use App\Models\Setting;
use App\Models\Supply;
use App\Models\User;

// Setting::$memo is a static, process-lifetime cache that RefreshDatabase's
// transaction rollback does not touch (see tests/Feature/RegisterSaleTest.php
// for the full explanation). This file writes settings via the controller, so
// it must reset the memo after each test to avoid leaking stale values into
// whichever test happens to run next in the same PHP process (e.g.
// SettingModelTest, which alphabetically follows this file).
afterEach(function (): void {
    (new ReflectionProperty(Setting::class, 'memo'))->setValue(null, null);
});

it('saves pheromone price and designated supplies', function () {
    $alcohol = Supply::factory()->alcohol()->create();
    $pheromone = Supply::factory()->pheromone()->create();

    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->patch(route('settings.update'), [
            'pheromone_price_per_drop' => 500,
            'alcohol_supply_id' => $alcohol->id,
            'pheromone_supply_id' => $pheromone->id,
        ])->assertRedirect();

    expect(Setting::get('pheromone_price_per_drop'))->toBe('500')
        ->and(Setting::get('alcohol_supply_id'))->toBe((string) $alcohol->id);
});

it('rejects an alcohol id that is not an alcohol supply', function () {
    $container = Supply::factory()->container()->create();
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->patch(route('settings.update'), [
            'pheromone_price_per_drop' => 500,
            'alcohol_supply_id' => $container->id,
        ])->assertSessionHasErrors('alcohol_supply_id');
});

it('forbids a vendedor', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Vendedor]))
        ->get(route('settings.edit'))->assertForbidden();
});
