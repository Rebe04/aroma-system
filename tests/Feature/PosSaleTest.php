<?php

use App\Actions\OpenShift;
use App\Enums\Role;
use App\Models\Branch;
use App\Models\Category;
use App\Models\InventoryItem;
use App\Models\PaymentMethod;
use App\Models\Perfume;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
use App\Models\User;

// Setting::$memo is a static, process-lifetime cache that RefreshDatabase's
// transaction rollback does not touch (see the identical comment in
// RegisterSaleTest.php, which hit this first) — reset it so a designated
// supply id set by one test here can't leak into the next.
afterEach(function (): void {
    (new ReflectionProperty(Setting::class, 'memo'))->setValue(null, null);
});

it('shows the open-shift panel when no shift is open', function () {
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);
    $this->actingAs($user)->get(route('pos.index'))->assertOk();
});

it('shows the branch catalog for an open shift, with price_per_oz normalized to a number', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => $branch->id]);
    app(OpenShift::class)->handle($user, 1000);
    // 20.5 (not a whole number) so the JSON round-trip inside assertInertia
    // keeps it a PHP float/double rather than collapsing to an int — that is
    // what lets this assertion tell a real number apart from the raw
    // 'decimal:2' cast string ("20.50") that a regression would reintroduce.
    $category = Category::create(['name' => 'Diseñador', 'price_per_oz' => 20.5]);
    $perfume = Perfume::factory()->create(['name' => 'Aroma Uno', 'category_id' => $category->id]);
    $container = Supply::factory()->container(100, 15.5)->create();
    InventoryItem::factory()->create(['branch_id' => $branch->id, 'perfume_id' => $perfume->id, 'quantity_oz' => 5]);
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $container->id, 'quantity' => 10]);

    $this->actingAs($user)->get(route('pos.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Pos/Index', false)
            ->has('openShift')
            ->has('catalog.perfumes', 1)
            ->where('catalog.perfumes.0.id', $perfume->id)
            ->where('catalog.perfumes.0.name', 'Aroma Uno')
            ->where('catalog.perfumes.0.price_per_oz', 20.5)
            ->where('catalog.perfumes.0.quantity_oz', 5)
            ->has('catalog.containers', 1)
            ->where('catalog.containers.0.id', $container->id)
            ->where('catalog.containers.0.price', 15.5)
            ->where('catalog.containers.0.capacity_ml', 100)
            ->where('catalog.containers.0.quantity', 10)
            ->where('catalog.pheromonePricePerDrop', 0)
            ->where('catalog.designated.alcohol', null)
            ->where('catalog.designated.pheromone', null));
});

it('sends the designated supply unit alongside its quantity, so the client can gate its shortage warning the same way RegisterSale gates the deduction', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => $branch->id]);
    app(OpenShift::class)->handle($user, 1000);
    $alcohol = Supply::factory()->alcohol()->create(); // litros
    $pheromone = Supply::factory()->pheromone()->create(); // gotas
    Setting::set('alcohol_supply_id', (string) $alcohol->id);
    Setting::set('pheromone_supply_id', (string) $pheromone->id);
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $alcohol->id, 'quantity' => 5]);
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $pheromone->id, 'quantity' => 100]);

    $this->actingAs($user)->get(route('pos.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Pos/Index', false)
            ->where('catalog.designated.alcohol.quantity', 5)
            ->where('catalog.designated.alcohol.unit', 'litro')
            ->where('catalog.designated.pheromone.quantity', 100)
            ->where('catalog.designated.pheromone.unit', 'gota'));
});

it('does not designate a supply whose id no longer resolves to a supply', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => $branch->id]);
    app(OpenShift::class)->handle($user, 1000);
    $deleted = Supply::factory()->alcohol()->create();
    Setting::set('alcohol_supply_id', (string) $deleted->id);
    $deleted->delete();

    $this->actingAs($user)->get(route('pos.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Pos/Index', false)
            ->where('catalog.designated.alcohol', null));
});

