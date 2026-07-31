<?php

use App\Actions\OpenShift;
use App\Actions\RegisterSale;
use App\Enums\Role;
use App\Models\Branch;
use App\Models\Category;
use App\Models\InventoryItem;
use App\Models\PaymentMethod;
use App\Models\Perfume;
use App\Models\Product;
use App\Models\ProductInventoryItem;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

it('opens a shift from the POS and redirects to ventas', function () {
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);
    $this->actingAs($user)
        ->post(route('shifts.open'), ['opening_float' => 1000])
        ->assertRedirect(route('pos.index'));
    expect(Shift::where('user_id', $user->id)->open()->exists())->toBeTrue();
});

it('closes an open shift', function () {
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);
    $shift = app(OpenShift::class)->handle($user, 1000);
    $this->actingAs($user)
        ->patch(route('shifts.close', $shift), ['counted_amount' => 1000, 'note' => 'cierre'])
        ->assertRedirect(route('shifts.show', $shift));
    expect($shift->fresh()->isOpen())->toBeFalse();
});

it('keeps the closed-shift figures as floats, not decimal-cast strings', function () {
    // Non-round amounts so a leftover decimal:2 string (e.g. "750.25") would
    // still decode as a JSON string rather than accidentally passing as a
    // whole-number float/int ambiguity (JSON has no separate int/float wire
    // type once the fraction is .00).
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);
    $shift = app(OpenShift::class)->handle($user, 1234.56);
    Sale::factory()->for($shift)->create(['total' => 750.25]);
    $this->actingAs($user)->patch(route('shifts.close', $shift), ['counted_amount' => 2000.75]);

    $this->actingAs($user)
        ->get(route('shifts.show', $shift))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Shifts/Show', false)
            ->whereType('shift.opening_float', 'double')
            ->whereType('shift.sales_total', 'double')
            ->whereType('shift.counted_amount', 'double')
            ->whereType('shift.difference', 'double')
            // CloseShift persiste sales_count al cerrar (a diferencia del
            // turno abierto, que lo calcula en vivo); esto lo verifica sobre
            // el valor ya guardado, no recalculado.
            ->where('shift.sales_count', 1));
});

it('lets a vendedor see only their own shifts', function () {
    $mine = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);
    $other = Shift::factory()->create();
    $this->actingAs($mine)->get(route('shifts.show', $other))->assertForbidden();
});

it('forbids a vendedor from closing another user\'s shift', function () {
    $owner = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);
    $other = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);
    $shift = app(OpenShift::class)->handle($owner, 1000);

    $this->actingAs($other)
        ->patch(route('shifts.close', $shift), ['counted_amount' => 1000])
        ->assertForbidden();
    expect($shift->fresh()->isOpen())->toBeTrue();
});

it('forbids a manager from closing another user\'s shift', function () {
    $owner = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);
    $admin = User::factory()->create(['role' => Role::Admin, 'branch_id' => Branch::factory()->create()->id]);
    $shift = app(OpenShift::class)->handle($owner, 1000);

    $this->actingAs($admin)
        ->patch(route('shifts.close', $shift), ['counted_amount' => 1000])
        ->assertForbidden();
    expect($shift->fresh()->isOpen())->toBeTrue();
});

it('narrows the shifts index to only the vendedor\'s own shifts', function () {
    $mine = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);
    $myShift = Shift::factory()->create(['user_id' => $mine->id]);
    Shift::factory()->create(); // another user's shift — must not leak into the list

    $this->actingAs($mine)
        ->get(route('shifts.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Shifts/Index', false)
            ->has('shifts.data', 1)
            ->where('shifts.data.0.id', $myShift->id));
});

it('lets a manager see every user\'s shifts in the index', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    Shift::factory()->create();
    Shift::factory()->create();

    $this->actingAs($admin)
        ->get(route('shifts.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Shifts/Index', false)
            ->has('shifts.data', 2));
});

it('shows live sales count and total for an open shift in the detail view', function () {
    // Setup branch, user, and shift
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => $branch->id]);
    $shift = app(OpenShift::class)->handle($user, 1000);

    // Setup products and inventory
    $category = Category::create(['name' => 'Test', 'price_per_oz' => 20]);
    $perfume = Perfume::factory()->create(['category_id' => $category->id]);
    $container = Supply::factory()->container(100, 0)->create();
    $alcohol = Supply::factory()->alcohol()->create();
    $pheromone = Supply::factory()->pheromone()->create();

    InventoryItem::factory()->create(['branch_id' => $branch->id, 'perfume_id' => $perfume->id, 'quantity_oz' => 10]);
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $container->id, 'quantity' => 10]);
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $alcohol->id, 'quantity' => 5]);
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $pheromone->id, 'quantity' => 100]);

    Setting::set('alcohol_supply_id', (string) $alcohol->id);
    Setting::set('pheromone_supply_id', (string) $pheromone->id);
    Setting::set('pheromone_price_per_drop', '500');

    // Register a sale
    $result = app(RegisterSale::class)->handle($user, [
        ['container_id' => $container->id, 'perfume_id' => $perfume->id, 'ounces' => 2, 'pheromone_drops' => 0],
    ], [], cashPayment(40));
    $sale = $result['sale'];

    // View the shift detail and verify live sales are reflected
    $this->actingAs($user)
        ->get(route('shifts.show', $shift))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Shifts/Show', false)
            ->where('shift.sales_count', 1)
            ->where('shift.sales_total', 40));

    // Reset Setting cache for cleanup
    (new ReflectionProperty(Setting::class, 'memo'))->setValue(null, null);
});

it('sends the payment breakdown and cash total to the shift detail', function () {
    $f = saleFixture();
    $cash = PaymentMethod::where('name', 'Efectivo')->value('id');
    $transfer = PaymentMethod::where('name', 'Transferencia')->value('id');

    app(RegisterSale::class)->handle($f['user'], [
        ['container_id' => $f['free']->id, 'perfume_id' => $f['perfumeD']->id, 'ounces' => 2, 'pheromone_drops' => 0],
    ], [], [
        ['payment_method_id' => $cash, 'amount' => 25],
        ['payment_method_id' => $transfer, 'amount' => 15],
    ]);

    $shift = Shift::where('user_id', $f['user']->id)->firstOrFail();

    $this->actingAs($f['user'])
        ->get(route('shifts.show', $shift))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Shifts/Show', false)
            ->where('shift.sales_total', 40)
            ->where('shift.breakdown.0.name', 'Efectivo')
            ->where('shift.breakdown.0.total', 25)
            ->where('shift.breakdown.1.name', 'Transferencia')
            ->where('shift.breakdown.1.total', 15));

    (new ReflectionProperty(Setting::class, 'memo'))->setValue(null, null);
});

it('shows the product lines of a sale in the shift detail', function () {
    $f = saleFixture();
    $product = Product::factory()->create(['name' => 'Sauvage 100ml', 'price' => 200000]);
    ProductInventoryItem::factory()->create([
        'branch_id' => $f['branch']->id, 'product_id' => $product->id, 'quantity' => 5,
    ]);

    app(RegisterSale::class)->handle($f['user'], [], [
        ['product_id' => $product->id, 'quantity' => 2],
    ], cashPayment(400000));

    $shift = Shift::where('user_id', $f['user']->id)->firstOrFail();

    $this->actingAs($f['user'])
        ->get(route('shifts.show', $shift))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('shift.sales.0.product_items', 1)
            ->where('shift.sales.0.product_items.0.product', 'Sauvage 100ml')
            ->where('shift.sales.0.product_items.0.quantity', 2)
            ->where('shift.sales.0.product_items.0.line_total', money(400000)));
});
