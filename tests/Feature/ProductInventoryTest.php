<?php

use App\Actions\AdjustProductInventory;
use App\Actions\RestockProduct;
use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductInventoryItem;
use App\Models\ProductType;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('adds units and writes a movement', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create();
    $actor = User::factory()->admin()->create();

    $item = app(RestockProduct::class)->add($branch->id, $product->id, 12, $actor->id);

    expect($item->quantity)->toBe(12)
        ->and($item->logs)->toHaveCount(1)
        ->and($item->logs->first()->quantity_before)->toBe(0)
        ->and($item->logs->first()->quantity_after)->toBe(12);

    app(RestockProduct::class)->add($branch->id, $product->id, 3, $actor->id);

    expect($item->refresh()->quantity)->toBe(15)
        ->and($item->logs()->count())->toBe(2);
});

it('sets an absolute quantity, may lower it, and records the reason', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create();
    $actor = User::factory()->admin()->create();
    ProductInventoryItem::factory()->create(['branch_id' => $branch->id, 'product_id' => $product->id, 'quantity' => 20]);

    $item = app(AdjustProductInventory::class)->handle($branch->id, $product->id, 8, 'Merma por rotura', $actor->id);

    expect($item->quantity)->toBe(8)
        ->and($item->logs->first()->quantity_before)->toBe(20)
        ->and($item->logs->first()->note)->toBe('Merma por rotura');
});

it('shows the stock screen with its stats', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create(['name' => 'Sauvage 100ml']);
    ProductInventoryItem::factory()->create(['branch_id' => $branch->id, 'product_id' => $product->id, 'quantity' => -2]);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('product-inventory.index', ['branch' => $branch->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ProductInventory/Index')
            ->has('items.data', 1)
            ->where('items.data.0.name', 'Sauvage 100ml')
            ->where('items.data.0.quantity', -2)
            ->where('items.data.0.is_negative', true)
            ->where('stats.products', 1)
            ->where('stats.out_of_stock', 1)
            ->where('stats.negative', 1));
});

it('forces a vendedor to restock only their own branch', function () {
    $mine = Branch::factory()->create();
    $other = Branch::factory()->create();
    $product = Product::factory()->create();
    $vendedor = User::factory()->vendedor()->create(['branch_id' => $mine->id]);

    $this->actingAs($vendedor)
        ->post(route('product-inventory.restock'), ['branch_id' => $other->id, 'product_id' => $product->id, 'quantity' => 5])
        ->assertRedirect();

    expect(ProductInventoryItem::where('branch_id', $mine->id)->value('quantity'))->toBe(5)
        ->and(ProductInventoryItem::where('branch_id', $other->id)->exists())->toBeFalse();
});

it('keeps a vendedor out of adjustments', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create();
    $vendedor = User::factory()->vendedor()->create(['branch_id' => $branch->id]);

    $this->actingAs($vendedor)
        ->post(route('product-inventory.adjust'), ['branch_id' => $branch->id, 'product_id' => $product->id, 'quantity' => 3, 'reason' => 'X'])
        ->assertForbidden();
});

it('demands a reason to adjust and refuses a non positive restock', function () {
    $admin = User::factory()->admin()->create();
    $branch = Branch::factory()->create();
    $product = Product::factory()->create();

    $this->actingAs($admin)
        ->post(route('product-inventory.adjust'), ['branch_id' => $branch->id, 'product_id' => $product->id, 'quantity' => 3])
        ->assertSessionHasErrors('reason');

    $this->actingAs($admin)
        ->post(route('product-inventory.restock'), ['branch_id' => $branch->id, 'product_id' => $product->id, 'quantity' => 0])
        ->assertSessionHasErrors('quantity');
});

// Las unidades no se parten: 2,5 frascos no existe.
it('refuses a fractional quantity', function () {
    $admin = User::factory()->admin()->create();
    $branch = Branch::factory()->create();
    $product = Product::factory()->create();

    $this->actingAs($admin)
        ->post(route('product-inventory.restock'), ['branch_id' => $branch->id, 'product_id' => $product->id, 'quantity' => 2.5])
        ->assertSessionHasErrors('quantity');
});

// Reproduce el bug reportado: un producto recien creado no tiene fila de
// inventario en ninguna sucursal, y aun asi debe listarse en Stock con 0.
it('lists a freshly created product that has no inventory row at all, at zero stock', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create(['name' => 'Bleu de Chanel']);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('product-inventory.index', ['branch' => $branch->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ProductInventory/Index')
            ->has('items.data', 1)
            ->where('items.data.0.product_id', $product->id)
            ->where('items.data.0.name', 'Bleu de Chanel')
            ->where('items.data.0.quantity', 0)
            ->where('items.data.0.is_negative', false));
});

it('counts a rowless product inside out_of_stock, alongside a product that does have a row', function () {
    $branch = Branch::factory()->create();
    Product::factory()->create(); // sin fila de inventario
    $withRow = Product::factory()->create();
    ProductInventoryItem::factory()->create(['branch_id' => $branch->id, 'product_id' => $withRow->id, 'quantity' => 5]);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('product-inventory.index', ['branch' => $branch->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.products', 2)
            ->where('stats.out_of_stock', 1)
            ->where('stats.negative', 0));
});

it('hides a rowless product when the type filter points elsewhere', function () {
    $branch = Branch::factory()->create();
    $matchingType = ProductType::factory()->create();
    $otherType = ProductType::factory()->create();
    Product::factory()->create(['product_type_id' => $matchingType->id]);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('product-inventory.index', ['branch' => $branch->id, 'type' => $otherType->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('items.data', 0));
});

it('restocks a product that never had an inventory row, end to end', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('product-inventory.restock'), ['branch_id' => $branch->id, 'product_id' => $product->id, 'quantity' => 7])
        ->assertRedirect();

    expect(ProductInventoryItem::where('branch_id', $branch->id)->where('product_id', $product->id)->value('quantity'))->toBe(7);
});