it('registers a sale against the open shift and deducts stock', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => $branch->id]);
    app(OpenShift::class)->handle($user, 1000);
    $category = Category::create(['name' => 'Diseñador', 'price_per_oz' => 20]);
    $perfume = Perfume::factory()->create(['category_id' => $category->id]);
    $container = Supply::factory()->container(100, 0)->create();
    InventoryItem::factory()->create(['branch_id' => $branch->id, 'perfume_id' => $perfume->id, 'quantity_oz' => 5]);
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $container->id, 'quantity' => 10]);
    $cash = PaymentMethod::where('name', 'Efectivo')->value('id');

    $this->actingAs($user)->post(route('sales.store'), [
        'items' => [['container_id' => $container->id, 'perfume_id' => $perfume->id, 'ounces' => 2, 'pheromone_drops' => 0]],
        'payments' => [['payment_method_id' => $cash, 'amount' => 40]],
    ])->assertRedirect();

    expect(Sale::count())->toBe(1)
        ->and((float) InventoryItem::first()->quantity_oz)->toBe(3.00);
});

it('never blocks a sale on insufficient stock, and reports the shortage in the flash', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => $branch->id]);
    app(OpenShift::class)->handle($user, 1000);
    $category = Category::create(['name' => 'Diseñador', 'price_per_oz' => 20]);
    $perfume = Perfume::factory()->create(['name' => 'Escaso', 'category_id' => $category->id]);
    $container = Supply::factory()->container(100, 0)->create();
    InventoryItem::factory()->create(['branch_id' => $branch->id, 'perfume_id' => $perfume->id, 'quantity_oz' => 1]);
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $container->id, 'quantity' => 10]);
    $cash = PaymentMethod::where('name', 'Efectivo')->value('id');

    $response = $this->actingAs($user)->post(route('sales.store'), [
        'items' => [['container_id' => $container->id, 'perfume_id' => $perfume->id, 'ounces' => 5, 'pheromone_drops' => 0]],
        'payments' => [['payment_method_id' => $cash, 'amount' => 100]],
    ]);

    $response->assertRedirect();
    expect(Sale::count())->toBe(1)
        ->and((float) InventoryItem::first()->quantity_oz)->toBe(-4.00)
        ->and(session('success'))->toContain('Escaso');
});

it('forbids a sale without an open shift', function () {
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);
    $this->actingAs($user)->post(route('sales.store'), [
        'items' => [['container_id' => 1, 'perfume_id' => 1, 'ounces' => 2, 'pheromone_drops' => 0]],
        'payments' => [['payment_method_id' => 1, 'amount' => 1]],
    ])->assertForbidden();
});

it('rejects an empty cart', function () {
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);
    app(OpenShift::class)->handle($user, 1000);

    $this->actingAs($user)->post(route('sales.store'), [
        'items' => [],
        'payments' => [['payment_method_id' => 1, 'amount' => 1]],
    ])->assertSessionHasErrors(['items' => 'Agrega al menos un ítem a la venta.']);
    expect(Sale::count())->toBe(0);
});

it('rejects a line with zero ounces', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => $branch->id]);
    app(OpenShift::class)->handle($user, 1000);
    $category = Category::create(['name' => 'Diseñador', 'price_per_oz' => 20]);
    $perfume = Perfume::factory()->create(['category_id' => $category->id]);
    $container = Supply::factory()->container(100, 0)->create();

    $this->actingAs($user)->post(route('sales.store'), [
        'items' => [['container_id' => $container->id, 'perfume_id' => $perfume->id, 'ounces' => 0, 'pheromone_drops' => 0]],
        'payments' => [['payment_method_id' => 1, 'amount' => 1]],
    ])->assertSessionHasErrors(['items.0.ounces' => 'Ingresa una cantidad de onzas mayor a cero.']);
    expect(Sale::count())->toBe(0);
});

it('rejects a cart with more than 100 items', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => $branch->id]);
    app(OpenShift::class)->handle($user, 1000);
    $category = Category::create(['name' => 'Diseñador', 'price_per_oz' => 20]);
    $perfume = Perfume::factory()->create(['category_id' => $category->id]);
    $container = Supply::factory()->container(100, 0)->create();

    $line = ['container_id' => $container->id, 'perfume_id' => $perfume->id, 'ounces' => 1, 'pheromone_drops' => 0];

    $this->actingAs($user)->post(route('sales.store'), [
        'items' => array_fill(0, 101, $line),
        'payments' => [['payment_method_id' => 1, 'amount' => 1]],
    ])->assertSessionHasErrors('items');
    expect(Sale::count())->toBe(0);
});

