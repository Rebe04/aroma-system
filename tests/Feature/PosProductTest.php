<?php

use App\Actions\OpenShift;
use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductInventoryItem;
use App\Models\ProductType;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('sends the active products with their branch stock', function () {
    $branch = Branch::factory()->create();
    $seller = User::factory()->vendedor()->create(['branch_id' => $branch->id]);
    app(OpenShift::class)->handle($seller, 1000);

    $type = ProductType::factory()->create(['name' => 'Original']);
    $product = Product::factory()->for($type)->create(['name' => 'Sauvage 100ml', 'sku' => 'ORI-001', 'price' => 320000, 'commission_per_unit' => 20000]);
    ProductInventoryItem::factory()->create(['branch_id' => $branch->id, 'product_id' => $product->id, 'quantity' => 6]);

    Product::factory()->create(['is_active' => false]);

    $this->actingAs($seller)
        ->get(route('pos.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('catalog.products', 1)
            ->where('catalog.products.0.name', 'Sauvage 100ml')
            ->where('catalog.products.0.sku', 'ORI-001')
            ->where('catalog.products.0.type', 'Original')
            ->where('catalog.products.0.price', money(320000))
            ->where('catalog.products.0.quantity', 6)
            // La comision es dato de nomina: el POS no la necesita para
            // cobrar, y lo que no se envia no se puede inspeccionar en el
            // navegador.
            ->missing('catalog.products.0.commission_per_unit'));
});

it('registers a products only sale through the endpoint', function () {
    $branch = Branch::factory()->create();
    $seller = User::factory()->vendedor()->create(['branch_id' => $branch->id]);
    app(OpenShift::class)->handle($seller, 1000);

    $product = Product::factory()->create(['price' => 200000]);
    ProductInventoryItem::factory()->create(['branch_id' => $branch->id, 'product_id' => $product->id, 'quantity' => 5]);

    $this->actingAs($seller)
        ->post(route('sales.store'), [
            'products' => [['product_id' => $product->id, 'quantity' => 2]],
            'payments' => cashPayment(400000),
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect(ProductInventoryItem::where('product_id', $product->id)->value('quantity'))->toBe(3);
});

it('refuses a sale with neither items nor products', function () {
    $seller = User::factory()->vendedor()->create(['branch_id' => Branch::factory()->create()->id]);
    app(OpenShift::class)->handle($seller, 1000);

    $this->actingAs($seller)
        ->post(route('sales.store'), ['payments' => cashPayment(1000)])
        ->assertSessionHasErrors('items');
});

it('refuses a zero quantity and an inactive product', function () {
    $branch = Branch::factory()->create();
    $seller = User::factory()->vendedor()->create(['branch_id' => $branch->id]);
    app(OpenShift::class)->handle($seller, 1000);

    $active = Product::factory()->create(['price' => 100000]);
    $inactive = Product::factory()->create(['price' => 100000, 'is_active' => false]);

    $this->actingAs($seller)
        ->post(route('sales.store'), [
            'products' => [['product_id' => $active->id, 'quantity' => 0]],
            'payments' => cashPayment(100000),
        ])
        ->assertSessionHasErrors('products.0.quantity');

    $this->actingAs($seller)
        ->post(route('sales.store'), [
            'products' => [['product_id' => $inactive->id, 'quantity' => 1]],
            'payments' => cashPayment(100000),
        ])
        ->assertSessionHasErrors('products.0.product_id');
});

// El cliente dice que producto y cuantas unidades; nunca a cuanto.
it('ignores any price the client tries to send', function () {
    $branch = Branch::factory()->create();
    $seller = User::factory()->vendedor()->create(['branch_id' => $branch->id]);
    app(OpenShift::class)->handle($seller, 1000);

    $product = Product::factory()->create(['price' => 200000]);
    ProductInventoryItem::factory()->create(['branch_id' => $branch->id, 'product_id' => $product->id, 'quantity' => 5]);

    // Manda un precio de 1 peso y paga 200.000: si el servidor le hiciera
    // caso, el pago no cuadraria y la venta seria rechazada.
    $this->actingAs($seller)
        ->post(route('sales.store'), [
            'products' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 1]],
            'payments' => cashPayment(200000),
        ])
        ->assertSessionHasNoErrors();
});
