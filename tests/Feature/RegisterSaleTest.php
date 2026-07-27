<?php

use App\Actions\OpenShift;
use App\Actions\RegisterSale;
use App\Enums\OunceSource;
use App\Enums\SupplyUnit;
use App\Models\Branch;
use App\Models\Category;
use App\Models\InventoryItem;
use App\Models\Perfume;
use App\Models\Setting;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
use App\Models\User;
use Illuminate\Support\Facades\Log;

// Setting::$memo is a static, process-lifetime cache that RefreshDatabase's
// transaction rollback does not touch. This suite is the first to exercise
// Setting::set()/get() heavily, so without a reset it leaks stale values
// (e.g. pheromone_price_per_drop) into whichever test happens to run next
// in the same PHP process (observed breaking SettingModelTest, which
// alphabetically follows this file).
afterEach(function (): void {
    (new ReflectionProperty(Setting::class, 'memo'))->setValue(null, null);
});

function saleFixture(): array
{
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['branch_id' => $branch->id]);
    app(OpenShift::class)->handle($user, 1000);

    $disenador = Category::create(['name' => 'Diseñador', 'price_per_oz' => 20]);
    $nicho = Category::create(['name' => 'Nicho', 'price_per_oz' => 30]);
    $perfumeD = Perfume::factory()->create(['category_id' => $disenador->id]);
    $perfumeN = Perfume::factory()->create(['category_id' => $nicho->id]);

    $free = Supply::factory()->container(100, 0)->create();
    $luxury = Supply::factory()->container(100, 1500)->create();
    $alcohol = Supply::factory()->alcohol()->create(); // litros
    $pheromone = Supply::factory()->pheromone()->create(); // gotas

    Setting::set('pheromone_price_per_drop', '500');
    Setting::set('alcohol_supply_id', (string) $alcohol->id);
    Setting::set('pheromone_supply_id', (string) $pheromone->id);

    InventoryItem::factory()->create(['branch_id' => $branch->id, 'perfume_id' => $perfumeD->id, 'quantity_oz' => 5]);
    InventoryItem::factory()->create(['branch_id' => $branch->id, 'perfume_id' => $perfumeN->id, 'quantity_oz' => 5]);
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $free->id, 'quantity' => 10]);
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $luxury->id, 'quantity' => 10]);
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $alcohol->id, 'quantity' => 5]);
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $pheromone->id, 'quantity' => 100]);

    return compact('branch', 'user', 'perfumeD', 'perfumeN', 'free', 'luxury', 'alcohol', 'pheromone');
}

it('prices a line as ounces*perOz + container + drops*perDrop and totals the cart', function () {
    $f = saleFixture();
    $result = app(RegisterSale::class)->handle($f['user'], [
        ['container_id' => $f['free']->id, 'perfume_id' => $f['perfumeD']->id, 'ounces' => 2, 'pheromone_drops' => 0],       // 2*20 + 0 + 0 = 40
        ['container_id' => $f['luxury']->id, 'perfume_id' => $f['perfumeN']->id, 'ounces' => 1, 'pheromone_drops' => 3],     // 1*30 + 1500 + 1500 = 3030
    ], cashPayment(3070));

    $sale = $result['sale'];
    expect((float) $sale->total)->toBe(3070.00)
        ->and($sale->items)->toHaveCount(2)
        ->and((float) $sale->items[0]->line_total)->toBe(40.00)
        ->and((float) $sale->items[1]->line_total)->toBe(3030.00)
        ->and($sale->items[1]->ounce_source)->toBe(OunceSource::Manual);
});

it('deducts extract ounces, container units, alcohol fill and pheromone drops', function () {
    $f = saleFixture();
    $result = app(RegisterSale::class)->handle($f['user'], [
        ['container_id' => $f['free']->id, 'perfume_id' => $f['perfumeD']->id, 'ounces' => 2, 'pheromone_drops' => 3],
    ], cashPayment(1540));

    // extract: 5 - 2 = 3 oz
    expect((float) InventoryItem::where('perfume_id', $f['perfumeD']->id)->first()->quantity_oz)->toBe(3.00);
    // container: 10 - 1 = 9 units
    expect((float) SupplyInventoryItem::where('supply_id', $f['free']->id)->first()->quantity)->toBe(9.0);
    // alcohol fill: max(0, 100 - 2*29.5735) = 40.853 ml -> /1000 L
    $alcoholLeft = (float) SupplyInventoryItem::where('supply_id', $f['alcohol']->id)->first()->quantity;
    expect($alcoholLeft)->toBe(round(5 - round(max(0, 100 - 2 * 29.5735) / 1000, 3), 3)); // 4.959
    // pheromone: 100 - 3 = 97 drops
    expect((float) SupplyInventoryItem::where('supply_id', $f['pheromone']->id)->first()->quantity)->toBe(97.0);
    // everything was fully stocked before the sale, so nothing is reported short
    expect($result['shortages'])->toBe([]);
});