it('rejects a line referencing an unknown perfume', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => $branch->id]);
    app(OpenShift::class)->handle($user, 1000);
    $container = Supply::factory()->container(100, 0)->create();

    $this->actingAs($user)->post(route('sales.store'), [
        'items' => [['container_id' => $container->id, 'perfume_id' => 999999, 'ounces' => 2, 'pheromone_drops' => 0]],
        'payments' => [['payment_method_id' => 1, 'amount' => 1]],
    ])->assertSessionHasErrors(['items.0.perfume_id' => 'El perfume seleccionado no está disponible.']);
    expect(Sale::count())->toBe(0);
});

it('rejects a sale with no payment', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => $branch->id]);
    app(OpenShift::class)->handle($user, 1000);
    $category = Category::create(['name' => 'Diseñador', 'price_per_oz' => 20]);
    $perfume = Perfume::factory()->create(['category_id' => $category->id]);
    $container = Supply::factory()->container(100, 0)->create();

    $this->actingAs($user)->post(route('sales.store'), [
        'items' => [['container_id' => $container->id, 'perfume_id' => $perfume->id, 'ounces' => 2, 'pheromone_drops' => 0]],
        'payments' => [],
    ])->assertSessionHasErrors(['payments' => 'Elige al menos un medio de pago.']);

    expect(Sale::count())->toBe(0);
});

it('rejects a payment with an inactive method', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => $branch->id]);
    app(OpenShift::class)->handle($user, 1000);
    $category = Category::create(['name' => 'Diseñador', 'price_per_oz' => 20]);
    $perfume = Perfume::factory()->create(['category_id' => $category->id]);
    $container = Supply::factory()->container(100, 0)->create();
    $disabled = PaymentMethod::factory()->create(['is_active' => false]);

    $this->actingAs($user)->post(route('sales.store'), [
        'items' => [['container_id' => $container->id, 'perfume_id' => $perfume->id, 'ounces' => 2, 'pheromone_drops' => 0]],
        'payments' => [['payment_method_id' => $disabled->id, 'amount' => 40]],
    ])->assertSessionHasErrors('payments.0.payment_method_id');

    expect(Sale::count())->toBe(0);
});

it('sends the active payment methods in POS order, with the surcharge the dialog previews', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => $branch->id]);
    app(OpenShift::class)->handle($user, 1000);
    PaymentMethod::where('name', 'Transferencia')->update(['is_active' => false]);

    // Scramble sort_order relative to id order so the test genuinely falsifies missing inPosOrder().
    // Datáfono (id 3) gets sort_order 0 so it comes first despite being inserted last.
    PaymentMethod::where('name', 'Datáfono')->update(['sort_order' => 0]);
    // Add another method with sort_order 1 (same as Efectivo) but a name that sorts before it
    // to test the name tie-break in inPosOrder().
    PaymentMethod::factory()->create([
        'name' => 'Afiliación',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $this->actingAs($user)->get(route('pos.index'))->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Pos/Index', false)
            ->where('catalog.paymentMethods.0.name', 'Datáfono')
            ->where('catalog.paymentMethods.1.name', 'Afiliación')
            ->where('catalog.paymentMethods.2.name', 'Efectivo')
            ->where('catalog.paymentMethods.2.counts_as_cash', true)
            ->where('catalog.paymentMethods.0.collects_reference', true)
            ->where('catalog.paymentMethods.0.reference_required', true)
            ->where('catalog.paymentMethods.0.surcharge_type', 'porcentual')
            ->where('catalog.paymentMethods.0.surcharge_value', fn ($value) => ! is_string($value) && (float) $value === 3.0)
            ->count('catalog.paymentMethods', 3));
});

it('sends each perfume uuid so the combobox can search by code', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => $branch->id]);
    app(OpenShift::class)->handle($user, 1000);
    $category = Category::create(['name' => 'Diseñador', 'price_per_oz' => 20]);
    $perfume = Perfume::factory()->create(['category_id' => $category->id]);

    $this->actingAs($user)->get(route('pos.index'))->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Pos/Index', false)
            ->where('catalog.perfumes.0.uuid', $perfume->uuid));
});
