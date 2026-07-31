<?php

use App\Models\Product;
use App\Models\ProductType;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

it('lists products with their type', function () {
    $type = ProductType::factory()->create(['name' => 'Original']);
    Product::factory()->for($type)->create(['name' => 'Sauvage 100ml', 'sku' => 'ORI-001']);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('products.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Products/Index')
            ->has('products.data', 1)
            ->where('products.data.0.name', 'Sauvage 100ml')
            ->where('products.data.0.sku', 'ORI-001')
            ->where('products.data.0.type', 'Original'));
});

it('searches products by name and by sku', function () {
    $admin = User::factory()->admin()->create();
    Product::factory()->create(['name' => 'Sauvage 100ml', 'sku' => 'ORI-001']);
    Product::factory()->create(['name' => 'Splash Coco', 'sku' => 'SPL-009']);

    $this->actingAs($admin)->get(route('products.index', ['search' => 'coco']))
        ->assertInertia(fn (Assert $page) => $page->has('products.data', 1)->where('products.data.0.name', 'Splash Coco'));

    $this->actingAs($admin)->get(route('products.index', ['search' => 'ORI-001']))
        ->assertInertia(fn (Assert $page) => $page->has('products.data', 1)->where('products.data.0.sku', 'ORI-001'));
});

// SQLite hace LIKE insensible a mayusculas por defecto, asi que esta prueba
// pasa igual con o sin el lower(...) LIKE lower(?) del controlador: aqui no
// atrapa la regresion de PostgreSQL (donde LIKE si distingue mayusculas), su
// valor es documentar que la busqueda del SKU esta pensada para ser
// insensible a mayusculas en los dos motores.
it('finds an uppercase sku when searching in lowercase', function () {
    $admin = User::factory()->admin()->create();
    Product::factory()->create(['name' => 'Sauvage 100ml', 'sku' => 'ORI-001']);

    $this->actingAs($admin)->get(route('products.index', ['search' => 'ori-001']))
        ->assertInertia(fn (Assert $page) => $page->has('products.data', 1)->where('products.data.0.sku', 'ORI-001'));
});

it('filters products by type', function () {
    $original = ProductType::factory()->create(['name' => 'Original']);
    $splash = ProductType::factory()->create(['name' => 'Splash']);
    Product::factory()->for($original)->create();
    Product::factory()->for($splash)->create();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('products.index', ['type' => $splash->id]))
        ->assertInertia(fn (Assert $page) => $page->has('products.data', 1)->where('products.data.0.type', 'Splash'));
});

it('creates a product with an image', function () {
    Storage::fake('public');
    $type = ProductType::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('products.store'), [
            'sku' => 'ORI-001',
            'product_type_id' => $type->id,
            'name' => 'Sauvage 100ml',
            'description' => 'Original sellado',
            'price' => 320000,
            'commission_per_unit' => 20000,
            'image' => UploadedFile::fake()->image('sauvage.jpg'),
            'is_active' => true,
        ])
        ->assertRedirect(route('products.index'))
        ->assertSessionHas('success');

    $product = Product::firstWhere('sku', 'ORI-001');

    expect((float) $product->price)->toBe(320000.0)
        ->and((float) $product->commission_per_unit)->toBe(20000.0)
        ->and($product->image_path)->not->toBeNull();

    Storage::disk('public')->assertExists($product->image_path);
});

it('replaces the old image and drops it from disk', function () {
    Storage::fake('public');
    $product = Product::factory()->create([
        'image_path' => UploadedFile::fake()->image('vieja.jpg')->store('products', 'public'),
    ]);
    $old = $product->image_path;

    $this->actingAs(User::factory()->admin()->create())
        ->patch(route('products.update', $product), [
            'product_type_id' => $product->product_type_id,
            'name' => $product->name,
            'price' => 100000,
            'commission_per_unit' => 0,
            'image' => UploadedFile::fake()->image('nueva.jpg'),
            'is_active' => true,
        ])
        ->assertRedirect(route('products.index'));

    Storage::disk('public')->assertMissing($old);
    Storage::disk('public')->assertExists($product->refresh()->image_path);
});

it('drops the image when the product is deleted', function () {
    Storage::fake('public');
    $product = Product::factory()->create([
        'image_path' => UploadedFile::fake()->image('x.jpg')->store('products', 'public'),
    ]);
    $path = $product->image_path;

    $this->actingAs(User::factory()->admin()->create())
        ->delete(route('products.destroy', $product))
        ->assertRedirect(route('products.index'));

    Storage::disk('public')->assertMissing($path);
    expect(Product::find($product->id))->toBeNull()
        ->and(Product::withTrashed()->find($product->id))->not->toBeNull();
});

it('rejects a negative price or commission and a missing type', function () {
    $admin = User::factory()->admin()->create();
    $type = ProductType::factory()->create();

    $this->actingAs($admin)
        ->post(route('products.store'), ['product_type_id' => $type->id, 'name' => 'X', 'price' => -1, 'commission_per_unit' => 0])
        ->assertSessionHasErrors('price');

    $this->actingAs($admin)
        ->post(route('products.store'), ['product_type_id' => $type->id, 'name' => 'X', 'price' => 1000, 'commission_per_unit' => -1])
        ->assertSessionHasErrors('commission_per_unit');

    $this->actingAs($admin)
        ->post(route('products.store'), ['name' => 'X', 'price' => 1000, 'commission_per_unit' => 0])
        ->assertSessionHasErrors('product_type_id');
});

it('refuses an inactive type', function () {
    $type = ProductType::factory()->create(['is_active' => false]);

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('products.store'), ['product_type_id' => $type->id, 'name' => 'X', 'price' => 1000, 'commission_per_unit' => 0])
        ->assertSessionHasErrors('product_type_id');
});

it('allows reusing the sku of a soft deleted product', function () {
    $type = ProductType::factory()->create();
    Product::factory()->create(['sku' => 'ORI-001'])->delete();

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('products.store'), ['sku' => 'ORI-001', 'product_type_id' => $type->id, 'name' => 'X', 'price' => 1000, 'commission_per_unit' => 0])
        ->assertRedirect(route('products.index'));

    expect(Product::where('sku', 'ORI-001')->whereNull('deleted_at')->exists())->toBeTrue();
});

it('lets a product keep its own sku when edited', function () {
    $product = Product::factory()->create(['sku' => 'ORI-001']);

    $this->actingAs(User::factory()->admin()->create())
        ->patch(route('products.update', $product), [
            'sku' => 'ORI-001',
            'product_type_id' => $product->product_type_id,
            'name' => $product->name,
            'price' => 1000,
            'commission_per_unit' => 0,
            'is_active' => true,
        ])
        ->assertSessionHasNoErrors();
});

it('keeps a vendedor out of the product catalog', function () {
    $vendedor = User::factory()->vendedor()->create();
    $product = Product::factory()->create();

    $this->actingAs($vendedor)->get(route('products.index'))->assertForbidden();
    $this->actingAs($vendedor)->get(route('products.create'))->assertForbidden();
    $this->actingAs($vendedor)->post(route('products.store'), ['name' => 'X'])->assertForbidden();
    $this->actingAs($vendedor)->patch(route('products.update', $product), ['name' => 'X'])->assertForbidden();
    $this->actingAs($vendedor)->delete(route('products.destroy', $product))->assertForbidden();
});