it('never blocks and leaves stock negative, reporting shortages', function () {
    $f = saleFixture();
    $result = app(RegisterSale::class)->handle($f['user'], [
        ['container_id' => $f['free']->id, 'perfume_id' => $f['perfumeD']->id, 'ounces' => 9, 'pheromone_drops' => 0],
    ], cashPayment(180));
    expect((float) InventoryItem::where('perfume_id', $f['perfumeD']->id)->first()->quantity_oz)->toBe(-4.00)
        ->and($result['shortages'])->toContain($f['perfumeD']->name);
});

it('aggregates a repeated perfume and container into single deductions and one log each', function () {
    $f = saleFixture();
    app(RegisterSale::class)->handle($f['user'], [
        ['container_id' => $f['free']->id, 'perfume_id' => $f['perfumeD']->id, 'ounces' => 1, 'pheromone_drops' => 0],
        ['container_id' => $f['free']->id, 'perfume_id' => $f['perfumeD']->id, 'ounces' => 1, 'pheromone_drops' => 0],
    ], cashPayment(40));
    $item = InventoryItem::where('perfume_id', $f['perfumeD']->id)->first();
    expect((float) $item->quantity_oz)->toBe(3.00) // 5 - (1+1)
        ->and($item->logs()->count())->toBe(1);
});

it('omits alcohol and pheromone deduction when not designated', function () {
    $f = saleFixture();
    Setting::set('alcohol_supply_id', null);
    Setting::set('pheromone_supply_id', null);
    app(RegisterSale::class)->handle($f['user'], [
        ['container_id' => $f['free']->id, 'perfume_id' => $f['perfumeD']->id, 'ounces' => 2, 'pheromone_drops' => 5],
    ], cashPayment(2540));
    expect((float) SupplyInventoryItem::where('supply_id', $f['alcohol']->id)->first()->quantity)->toBe(5.0)
        ->and((float) SupplyInventoryItem::where('supply_id', $f['pheromone']->id)->first()->quantity)->toBe(100.0);
});

it('skips and logs a warning instead of mis-scaling when a designated supply has an unconvertible unit', function () {
    $f = saleFixture();
    $badAlcohol = Supply::factory()->create(['unit' => SupplyUnit::Gram, 'name' => 'Alcohol mal configurado']);
    $badPheromone = Supply::factory()->create(['unit' => SupplyUnit::Milliliter, 'name' => 'Feromona mal configurada']);
    Setting::set('alcohol_supply_id', (string) $badAlcohol->id);
    Setting::set('pheromone_supply_id', (string) $badPheromone->id);
    SupplyInventoryItem::factory()->create(['branch_id' => $f['branch']->id, 'supply_id' => $badAlcohol->id, 'quantity' => 5]);
    SupplyInventoryItem::factory()->create(['branch_id' => $f['branch']->id, 'supply_id' => $badPheromone->id, 'quantity' => 5]);

    Log::shouldReceive('warning')->twice();

    app(RegisterSale::class)->handle($f['user'], [
        ['container_id' => $f['free']->id, 'perfume_id' => $f['perfumeD']->id, 'ounces' => 2, 'pheromone_drops' => 3],
    ], cashPayment(1540));

    expect((float) SupplyInventoryItem::where('supply_id', $badAlcohol->id)->first()->quantity)->toBe(5.0)
        ->and((float) SupplyInventoryItem::where('supply_id', $badPheromone->id)->first()->quantity)->toBe(5.0);
});

it('logs a warning and still records the sale when a designated supply no longer resolves', function () {
    $f = saleFixture();
    // Simulates an Admin deleting the designated alcohol/pheromone supply
    // without re-designating in Ajustes: Setting still holds the dangling
    // id, and Supply::find() returns null for a soft-deleted row.
    $f['alcohol']->delete();
    $f['pheromone']->delete();

    Log::shouldReceive('warning')->twice();

    $result = app(RegisterSale::class)->handle($f['user'], [
        ['container_id' => $f['free']->id, 'perfume_id' => $f['perfumeD']->id, 'ounces' => 2, 'pheromone_drops' => 3],
    ], cashPayment(1540));

    expect($result['sale'])->not->toBeNull()
        ->and((float) $result['sale']->total)->toBeGreaterThan(0);
});
