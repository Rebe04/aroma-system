<?php

use App\Actions\RestockProduct;
use App\Models\Branch;
use App\Models\Product;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('lists product movements for a superadmin', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create(['name' => 'Sauvage 100ml']);
    $super = User::factory()->superadmin()->create();

    app(RestockProduct::class)->add($branch->id, $product->id, 10, $super->id);

    $this->actingAs($super)
        ->get(route('product-inventory-logs.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ProductInventory/Logs')
            ->has('logs.data', 1)
            ->where('logs.data.0.product', 'Sauvage 100ml')
            ->where('logs.data.0.quantity_before', 0)
            ->where('logs.data.0.quantity_after', 10));
});

it('filters movements by product', function () {
    $branch = Branch::factory()->create();
    $one = Product::factory()->create();
    $two = Product::factory()->create();
    $super = User::factory()->superadmin()->create();

    app(RestockProduct::class)->add($branch->id, $one->id, 5, $super->id);
    app(RestockProduct::class)->add($branch->id, $two->id, 7, $super->id);

    $this->actingAs($super)
        ->get(route('product-inventory-logs.index', ['product' => $two->id]))
        ->assertInertia(fn (Assert $page) => $page->has('logs.data', 1)->where('logs.data.0.quantity_after', 7));
});

it('hides product movements from admins and vendedores', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('product-inventory-logs.index'))->assertForbidden();

    $this->actingAs(User::factory()->vendedor()->create())
        ->get(route('product-inventory-logs.index'))->assertForbidden();
});

it('reports a bad date range without losing the other filters', function () {
    $super = User::factory()->superadmin()->create();

    $this->actingAs($super)
        ->get(route('product-inventory-logs.index', ['from' => '2026-07-31', 'to' => '2026-07-01']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('filterErrors.to'));
});
