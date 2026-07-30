# Fase 6 — Productos terminados y comisión por producto — Plan de implementación

> **Para agentes ejecutores:** SUB-SKILL OBLIGATORIA: usa `superpowers:subagent-driven-development` (recomendada) o `superpowers:executing-plans` para ejecutar este plan tarea por tarea. Los pasos usan casillas (`- [ ]`) para llevar la cuenta.

**Meta:** Vender productos terminados (perfume original, splash, crema) como unidad completa en el POS, con su propio catálogo, tipo, stock por sucursal y una comisión fija por unidad que entra al desprendible de nómina.

**Arquitectura:** Un módulo propio de Productos que refleja el patrón ya asentado de Insumos (catálogo + stock por sucursal + bitácora inmutable + acciones de reabastecer/ajustar). La línea de venta vive en su propia tabla `sale_product_items`, con el precio **y la comisión congelados** en la fila. La nómina deja de preguntar un solo número por vendedor y pasa a preguntar tres, agrupados en el objeto de valor `CycleSales`; `Earnings::for()` sigue siendo una función pura y sigue devolviendo la misma forma de arreglo, así que ninguna tabla de nómina cambia.

**Stack:** Laravel 13 (Eloquent con `#[Fillable]`, `casts()`, `SoftDeletes`, FormRequests, Policies, Actions), Inertia.js + React 18, Tailwind v4 + shadcn/ui, Pest PHP. PostgreSQL en producción, SQLite en pruebas.

**Spec:** [2026-07-30-fase-6-productos-terminados-design.md](../specs/2026-07-30-fase-6-productos-terminados-design.md)

## Restricciones globales

Cada tarea las hereda implícitamente.

- **Español de Colombia, tuteo, nunca voseo**, en todo el copy visible: «Agrega», «Elige», «Revisa» — nunca «Agregá», «Elegí».
- **PostgreSQL en producción, SQLite en pruebas.** Nada de `FILTER (WHERE …)`, `ILIKE`, índices parciales ni funciones de fecha de un solo motor. Los agregados condicionales van con `CASE WHEN`.
- **Las rejillas van con container queries** (`@container` + `@md:` / `@3xl:`), **nunca con breakpoints de viewport** (`sm:` / `lg:`): el sidebar de 17rem hace que el viewport mienta sobre el ancho real y recorte los montos. Excepción: dentro de un diálogo, donde no hay sidebar.
- **El servidor pone el precio.** El cliente manda qué producto y cuántas unidades; nunca cuánto vale.
- **Las URLs van en español, los nombres de ruta en inglés**: `/tipos-de-producto` → `product-types.index`.
- **Todo monto es `decimal(12,2)`**. Las cantidades de producto son **enteros con signo**.
- **Cada mutación de stock escribe un movimiento inmutable** con autor, cantidad antes y después.
- Convenciones de Fase 1–5: `#[Fillable]`, `casts()`, `SoftDeletes` donde el spec lo pide, `scopeActive`, Inertia `->through()`, `paginate(15)` (20 en bitácoras), flash `->with('success', …)`, integridad con `ValidationException::withMessages`.
- **Cada tarea termina con la suite completa en verde**: `php artisan test`. Al cierre de cada tarea hay un commit.
- Los mensajes de commit terminan con `Co-Authored-By: Claude Opus 5 <noreply@anthropic.com>`.

## Dos correcciones al spec que este plan aplica

1. **`AdjustStockDialog` no es reutilizable «tal cual».** El spec dice que se reusa sin cambios, pero el componente tiene cableados exactamente dos tipos (`kind: 'extract' | 'supply'`), con su ruta, su campo de id, su `step` y su unidad. La Tarea 5 le agrega el tercer caso, `'product'`.
2. **Falta `ProductInventoryLogPolicy` en la prosa del spec.** La sección de Policies nombra tres, pero la matriz de acceso exige que «Movimientos de productos» sea solo Superadmin, y `SupplyInventoryLogController` autoriza con una policy dedicada. La Tarea 6 la crea, en paridad con `SupplyInventoryLogPolicy`.

## Orden y dependencias

```
1 (independiente)   2 (independiente)
                    ├── 3 ── 4 ── 5 ── 6
                    └── 7 ── 8
1 + 2 ── 9 ── 10 (además de 4 y 5)
         └── 11
todo ─── 12
```

---

### Tarea 1: Mover `saleFixture()` a `tests/Pest.php`

Arreglo de paso. Hoy `php artisan test --parallel` falla con 11 errores «Call to undefined function saleFixture()»: la función vive en `RegisterSaleTest.php` pero la consumen `SalePaymentTest` y `ShiftControllerTest`, que en paralelo caen en otro proceso PHP. Esta fase escribe varias pruebas de venta más y conviene no heredar el problema multiplicado.

**Files:**
- Modificar: `tests/Feature/RegisterSaleTest.php:27-55` (quitar la función)
- Modificar: `tests/Pest.php` (recibirla, al final del bloque de Functions)

**Interfaces:**
- Consume: nada.
- Produce: `saleFixture(): array` global para toda la suite, devolviendo `['branch' => Branch, 'user' => User, 'perfumeD' => Perfume, 'perfumeN' => Perfume, 'free' => Supply, 'luxury' => Supply, 'alcohol' => Supply, 'pheromone' => Supply]`.

- [ ] **Paso 1: Verificar que el fallo existe**

Corre: `php artisan test --parallel`
Esperado: FALLA con varios «Call to undefined function saleFixture()» en `SalePaymentTest` y `ShiftControllerTest`.

- [ ] **Paso 2: Quitar la función de `RegisterSaleTest.php`**

Borra el bloque completo que va desde `function saleFixture(): array` hasta su llave de cierre (líneas 27–55 del archivo de hoy). No toques el `afterEach` de arriba ni las pruebas de abajo.

Después, averigua qué `use` de la cabecera quedaron huérfanos:

```bash
grep -n "OpenShift\|SupplyUnit\|Branch::\|Category::\|Perfume::\|Supply::\|InventoryItem::\|SupplyInventoryItem::\|User::" tests/Feature/RegisterSaleTest.php
```

Si un símbolo ya no aparece en el cuerpo del archivo, borra su `use`. Si aparece, déjalo.

- [ ] **Paso 3: Pegar la función en `tests/Pest.php`**

Al final de `tests/Pest.php`, después de `workedIn()`:

```php
/**
 * El montaje minimo para vender: sucursal, vendedor con turno abierto, dos
 * categorias con sus perfumes, dos envases (uno gratis y uno de lujo), el
 * alcohol y la feromona designados, y stock de todo en la sucursal.
 *
 * Vive aqui y no en RegisterSaleTest porque la consumen tres archivos de
 * prueba mas. Con --parallel cada archivo puede caer en un proceso PHP
 * distinto, y una funcion declarada en un archivo de prueba no existe en el
 * proceso del vecino: por eso fallaba con "Call to undefined function".
 *
 * @return array{branch: Branch, user: User, perfumeD: Perfume, perfumeN: Perfume, free: Supply, luxury: Supply, alcohol: Supply, pheromone: Supply}
 */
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
```

Y agrega a la cabecera de `tests/Pest.php` los `use` que faltan (ya tiene `PaymentMethod`, `Sale`, `Shift`, `User`, `CarbonImmutable`, `RefreshDatabase`, `TestCase`):

```php
use App\Actions\OpenShift;
use App\Models\Branch;
use App\Models\Category;
use App\Models\InventoryItem;
use App\Models\Perfume;
use App\Models\Setting;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
```

- [ ] **Paso 4: Correr la suite en paralelo y en serie**

Corre: `php artisan test --parallel`
Esperado: PASA, sin ningún «Call to undefined function».

Corre: `php artisan test`
Esperado: PASA, 510 pruebas.

- [ ] **Paso 5: Commit**

```bash
git add tests/Pest.php tests/Feature/RegisterSaleTest.php
git commit -m "$(cat <<'EOF'
test: saleFixture() vive en Pest.php para que --parallel la vea

Con --parallel cada archivo de prueba puede caer en un proceso PHP
distinto, y una funcion declarada dentro de un archivo de prueba no
existe en el proceso del vecino. SalePaymentTest y ShiftControllerTest
fallaban con "Call to undefined function saleFixture()".

Co-Authored-By: Claude Opus 5 <noreply@anthropic.com>
EOF
)"
```

---

### Tarea 2: Migraciones, modelos y fábricas

Las cinco tablas y sus cinco modelos. Sin controladores todavía: el entregable es que la capa de datos exista, con sus relaciones, sus casts y sus invariantes de índice.

**Files:**
- Crear: `database/migrations/2026_07_30_120100_create_product_types_table.php`
- Crear: `database/migrations/2026_07_30_120200_create_products_table.php`
- Crear: `database/migrations/2026_07_30_120300_create_product_inventory_items_table.php`
- Crear: `database/migrations/2026_07_30_120400_create_product_inventory_logs_table.php`
- Crear: `database/migrations/2026_07_30_120500_create_sale_product_items_table.php`
- Crear: `app/Models/ProductType.php`, `app/Models/Product.php`, `app/Models/ProductInventoryItem.php`, `app/Models/ProductInventoryLog.php`, `app/Models/SaleProductItem.php`
- Crear: `database/factories/ProductTypeFactory.php`, `database/factories/ProductFactory.php`, `database/factories/ProductInventoryItemFactory.php`, `database/factories/SaleProductItemFactory.php`
- Modificar: `app/Models/Sale.php` (relación `productItems()`)
- Crear: `tests/Feature/ProductModelTest.php`

**Interfaces:**
- Consume: nada.
- Produce:
  - `App\Models\ProductType` — `$name`, `$is_active`; `scopeActive()`; `products(): HasMany`.
  - `App\Models\Product` — `$sku`, `$product_type_id`, `$name`, `$description`, `$price`, `$commission_per_unit`, `$image_path`, `$is_active`; `scopeActive()`; `productType(): BelongsTo`; `inventoryItems(): HasMany`.
  - `App\Models\ProductInventoryItem` — `$branch_id`, `$product_id`, `$quantity` (int con signo); `branch()`, `product()`, `logs()`.
  - `App\Models\ProductInventoryLog` — `$product_inventory_item_id`, `$user_id`, `$quantity_before`, `$quantity_after`, `$note`; `item()`, `user()`.
  - `App\Models\SaleProductItem` — `$sale_id`, `$product_id`, `$quantity`, `$unit_price`, `$commission_per_unit`, `$line_total`; `sale()`, `product()`.
  - `Sale::productItems(): HasMany`.
  - Fábricas: `ProductType::factory()`, `Product::factory()` (estados `->commissioned(float $perUnit = 20000)` y `->noCommission()`), `ProductInventoryItem::factory()`, `SaleProductItem::factory()`.

- [ ] **Paso 1: Escribir la prueba que falla**

Crea `tests/Feature/ProductModelTest.php`:

```php
<?php

use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductInventoryItem;
use App\Models\ProductInventoryLog;
use App\Models\ProductType;
use App\Models\Sale;
use App\Models\SaleProductItem;
use Illuminate\Database\QueryException;

it('relates a product to its type and its stock', function () {
    $type = ProductType::factory()->create(['name' => 'Original']);
    $product = Product::factory()->for($type)->create(['name' => 'Sauvage 100ml']);
    $branch = Branch::factory()->create();

    ProductInventoryItem::factory()->create([
        'branch_id' => $branch->id,
        'product_id' => $product->id,
        'quantity' => 7,
    ]);

    expect($product->productType->name)->toBe('Original')
        ->and($type->products)->toHaveCount(1)
        ->and($product->inventoryItems->first()->quantity)->toBe(7);
});

it('keeps product quantities as signed integers', function () {
    $item = ProductInventoryItem::factory()->create(['quantity' => -3]);

    expect($item->refresh()->quantity)->toBe(-3);
});

it('refuses two stock rows for the same product in the same branch', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create();

    ProductInventoryItem::factory()->create(['branch_id' => $branch->id, 'product_id' => $product->id]);

    expect(fn () => ProductInventoryItem::factory()->create(['branch_id' => $branch->id, 'product_id' => $product->id]))
        ->toThrow(QueryException::class);
});

it('refuses two products with the same sku', function () {
    Product::factory()->create(['sku' => 'ORI-001']);

    expect(fn () => Product::factory()->create(['sku' => 'ORI-001']))->toThrow(QueryException::class);
});

it('lets many products carry no sku at all', function () {
    Product::factory()->create(['sku' => null]);
    Product::factory()->create(['sku' => null]);

    expect(Product::whereNull('sku')->count())->toBe(2);
});

it('keeps the product when its type is deleted', function () {
    $type = ProductType::factory()->create();
    $product = Product::factory()->for($type)->create();

    $type->forceDelete();

    expect($product->refresh()->product_type_id)->toBeNull();
});

// La comision se congela en la linea: subirla en el catalogo despues de
// vender no puede reescribir lo que la nomina reclama de ese mes.
it('freezes price and commission on the sale line', function () {
    $product = Product::factory()->create(['price' => 200000, 'commission_per_unit' => 20000]);
    $sale = Sale::factory()->create();

    $line = SaleProductItem::factory()->for($sale)->for($product)->create([
        'quantity' => 2,
        'unit_price' => 200000,
        'commission_per_unit' => 20000,
        'line_total' => 400000,
    ]);

    $product->update(['price' => 250000, 'commission_per_unit' => 25000]);

    expect((float) $line->refresh()->unit_price)->toBe(200000.0)
        ->and((float) $line->commission_per_unit)->toBe(20000.0)
        ->and($sale->productItems)->toHaveCount(1);
});

it('writes an immutable movement against a stock row', function () {
    $item = ProductInventoryItem::factory()->create(['quantity' => 5]);

    ProductInventoryLog::create([
        'product_inventory_item_id' => $item->id,
        'user_id' => null,
        'quantity_before' => 5,
        'quantity_after' => 2,
        'note' => 'Venta de prueba',
    ]);

    expect($item->logs)->toHaveCount(1)
        ->and($item->logs->first()->quantity_after)->toBe(2);
});
```

- [ ] **Paso 2: Correr la prueba para verificar que falla**

Corre: `php artisan test tests/Feature/ProductModelTest.php`
Esperado: FALLA con «Class "App\Models\ProductType" not found».

- [ ] **Paso 3: Escribir las cinco migraciones**

`database/migrations/2026_07_30_120100_create_product_types_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_types', function (Blueprint $table): void {
            $table->id();
            // Unico sobre toda la tabla, borrados incluidos. Un indice parcial
            // (WHERE deleted_at IS NULL) resolveria el otro lado, pero
            // Blueprint no lo expresa de forma portable entre PostgreSQL y
            // SQLite. La consecuencia asumida: el nombre de un tipo borrado
            // queda tomado, y el formulario lo dice con un mensaje claro en
            // vez de reventar con un 500.
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_types');
    }
};
```

`database/migrations/2026_07_30_120200_create_products_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            // Sin uuid: el SKU es el codigo que mira una persona, y las rutas
            // usan id como en Insumos. Nullable y unico a la vez: PostgreSQL y
            // SQLite admiten varios NULL bajo un indice unico, asi que un
            // catalogo sin codificar sigue siendo posible.
            $table->string('sku')->nullable()->unique();
            // nullOnDelete y no cascade: borrar un tipo no puede llevarse los
            // productos que clasificaba.
            $table->foreignId('product_type_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('price', 12, 2);
            // No es nullable: "vacio" y "cero" significarian lo mismo, y dos
            // formas de decir lo mismo son una que alguien va a olvidar
            // comparar. Cero quiere decir "este producto no comisiona".
            $table->decimal('commission_per_unit', 12, 2)->default(0);
            $table->string('image_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();

            $table->index('product_type_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
```

`database/migrations/2026_07_30_120300_create_product_inventory_items_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_inventory_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            // Entero con signo, no unsigned: las unidades no se parten, y la
            // venta nunca bloquea — el faltante se guarda en negativo y se
            // pinta en rojo, igual que el resto del stock desde Fase 3.
            $table->integer('quantity')->default(0);
            $table->timestamps();

            // La invariante de una sola fila de stock por producto y sucursal.
            // Es el respaldo de las acciones, que ya bloquean la fila.
            $table->unique(['branch_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_inventory_items');
    }
};
```

`database/migrations/2026_07_30_120400_create_product_inventory_logs_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_inventory_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_inventory_item_id')->constrained()->cascadeOnDelete();
            // nullOnDelete: borrar al usuario no puede borrar la constancia de
            // lo que movio. La pantalla lo muestra como "Usuario eliminado".
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->integer('quantity_before');
            $table->integer('quantity_after');
            $table->string('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_inventory_logs');
    }
};
```

`database/migrations/2026_07_30_120500_create_sale_product_items_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_product_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            // Snapshots: el precio y la comision del dia de la venta. Si la
            // nomina preguntara el commission_per_unit de hoy, subirlo
            // reescribiria un mes ya trabajado — y si ese mes ya se pago, la
            // tabla contradiria al desprendible que ya circulo.
            $table->decimal('unit_price', 12, 2);
            $table->decimal('commission_per_unit', 12, 2);
            $table->decimal('line_total', 12, 2);
            $table->timestamps();

            // Explicito: PostgreSQL no indexa las claves foraneas solo, y la
            // nomina barre esta tabla por rango de fecha uniendo con sales.
            $table->index('sale_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_product_items');
    }
};
```

- [ ] **Paso 4: Escribir los cinco modelos**

`app/Models/ProductType.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'is_active'])]
class ProductType extends Model
{
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @param Builder<ProductType> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
```

`app/Models/Product.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['sku', 'product_type_id', 'name', 'description', 'price', 'commission_per_unit', 'image_path', 'is_active'])]
class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'commission_per_unit' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /** @param Builder<Product> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function productType(): BelongsTo
    {
        return $this->belongsTo(ProductType::class);
    }

    public function inventoryItems(): HasMany
    {
        return $this->hasMany(ProductInventoryItem::class);
    }
}
```

`app/Models/ProductInventoryItem.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['branch_id', 'product_id', 'quantity'])]
class ProductInventoryItem extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(ProductInventoryLog::class);
    }
}
```

`app/Models/ProductInventoryLog.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['product_inventory_item_id', 'user_id', 'quantity_before', 'quantity_after', 'note'])]
class ProductInventoryLog extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['quantity_before' => 'integer', 'quantity_after' => 'integer'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ProductInventoryItem::class, 'product_inventory_item_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
```

`app/Models/SaleProductItem.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['product_id', 'quantity', 'unit_price', 'commission_per_unit', 'line_total'])]
class SaleProductItem extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'commission_per_unit' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
```

- [ ] **Paso 5: Agregar la relación a `Sale`**

En `app/Models/Sale.php`, justo debajo de `items()`, agrega:

```php
    public function productItems(): HasMany
    {
        return $this->hasMany(SaleProductItem::class);
    }
```

No hace falta ningún `use` nuevo: `SaleProductItem` vive en el mismo namespace `App\Models`.

- [ ] **Paso 6: Escribir las cuatro fábricas**

`database/factories/ProductTypeFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\ProductType;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProductType> */
class ProductTypeFactory extends Factory
{
    protected $model = ProductType::class;

    public function definition(): array
    {
        return [
            // unique() sobre la palabra: el indice unico de la tabla rechaza
            // el segundo tipo homonimo, y una fabrica que choca consigo misma
            // convierte cualquier prueba en un fallo intermitente.
            'name' => ucfirst(fake()->unique()->word()),
            'is_active' => true,
        ];
    }
}
```

`database/factories/ProductFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductType;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        return [
            'sku' => null,
            'product_type_id' => ProductType::factory(),
            'name' => fake()->words(2, true),
            'description' => null,
            'price' => fake()->randomFloat(2, 50000, 400000),
            // Por omision no comisiona: la comision es la excepcion, y una
            // fabrica que la reparte sola contamina las pruebas de nomina.
            'commission_per_unit' => 0,
            'image_path' => null,
            'is_active' => true,
        ];
    }
}
```

Sin estados `commissioned()` / `noCommission()`: ninguna prueba de este plan los usaría —todas fijan `commission_per_unit` explícitamente, que es lo que hace legible la aritmética que están probando— y un estado que nadie llama es código muerto desde el primer día.

`database/factories/ProductInventoryItemFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductInventoryItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProductInventoryItem> */
class ProductInventoryItemFactory extends Factory
{
    protected $model = ProductInventoryItem::class;

    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'product_id' => Product::factory(),
            'quantity' => fake()->numberBetween(1, 50),
        ];
    }
}
```

`database/factories/SaleProductItemFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleProductItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SaleProductItem> */
class SaleProductItemFactory extends Factory
{
    protected $model = SaleProductItem::class;

    public function definition(): array
    {
        $quantity = fake()->numberBetween(1, 3);
        $unitPrice = fake()->randomFloat(2, 50000, 400000);

        return [
            'sale_id' => Sale::factory(),
            'product_id' => Product::factory(),
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'commission_per_unit' => 0,
            'line_total' => round($quantity * $unitPrice, 2),
        ];
    }
}
```

- [ ] **Paso 7: Correr las migraciones y la prueba**

Corre: `php artisan migrate`
Esperado: aplica las cinco migraciones nuevas sin error.

Corre: `php artisan test tests/Feature/ProductModelTest.php`
Esperado: PASA, 8 pruebas.

- [ ] **Paso 8: Correr la suite completa**

Corre: `php artisan test`
Esperado: PASA.

- [ ] **Paso 9: Commit**

```bash
git add database/migrations database/factories app/Models tests/Feature/ProductModelTest.php
git commit -m "$(cat <<'EOF'
feat: las tablas y los modelos de productos terminados

Cinco tablas: tipos, productos, stock por sucursal, bitacora de stock y
linea de venta. La linea congela el precio y la comision del dia de la
venta, para que subirlos manana en el catalogo no reescriba la nomina de
un mes ya trabajado.

Las cantidades son enteros con signo: las unidades no se parten y la
venta nunca bloquea, asi que el faltante se guarda en negativo.

Co-Authored-By: Claude Opus 5 <noreply@anthropic.com>
EOF
)"
```

---

### Tarea 3: Tipos de producto (CRUD, gate y sidebar)

Espejo de Categorías. Trae además el gate compartido `manageProducts`, que cubre las dos pantallas de catálogo: son los mismos roles y la misma sección, y dos banderas que siempre se mueven juntas son dos sitios donde olvidar una.

**Files:**
- Crear: `app/Policies/ProductTypePolicy.php`
- Crear: `app/Http/Requests/StoreProductTypeRequest.php`, `app/Http/Requests/UpdateProductTypeRequest.php`
- Crear: `app/Http/Controllers/ProductTypeController.php`
- Crear: `resources/js/Components/ProductTypeForm.jsx`
- Crear: `resources/js/Pages/ProductTypes/Index.jsx`, `Create.jsx`, `Edit.jsx`
- Modificar: `app/Providers/AppServiceProvider.php:63` (registrar la policy)
- Modificar: `app/Http/Middleware/HandleInertiaRequests.php:78` (gate `manageProducts`)
- Modificar: `routes/web.php:76` (después del `Route::resource` de categorías)
- Modificar: `resources/js/Components/AppSidebar.jsx:124-145` (grupo Inventario)
- Crear: `tests/Feature/ProductTypeControllerTest.php`

**Interfaces:**
- Consume: `App\Models\ProductType` (Tarea 2).
- Produce:
  - Rutas `product-types.{index,create,store,edit,update,destroy}` sobre `/tipos-de-producto`, parámetro `productType`.
  - Prop compartida `auth.user.can.manageProducts` (bool) — la consumen la Tarea 4 y el sidebar.
  - `ProductTypePolicy` con `viewAny`/`create`/`update`/`delete`, todos Super+Admin.

- [ ] **Paso 1: Escribir la prueba que falla**

Crea `tests/Feature/ProductTypeControllerTest.php`:

```php
<?php

use App\Models\Product;
use App\Models\ProductType;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('lists product types for an admin', function () {
    ProductType::factory()->create(['name' => 'Splash']);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('product-types.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ProductTypes/Index')
            ->has('productTypes.data', 1)
            ->where('productTypes.data.0.name', 'Splash'));
});

it('counts how many products each type classifies', function () {
    $type = ProductType::factory()->create();
    Product::factory()->count(3)->for($type)->create();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('product-types.index'))
        ->assertInertia(fn (Assert $page) => $page->where('productTypes.data.0.products_count', 3));
});

it('creates a product type', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->post(route('product-types.store'), ['name' => 'Crema', 'is_active' => true])
        ->assertRedirect(route('product-types.index'))
        ->assertSessionHas('success');

    expect(ProductType::where('name', 'Crema')->exists())->toBeTrue();
});

it('updates and deletes a product type', function () {
    $admin = User::factory()->admin()->create();
    $type = ProductType::factory()->create(['name' => 'Cremas']);

    $this->actingAs($admin)
        ->patch(route('product-types.update', $type), ['name' => 'Crema', 'is_active' => false])
        ->assertRedirect(route('product-types.index'));

    expect($type->refresh()->name)->toBe('Crema')
        ->and($type->is_active)->toBeFalse();

    $this->actingAs($admin)->delete(route('product-types.destroy', $type))->assertRedirect();

    expect(ProductType::find($type->id))->toBeNull()
        ->and(ProductType::withTrashed()->find($type->id))->not->toBeNull();
});

// El indice unico de la tabla cuenta los borrados, asi que la validacion
// tambien: excluirlos dejaria pasar un nombre que la base rechaza con un 500
// en vez de un mensaje de formulario.
it('refuses a name already taken by a deleted type', function () {
    ProductType::factory()->create(['name' => 'Original'])->delete();

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('product-types.store'), ['name' => 'Original', 'is_active' => true])
        ->assertSessionHasErrors('name');
});

it('lets a type keep its own name when edited', function () {
    $type = ProductType::factory()->create(['name' => 'Original']);

    $this->actingAs(User::factory()->admin()->create())
        ->patch(route('product-types.update', $type), ['name' => 'Original', 'is_active' => true])
        ->assertSessionHasNoErrors();
});

it('keeps a vendedor out of product types', function () {
    $vendedor = User::factory()->vendedor()->create();
    $type = ProductType::factory()->create();

    $this->actingAs($vendedor)->get(route('product-types.index'))->assertForbidden();
    $this->actingAs($vendedor)->post(route('product-types.store'), ['name' => 'X'])->assertForbidden();
    $this->actingAs($vendedor)->patch(route('product-types.update', $type), ['name' => 'X'])->assertForbidden();
    $this->actingAs($vendedor)->delete(route('product-types.destroy', $type))->assertForbidden();
});

it('shares the manageProducts flag with the front end', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.user.can.manageProducts', true));

    $this->actingAs(User::factory()->vendedor()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.user.can.manageProducts', false));
});
```

- [ ] **Paso 2: Correr la prueba para verificar que falla**

Corre: `php artisan test tests/Feature/ProductTypeControllerTest.php`
Esperado: FALLA con «Route [product-types.index] not defined».

- [ ] **Paso 3: Escribir la policy y registrarla**

`app/Policies/ProductTypePolicy.php`:

```php
<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

class ProductTypePolicy
{
    private function isManager(User $actor): bool
    {
        return in_array($actor->role, [Role::Superadmin, Role::Admin], true);
    }

    public function viewAny(User $actor): bool
    {
        return $this->isManager($actor);
    }

    public function create(User $actor): bool
    {
        return $this->isManager($actor);
    }

    public function update(User $actor): bool
    {
        return $this->isManager($actor);
    }

    public function delete(User $actor): bool
    {
        return $this->isManager($actor);
    }
}
```

En `app/Providers/AppServiceProvider.php`, agrega el `use App\Models\ProductType;` y el `use App\Policies\ProductTypePolicy;` en orden alfabético, y dentro de `boot()`, después de la línea de `SupplyInventoryLogPolicy`:

```php
        Gate::policy(ProductType::class, ProductTypePolicy::class);
```

- [ ] **Paso 4: Escribir los dos FormRequests**

`app/Http/Requests/StoreProductTypeRequest.php`:

```php
<?php

namespace App\Http\Requests;

use App\Models\ProductType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', ProductType::class);
    }

    public function rules(): array
    {
        return [
            // Sin whereNull('deleted_at'): el indice unico de la tabla cuenta
            // los borrados, asi que excluirlos aqui dejaria pasar un nombre
            // que la base rechaza con un 500 en vez de un mensaje de campo.
            'name' => ['required', 'string', 'max:255', Rule::unique('product_types', 'name')],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return ['name.unique' => 'Ya existe un tipo de producto con ese nombre.'];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['is_active' => $this->boolean('is_active')]);
    }
}
```

`app/Http/Requests/UpdateProductTypeRequest.php`: idéntico, salvo `authorize()` y la regla `name`:

```php
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('productType'));
    }
```

```php
            'name' => ['required', 'string', 'max:255', Rule::unique('product_types', 'name')->ignore($this->route('productType'))],
```

- [ ] **Paso 5: Escribir el controlador y la ruta**

`app/Http/Controllers/ProductTypeController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductTypeRequest;
use App\Http\Requests\UpdateProductTypeRequest;
use App\Models\ProductType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProductTypeController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', ProductType::class);

        $search = trim((string) $request->string('search'));

        $productTypes = ProductType::query()
            ->withCount('products')
            ->when($search !== '', fn (Builder $q) => $q->where('name', 'like', "%{$search}%"))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (ProductType $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'is_active' => $t->is_active,
                'products_count' => $t->products_count,
            ]);

        return Inertia::render('ProductTypes/Index', [
            'productTypes' => $productTypes,
            'filters' => ['search' => $search],
            'can' => ['create' => $request->user()->can('create', ProductType::class)],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', ProductType::class);

        return Inertia::render('ProductTypes/Create');
    }

    public function store(StoreProductTypeRequest $request): RedirectResponse
    {
        ProductType::create($request->validated());

        return to_route('product-types.index')->with('success', 'Tipo de producto creado.');
    }

    public function edit(ProductType $productType): Response
    {
        $this->authorize('update', $productType);

        return Inertia::render('ProductTypes/Edit', [
            'productType' => [
                'id' => $productType->id,
                'name' => $productType->name,
                'is_active' => $productType->is_active,
            ],
        ]);
    }

    public function update(UpdateProductTypeRequest $request, ProductType $productType): RedirectResponse
    {
        $productType->update($request->validated());

        return to_route('product-types.index')->with('success', 'Tipo de producto actualizado.');
    }

    public function destroy(ProductType $productType): RedirectResponse
    {
        $this->authorize('delete', $productType);

        // Sin guardia de integridad: la FK es nullOnDelete, asi que los
        // productos que clasificaba quedan sin tipo pero siguen vendiendose.
        $productType->delete();

        return to_route('product-types.index')->with('success', 'Tipo de producto eliminado.');
    }
}
```

En `routes/web.php`, agrega el `use App\Http\Controllers\ProductTypeController;` en orden alfabético y, después del `Route::resource` de `categorias`:

```php
    Route::resource('tipos-de-producto', ProductTypeController::class)
        ->parameters(['tipos-de-producto' => 'productType'])
        ->names('product-types')
        ->except(['show']);
```

- [ ] **Paso 6: Compartir el gate `manageProducts`**

En `app/Http/Middleware/HandleInertiaRequests.php`, agrega `use App\Models\ProductType;` en orden alfabético y, dentro del arreglo `can`, después de `'manageSupplies'`:

```php
                        // Una sola bandera para las dos pantallas de catalogo
                        // (Productos y Tipos de producto): son los mismos roles
                        // y la misma seccion, y dos banderas que siempre se
                        // mueven juntas son dos sitios donde olvidar una.
                        'manageProducts' => $user->can('viewAny', ProductType::class),
```

- [ ] **Paso 7: Escribir el formulario y las tres páginas**

`resources/js/Components/ProductTypeForm.jsx`:

```jsx
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';

function Field({ id, label, error, children }) {
    return (
        <div className="space-y-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {error && <p role="alert" className="text-sm text-danger">{error}</p>}
        </div>
    );
}

export default function ProductTypeForm({ form, onSubmit, submitLabel, footer = null }) {
    const { data, setData, processing, errors } = form;

    return (
        <form onSubmit={onSubmit} className="space-y-6">
            <Field id="name" label="Nombre del tipo" error={errors.name}>
                <Input id="name" value={data.name} required autoFocus aria-invalid={Boolean(errors.name)} onChange={(e) => setData('name', e.target.value)} />
                <span className="text-xs text-muted-foreground">Original, Splash, Crema, Ambientador…</span>
            </Field>

            <div className="flex items-center gap-3">
                <Switch id="is_active" checked={data.is_active} onCheckedChange={(v) => setData('is_active', v)} />
                <Label htmlFor="is_active" className="font-normal">Tipo activo</Label>
            </div>

            <div className="flex flex-wrap items-center gap-3">
                <Button type="submit" disabled={processing}>
                    {processing && <Loader2 className="size-4 animate-spin" />}
                    {submitLabel}
                </Button>
                {footer}
            </div>
        </form>
    );
}
```

`resources/js/Pages/ProductTypes/Index.jsx` — copia [Categories/Index.jsx](../../../resources/js/Pages/Categories/Index.jsx) y cambia: el título a «Tipos de producto», el icono a `Tags` de lucide, la prop `categories` → `productTypes`, las rutas `categories.*` → `product-types.*`, y las columnas de la tabla a **Nombre · Productos · Estado · Acciones** (sin `price_per_oz`; la celda de conteo usa `type.products_count`). El texto del `ConfirmDialog`: título «¿Eliminar tipo de producto?», descripción `` `Se borra "${confirming.name}" del registro. Los productos que lo usaban quedan sin tipo.` ``.

`resources/js/Pages/ProductTypes/Create.jsx`:

```jsx
import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import ProductTypeForm from '@/Components/ProductTypeForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Create() {
    const form = useForm({ name: '', is_active: true });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('product-types.store'));
    };

    return (
        <AppLayout title="Nuevo tipo de producto" breadcrumbs={[{ label: 'Inventario' }, { label: 'Tipos de producto', href: route('product-types.index') }]}>
            <PageHeader title="Nuevo tipo de producto" />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <ProductTypeForm form={form} onSubmit={submit} submitLabel="Crear tipo" footer={<Button asChild variant="ghost"><Link href={route('product-types.index')}>Cancelar</Link></Button>} />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
```

`resources/js/Pages/ProductTypes/Edit.jsx`: igual que `Create.jsx`, con estas cuatro diferencias:

```jsx
export default function Edit({ productType }) {
    const form = useForm({ name: productType.name, is_active: productType.is_active });

    const submit = (e) => {
        e.preventDefault();
        form.patch(route('product-types.update', productType.id));
    };
    // title="Editar tipo de producto", PageHeader title="Editar tipo de producto",
    // submitLabel="Guardar cambios"
```

- [ ] **Paso 8: Agregar el enlace al sidebar**

En `resources/js/Components/AppSidebar.jsx`, agrega `Tags` a la lista de iconos importados de `lucide-react` (en orden alfabético), agrega `can.manageProducts` a la condición del grupo Inventario, y mete el enlace después de «Categorías»:

```jsx
                            {can.manageProducts && (
                                <NavLink href={route('product-types.index')} icon={Tags} label="Tipos de producto" active={isActive('/tipos-de-producto')} />
                            )}
```

La condición del grupo pasa a ser:

```jsx
                {(can.viewPerfumes || can.manageCategories || can.manageProducts || can.manageSupplies || can.viewStock || can.viewInventoryLogs) && (
```

- [ ] **Paso 9: Correr la prueba**

Corre: `php artisan test tests/Feature/ProductTypeControllerTest.php`
Esperado: PASA, 8 pruebas.

Corre: `php artisan test`
Esperado: PASA.

- [ ] **Paso 10: Commit**

```bash
git add app/Policies/ProductTypePolicy.php app/Http/Requests/StoreProductTypeRequest.php app/Http/Requests/UpdateProductTypeRequest.php app/Http/Controllers/ProductTypeController.php app/Providers/AppServiceProvider.php app/Http/Middleware/HandleInertiaRequests.php routes/web.php resources/js/Components/ProductTypeForm.jsx resources/js/Pages/ProductTypes resources/js/Components/AppSidebar.jsx tests/Feature/ProductTypeControllerTest.php
git commit -m "$(cat <<'EOF'
feat: catalogo de tipos de producto

Espejo de Categorias: el negocio extiende la clasificacion sin tocar
codigo. La unicidad del nombre cuenta tambien los borrados, porque el
indice unico de la tabla los cuenta: excluirlos dejaria pasar un nombre
que la base rechaza con un 500 en vez de un mensaje de formulario.

Trae el gate compartido manageProducts, que cubre las dos pantallas de
catalogo con una sola bandera.

Co-Authored-By: Claude Opus 5 <noreply@anthropic.com>
EOF
)"
```

---

### Tarea 4: Productos (CRUD con imagen y sidebar)

Espejo de Insumos, incluida la subida, el reemplazo y el borrado de la imagen.

**Files:**
- Crear: `app/Policies/ProductPolicy.php`
- Crear: `app/Http/Requests/StoreProductRequest.php`, `app/Http/Requests/UpdateProductRequest.php`
- Crear: `app/Http/Controllers/ProductController.php`
- Crear: `resources/js/Components/ProductForm.jsx`
- Crear: `resources/js/Pages/Products/Index.jsx`, `Create.jsx`, `Edit.jsx`
- Modificar: `app/Providers/AppServiceProvider.php` (registrar la policy)
- Modificar: `routes/web.php` (después del resource de `tipos-de-producto`)
- Modificar: `resources/js/Components/AppSidebar.jsx` (enlace «Productos», antes de «Tipos de producto»)
- Crear: `tests/Feature/ProductControllerTest.php`

**Interfaces:**
- Consume: `App\Models\Product`, `App\Models\ProductType` (Tarea 2); `auth.user.can.manageProducts` (Tarea 3).
- Produce:
  - Rutas `products.{index,create,store,edit,update,destroy}` sobre `/productos`, parámetro `product`.
  - `ProductPolicy` con `viewAny`/`create`/`update`/`delete`, todos Super+Admin.
  - Prop `typeOptions` con forma `array<int, array{value: int, label: string}>`, que reusan la Tarea 5 (filtro de stock) y la Tarea 6.

- [ ] **Paso 1: Escribir la prueba que falla**

Crea `tests/Feature/ProductControllerTest.php`:

```php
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

// Igual que en los tipos: el indice unico cuenta los borrados.
it('refuses a sku already taken by a deleted product', function () {
    $type = ProductType::factory()->create();
    Product::factory()->create(['sku' => 'ORI-001'])->delete();

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('products.store'), ['sku' => 'ORI-001', 'product_type_id' => $type->id, 'name' => 'X', 'price' => 1000, 'commission_per_unit' => 0])
        ->assertSessionHasErrors('sku');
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
    $this->actingAs($vendedor)->patch(route('products.update', $product), ['name' => 'X'])->assertForbidden();
    $this->actingAs($vendedor)->delete(route('products.destroy', $product))->assertForbidden();
});
```

- [ ] **Paso 2: Correr la prueba para verificar que falla**

Corre: `php artisan test tests/Feature/ProductControllerTest.php`
Esperado: FALLA con «Route [products.index] not defined».

- [ ] **Paso 3: Escribir la policy y registrarla**

`app/Policies/ProductPolicy.php`: idéntica a `ProductTypePolicy` del paso 3 de la Tarea 3, cambiando el nombre de la clase.

En `app/Providers/AppServiceProvider.php`, agrega los `use` de `App\Models\Product` y `App\Policies\ProductPolicy` en orden alfabético y, en `boot()`:

```php
        Gate::policy(Product::class, ProductPolicy::class);
```

- [ ] **Paso 4: Escribir los dos FormRequests**

`app/Http/Requests/StoreProductRequest.php`:

```php
<?php

namespace App\Http\Requests;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Product::class);
    }

    public function rules(): array
    {
        return [
            // Sin whereNull('deleted_at'): ver la nota de
            // StoreProductTypeRequest. La consecuencia asumida es que el SKU
            // de un producto borrado queda tomado; es visible y explicable,
            // mientras que un 500 no.
            'sku' => ['nullable', 'string', 'max:50', Rule::unique('products', 'sku')],
            'product_type_id' => ['required', 'integer', Rule::exists('product_types', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price' => ['required', 'numeric', 'gte:0', 'max:9999999999.99', 'decimal:0,2'],
            'commission_per_unit' => ['required', 'numeric', 'gte:0', 'max:9999999999.99', 'decimal:0,2'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'sku.unique' => 'Ya existe un producto con ese código.',
            'product_type_id.required' => 'Elige un tipo de producto.',
            'product_type_id.exists' => 'El tipo de producto seleccionado no está disponible.',
            'price.gte' => 'El precio no puede ser negativo.',
            'commission_per_unit.gte' => 'La comisión no puede ser negativa.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_active' => $this->boolean('is_active'),
            // Un SKU en blanco es "sin codigo", no la cadena vacia: sin esto,
            // dos productos sin codificar chocarian contra el indice unico.
            'sku' => trim((string) $this->input('sku')) === '' ? null : trim((string) $this->input('sku')),
        ]);
    }
}
```

`app/Http/Requests/UpdateProductRequest.php`: idéntico, con dos cambios:

```php
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('product'));
    }
```

```php
            'sku' => ['nullable', 'string', 'max:50', Rule::unique('products', 'sku')->ignore($this->route('product'))],
```

- [ ] **Paso 5: Escribir el controlador y la ruta**

`app/Http/Controllers/ProductController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Product;
use App\Models\ProductType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Product::class);

        $search = trim((string) $request->string('search'));
        $typeId = (int) $request->integer('type');

        $products = Product::query()
            ->with('productType:id,name')
            // El SKU es el codigo que mira una persona y el que queda impreso:
            // buscar por el tiene que funcionar igual que buscar por nombre.
            ->when($search !== '', fn (Builder $q) => $q->where(
                fn (Builder $inner) => $inner->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%")
            ))
            ->when($typeId > 0, fn (Builder $q) => $q->where('product_type_id', $typeId))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Product $p) => $this->present($p));

        return Inertia::render('Products/Index', [
            'products' => $products,
            'filters' => ['search' => $search, 'type' => $typeId ?: null],
            'typeOptions' => $this->typeOptions(),
            'stats' => [
                'products' => Product::count(),
                'commissioned' => Product::where('commission_per_unit', '>', 0)->count(),
                'inactive' => Product::where('is_active', false)->count(),
            ],
            'can' => ['create' => $request->user()->can('create', Product::class)],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Product::class);

        return Inertia::render('Products/Create', ['typeOptions' => $this->typeOptions()]);
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        $data = $request->safe()->except('image');

        if ($request->hasFile('image')) {
            $data['image_path'] = $request->file('image')->store('products', 'public');
        }

        Product::create($data);

        return to_route('products.index')->with('success', 'Producto creado.');
    }

    public function edit(Product $product): Response
    {
        $this->authorize('update', $product);

        return Inertia::render('Products/Edit', [
            'product' => $this->present($product),
            'typeOptions' => $this->typeOptions(),
        ]);
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        $data = $request->safe()->except('image');

        if ($request->hasFile('image')) {
            if ($product->image_path !== null) {
                Storage::disk('public')->delete($product->image_path);
            }
            $data['image_path'] = $request->file('image')->store('products', 'public');
        }

        $product->update($data);

        return to_route('products.index')->with('success', 'Producto actualizado.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $this->authorize('delete', $product);

        if ($product->image_path !== null) {
            Storage::disk('public')->delete($product->image_path);
        }

        $product->delete();

        return to_route('products.index')->with('success', 'Producto eliminado.');
    }

    /**
     * Los tipos que el formulario ofrece y el filtro usa.
     *
     * Solo los activos: un tipo apagado sigue clasificando lo que ya
     * clasificaba, pero no se le asigna a nada nuevo.
     *
     * @return array<int, array{value: int, label: string}>
     */
    private function typeOptions(): array
    {
        return ProductType::query()->active()->orderBy('name')->get(['id', 'name'])
            ->map(fn (ProductType $t): array => ['value' => $t->id, 'label' => $t->name])
            ->all();
    }

    /** @return array<string, mixed> */
    private function present(Product $p): array
    {
        return [
            'id' => $p->id,
            'sku' => $p->sku,
            'product_type_id' => $p->product_type_id,
            'type' => $p->productType?->name,
            'name' => $p->name,
            'description' => $p->description,
            'price' => (float) $p->price,
            'commission_per_unit' => (float) $p->commission_per_unit,
            'image_url' => $p->image_path === null ? null : Storage::disk('public')->url($p->image_path),
            'is_active' => $p->is_active,
        ];
    }
}
```

En `routes/web.php`, agrega el `use App\Http\Controllers\ProductController;` en orden alfabético y, **antes** del resource de `tipos-de-producto`:

```php
    Route::resource('productos', ProductController::class)
        ->parameters(['productos' => 'product'])
        ->names('products')
        ->except(['show']);
```

- [ ] **Paso 6: Escribir el formulario del producto**

`resources/js/Components/ProductForm.jsx`:

```jsx
import { Loader2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import SupplyImage from '@/Components/SupplyImage';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Switch } from '@/Components/ui/switch';
import { Textarea } from '@/Components/ui/textarea';

function Field({ id, label, error, hint, children }) {
    return (
        <div className="space-y-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            {error && <p role="alert" className="text-sm text-danger">{error}</p>}
        </div>
    );
}

export default function ProductForm({ form, onSubmit, submitLabel, typeOptions, currentImageUrl = null, footer = null }) {
    const { data, setData, processing, errors } = form;
    const [preview, setPreview] = useState(null);

    useEffect(() => {
        if (!data.image) {
            setPreview(null);
            return;
        }
        const url = URL.createObjectURL(data.image);
        setPreview(url);
        return () => URL.revokeObjectURL(url);
    }, [data.image]);

    return (
        <form onSubmit={onSubmit} className="space-y-6">
            {/* Container query, no viewport: el sidebar de 17rem hace que sm:
                mienta sobre el ancho real de esta tarjeta. */}
            <div className="@container">
                <div className="grid gap-6 @md:grid-cols-2">
                    <Field id="name" label="Nombre" error={errors.name}>
                        <Input id="name" value={data.name} required autoFocus aria-invalid={Boolean(errors.name)} onChange={(e) => setData('name', e.target.value)} />
                    </Field>

                    <Field id="sku" label="Código o SKU" error={errors.sku} hint="Opcional. Se puede buscar por él en el POS.">
                        <Input id="sku" value={data.sku} aria-invalid={Boolean(errors.sku)} onChange={(e) => setData('sku', e.target.value)} />
                    </Field>
                </div>
            </div>

            <Field id="product_type_id" label="Tipo de producto" error={errors.product_type_id}>
                <Select value={data.product_type_id ? String(data.product_type_id) : ''} onValueChange={(v) => setData('product_type_id', v)}>
                    <SelectTrigger id="product_type_id" aria-invalid={Boolean(errors.product_type_id)}><SelectValue placeholder="Elige un tipo" /></SelectTrigger>
                    <SelectContent>
                        {typeOptions.map((o) => <SelectItem key={o.value} value={String(o.value)}>{o.label}</SelectItem>)}
                    </SelectContent>
                </Select>
            </Field>

            <Field id="description" label="Descripción" error={errors.description}>
                <Textarea id="description" rows={3} value={data.description} aria-invalid={Boolean(errors.description)} onChange={(e) => setData('description', e.target.value)} />
            </Field>

            <div className="@container">
                <div className="grid gap-6 @md:grid-cols-2">
                    <Field id="price" label="Precio" error={errors.price}>
                        <Input id="price" type="number" min="0" step="0.01" inputMode="decimal" value={data.price} required aria-invalid={Boolean(errors.price)} onChange={(e) => setData('price', e.target.value)} />
                    </Field>

                    <Field
                        id="commission_per_unit"
                        label="Comisión por unidad"
                        error={errors.commission_per_unit}
                        hint="Solo se le paga a vendedores con salario fijo. En comisión pura ya va dentro del porcentaje sobre las ventas. Deja 0 si este producto no comisiona."
                    >
                        <Input id="commission_per_unit" type="number" min="0" step="0.01" inputMode="decimal" value={data.commission_per_unit} required aria-invalid={Boolean(errors.commission_per_unit)} onChange={(e) => setData('commission_per_unit', e.target.value)} />
                    </Field>
                </div>
            </div>

            <Field id="image" label="Imagen" error={errors.image} hint="JPG, PNG o WEBP hasta 2 MB.">
                <div className="flex items-center gap-3">
                    <SupplyImage url={preview ?? currentImageUrl} alt={data.name} className="size-16" />
                    <Input id="image" type="file" accept="image/jpeg,image/png,image/webp" onChange={(e) => setData('image', e.target.files?.[0] ?? null)} />
                </div>
            </Field>

            <div className="flex items-center gap-3">
                <Switch id="is_active" checked={data.is_active} onCheckedChange={(v) => setData('is_active', v)} />
                <Label htmlFor="is_active" className="font-normal">Producto activo</Label>
            </div>

            <div className="flex flex-wrap items-center gap-3">
                <Button type="submit" disabled={processing}>
                    {processing && <Loader2 className="size-4 animate-spin" />}
                    {submitLabel}
                </Button>
                {footer}
            </div>
        </form>
    );
}
```

- [ ] **Paso 7: Escribir las tres páginas**

`resources/js/Pages/Products/Index.jsx` — copia [Supplies/Index.jsx](../../../resources/js/Pages/Supplies/Index.jsx) y cambia:

- Título «Productos», icono `Package`, botón «Nuevo producto» → `route('products.create')`.
- Prop `supplies` → `products`, rutas `supplies.*` → `products.*`.
- El filtro por tipo usa `typeOptions` de forma `{value: number, label: string}`, así que el `SelectItem` va con `value={String(t.value)}` y el `onValueChange` manda `v === 'todos' ? '' : v`.
- `Supplies/Index.jsx` no importa `StatCard`, así que agrégalo: `import StatCard from '@/Components/StatCard';`, y a los iconos de `lucide-react` súmale `HandCoins` y `PackageX`.
- Encima de la `Card`, una fila de `StatCard` dentro de un `@container`:

```jsx
            <div className="@container">
                <div className="grid gap-4 @md:grid-cols-2 @3xl:grid-cols-3">
                    <StatCard label="Productos" value={stats.products} icon={Package} tone="primary" />
                    <StatCard label="Con comisión" value={stats.commissioned} icon={HandCoins} tone="secondary" />
                    <StatCard label="Inactivos" value={stats.inactive} icon={PackageX} tone="warning" />
                </div>
            </div>
```

- Columnas de la tabla: **(imagen) · Nombre · SKU · Tipo · Precio · Comisión/u · Estado · Acciones**. La celda de comisión:

```jsx
<TableCell className="text-right font-medium tabular-nums">
    {product.commission_per_unit > 0 ? formatCurrency(product.commission_per_unit) : '—'}
</TableCell>
```

- El `ListSearch` con `placeholder="Buscar por nombre o código"` y `label="Buscar productos"`.
- El `ConfirmDialog`: título «¿Eliminar producto?», descripción `` `Se borra "${confirming.name}" del catálogo. Las ventas que ya lo incluyen no cambian.` ``.

`resources/js/Pages/Products/Create.jsx`:

```jsx
import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import ProductForm from '@/Components/ProductForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Create({ typeOptions }) {
    const form = useForm({
        sku: '',
        product_type_id: typeOptions[0] ? String(typeOptions[0].value) : '',
        name: '',
        description: '',
        price: '',
        commission_per_unit: '0',
        image: null,
        is_active: true,
    });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('products.store'), { forceFormData: true });
    };

    return (
        <AppLayout title="Nuevo producto" breadcrumbs={[{ label: 'Inventario' }, { label: 'Productos', href: route('products.index') }]}>
            <PageHeader title="Nuevo producto" />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <ProductForm form={form} typeOptions={typeOptions} onSubmit={submit} submitLabel="Crear producto" footer={<Button asChild variant="ghost"><Link href={route('products.index')}>Cancelar</Link></Button>} />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
```

`resources/js/Pages/Products/Edit.jsx`: igual, con estos cambios:

```jsx
export default function Edit({ product, typeOptions }) {
    const form = useForm({
        _method: 'patch', // multipart no admite PATCH nativo; Laravel lo lee del cuerpo
        sku: product.sku ?? '',
        product_type_id: product.product_type_id ? String(product.product_type_id) : '',
        name: product.name,
        description: product.description ?? '',
        price: String(product.price),
        commission_per_unit: String(product.commission_per_unit),
        image: null,
        is_active: product.is_active,
    });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('products.update', product.id), { forceFormData: true });
    };
    // title="Editar producto", PageHeader title="Editar producto",
    // currentImageUrl={product.image_url}, submitLabel="Guardar cambios"
```

- [ ] **Paso 8: Agregar el enlace al sidebar**

En `resources/js/Components/AppSidebar.jsx`, añade el enlace **antes** del de «Tipos de producto» (cada catálogo queda junto a su clasificador). El icono `Package` ya no está importado; agrégalo en orden alfabético:

```jsx
                            {can.manageProducts && (
                                <NavLink href={route('products.index')} icon={Package} label="Productos" active={isActive('/productos')} />
                            )}
```

- [ ] **Paso 9: Correr las pruebas**

Corre: `php artisan test tests/Feature/ProductControllerTest.php`
Esperado: PASA, 11 pruebas.

Corre: `php artisan test`
Esperado: PASA.

- [ ] **Paso 10: Commit**

```bash
git add app/Policies/ProductPolicy.php app/Http/Requests/StoreProductRequest.php app/Http/Requests/UpdateProductRequest.php app/Http/Controllers/ProductController.php app/Providers/AppServiceProvider.php routes/web.php resources/js/Components/ProductForm.jsx resources/js/Pages/Products resources/js/Components/AppSidebar.jsx tests/Feature/ProductControllerTest.php
git commit -m "$(cat <<'EOF'
feat: catalogo de productos terminados

Nombre, SKU, tipo, descripcion, precio, comision por unidad e imagen,
con el patron de subida, reemplazo y borrado de Insumos. El buscador
mira nombre y codigo, porque el SKU es lo que queda impreso.

El campo de comision lleva la nota de que solo aplica a vendedores con
salario fijo: sin ella, quien lo configure creeria que tambien le
promete algo al de comision pura, y lo descubriria discutiendo un
desprendible.

Co-Authored-By: Claude Opus 5 <noreply@anthropic.com>
EOF
)"
```

---

### Tarea 5: Stock de productos (reabastecer y ajustar)

Espejo de `RestockSupply` / `AdjustSupplyInventory`, con la tercera pestaña de `StockTabs` y el tercer caso de `AdjustStockDialog`.

**Files:**
- Crear: `app/Actions/RestockProduct.php`, `app/Actions/AdjustProductInventory.php`
- Crear: `app/Policies/ProductInventoryItemPolicy.php`
- Crear: `app/Http/Requests/RestockProductRequest.php`, `app/Http/Requests/AdjustProductInventoryRequest.php`
- Crear: `app/Http/Controllers/ProductInventoryController.php`, `app/Http/Controllers/ProductRestockController.php`, `app/Http/Controllers/ProductInventoryAdjustmentController.php`
- Crear: `resources/js/Components/RestockProductDialog.jsx`
- Crear: `resources/js/Pages/ProductInventory/Index.jsx`
- Modificar: `app/Providers/AppServiceProvider.php`
- Modificar: `routes/web.php` (junto a las rutas `/stock/insumos/*`)
- Modificar: `resources/js/Components/StockTabs.jsx:3-6` (tercera pestaña)
- Modificar: `resources/js/Components/AdjustStockDialog.jsx:10-16` (tercer `kind`)
- Crear: `tests/Feature/ProductInventoryTest.php`

**Interfaces:**
- Consume: `ProductInventoryItem`, `ProductInventoryLog`, `Product` (Tarea 2); `typeOptions` (Tarea 4).
- Produce:
  - `RestockProduct::add(int $branchId, int $productId, int $quantity, int $actorId): ProductInventoryItem` — suma.
  - `AdjustProductInventory::handle(int $branchId, int $productId, int $quantity, string $reason, int $actorId): ProductInventoryItem` — fija la cantidad absoluta.
  - Rutas `product-inventory.index` (`/stock/productos`), `product-inventory.restock` (POST), `product-inventory.adjust` (POST).
  - `ProductInventoryItemPolicy` con `viewAny` (todos), `restock` (los tres roles, Vendedor atado a su sucursal), `adjust` (solo Super+Admin).
  - `AdjustStockDialog` acepta `kind="product"` con `item={{ name, product_id }}`.

- [ ] **Paso 1: Escribir la prueba que falla**

Crea `tests/Feature/ProductInventoryTest.php`:

```php
<?php

use App\Actions\AdjustProductInventory;
use App\Actions\RestockProduct;
use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductInventoryItem;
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
```

- [ ] **Paso 2: Correr la prueba para verificar que falla**

Corre: `php artisan test tests/Feature/ProductInventoryTest.php`
Esperado: FALLA con «Class "App\Actions\RestockProduct" not found».

- [ ] **Paso 3: Escribir las dos acciones**

`app/Actions/RestockProduct.php`:

```php
<?php

namespace App\Actions;

use App\Models\ProductInventoryItem;
use App\Models\ProductInventoryLog;
use Illuminate\Support\Facades\DB;

class RestockProduct
{
    /**
     * Suma unidades al stock de un producto en una sucursal, con un
     * movimiento inmutable. Espejo de RestockSupply; el indice unico
     * (branch_id, product_id) es el respaldo contra una fila duplicada.
     */
    public function add(int $branchId, int $productId, int $quantity, int $actorId): ProductInventoryItem
    {
        return DB::transaction(function () use ($branchId, $productId, $quantity, $actorId) {
            $item = ProductInventoryItem::query()
                ->where('branch_id', $branchId)
                ->where('product_id', $productId)
                ->lockForUpdate()
                ->first();

            $item ??= ProductInventoryItem::create([
                'branch_id' => $branchId,
                'product_id' => $productId,
                'quantity' => 0,
            ]);

            $before = (int) $item->quantity;
            $after = $before + $quantity;

            $item->update(['quantity' => $after]);

            ProductInventoryLog::create([
                'product_inventory_item_id' => $item->id,
                'user_id' => $actorId,
                'quantity_before' => $before,
                'quantity_after' => $after,
            ]);

            return $item;
        });
    }
}
```

`app/Actions/AdjustProductInventory.php`:

```php
<?php

namespace App\Actions;

use App\Models\ProductInventoryItem;
use App\Models\ProductInventoryLog;
use Illuminate\Support\Facades\DB;

class AdjustProductInventory
{
    /**
     * Fija el stock de un producto en una cifra absoluta (reconciliar el
     * fisico contra el sistema). Escribe un movimiento inmutable con el
     * motivo. Puede bajar la cantidad, a diferencia de RestockProduct, que
     * solo suma.
     */
    public function handle(int $branchId, int $productId, int $quantity, string $reason, int $actorId): ProductInventoryItem
    {
        return DB::transaction(function () use ($branchId, $productId, $quantity, $reason, $actorId) {
            $item = ProductInventoryItem::query()
                ->where('branch_id', $branchId)
                ->where('product_id', $productId)
                ->lockForUpdate()
                ->first();

            $item ??= ProductInventoryItem::create([
                'branch_id' => $branchId,
                'product_id' => $productId,
                'quantity' => 0,
            ]);

            $before = (int) $item->quantity;

            $item->update(['quantity' => $quantity]);

            ProductInventoryLog::create([
                'product_inventory_item_id' => $item->id,
                'user_id' => $actorId,
                'quantity_before' => $before,
                'quantity_after' => $quantity,
                'note' => $reason,
            ]);

            return $item;
        });
    }
}
```

- [ ] **Paso 4: Escribir la policy y registrarla**

`app/Policies/ProductInventoryItemPolicy.php`: copia [SupplyInventoryItemPolicy.php](../../../app/Policies/SupplyInventoryItemPolicy.php) cambiando solo el nombre de la clase. Los tres métodos (`viewAny`, `restock`, `adjust`) quedan idénticos.

En `app/Providers/AppServiceProvider.php`, agrega los `use` y:

```php
        Gate::policy(ProductInventoryItem::class, ProductInventoryItemPolicy::class);
```

- [ ] **Paso 5: Escribir los dos FormRequests**

`app/Http/Requests/RestockProductRequest.php`:

```php
<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Models\ProductInventoryItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RestockProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('restock', ProductInventoryItem::class);
    }

    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('is_active', true)->whereNull('deleted_at')],
            // Entero: las unidades no se parten. 2,5 frascos no existe.
            'quantity' => ['required', 'integer', 'gt:0', 'max:1000000'],
        ];
    }

    /**
     * Un Vendedor solo reabastece su propia sucursal. Se pisa la sucursal
     * enviada con la suya antes de validar, para que una peticion armada a
     * mano no pueda tocar otra. Admin y Super conservan la que mandaron.
     */
    protected function prepareForValidation(): void
    {
        if ($this->user()->role === Role::Vendedor) {
            $this->merge(['branch_id' => $this->user()->branch_id]);
        }
    }

    public function messages(): array
    {
        return [
            'quantity.gt' => 'Ingresa una cantidad mayor a cero.',
            'quantity.integer' => 'Las unidades no se parten: ingresa un número entero.',
        ];
    }
}
```

`app/Http/Requests/AdjustProductInventoryRequest.php`:

```php
<?php

namespace App\Http\Requests;

use App\Models\ProductInventoryItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdjustProductInventoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('adjust', ProductInventoryItem::class);
    }

    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->whereNull('deleted_at')],
            // La cantidad nueva, absoluta. Cero es valido: contar el fisico y
            // encontrar que no queda ninguno es un ajuste legitimo. No se
            // admite negativa a mano: el stock solo baja de cero vendiendo.
            'quantity' => ['required', 'integer', 'gte:0', 'max:1000000'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required' => 'Escribe el motivo del ajuste.',
            'quantity.integer' => 'Las unidades no se parten: ingresa un número entero.',
        ];
    }
}
```

- [ ] **Paso 6: Escribir los tres controladores y las rutas**

`app/Http/Controllers/ProductInventoryController.php`: copia [SupplyInventoryController.php](../../../app/Http/Controllers/SupplyInventoryController.php) y cambia el `join` a `products`, el filtro de tipo a `products.product_type_id`, la vista a `ProductInventory/Index`, y la presentación de cada fila:

```php
<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Branch;
use App\Models\ProductInventoryItem;
use App\Models\ProductType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ProductInventoryController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', ProductInventoryItem::class);

        $actor = $request->user();
        $canSwitchBranch = in_array($actor->role, [Role::Superadmin, Role::Admin], true);

        $branches = $canSwitchBranch
            ? Branch::active()->orderBy('name')->get(['id', 'name'])
            : Branch::active()->whereKey($actor->branch_id)->get(['id', 'name']);

        $requested = (int) $request->integer('branch');
        $selectedBranch = $canSwitchBranch
            ? ($branches->firstWhere('id', $requested) ?? $branches->first())
            : $branches->first();

        $typeId = (int) $request->integer('type');

        $items = collect();
        $stats = ['products' => 0, 'out_of_stock' => 0, 'negative' => 0];

        if ($selectedBranch !== null) {
            $base = ProductInventoryItem::query()
                ->join('products', 'products.id', '=', 'product_inventory_items.product_id')
                ->where('product_inventory_items.branch_id', $selectedBranch->id)
                // El join del query builder no arrastra el global scope, asi
                // que un producto borrado seguiria contando aqui aunque
                // ->with('product') (Eloquent, con scope) lo resuelva a null.
                ->whereNull('products.deleted_at')
                ->when($typeId > 0, fn ($q) => $q->where('products.product_type_id', $typeId));

            // "Sin stock" es <= 0 —nada vendible— y se solapa a proposito con
            // "Negativos" (< 0), igual que en Extractos e Insumos.
            $stats = [
                'products' => (clone $base)->count(),
                'out_of_stock' => (clone $base)->where('product_inventory_items.quantity', '<=', 0)->count(),
                'negative' => (clone $base)->where('product_inventory_items.quantity', '<', 0)->count(),
            ];

            $items = (clone $base)
                ->select('product_inventory_items.*')
                ->with('product.productType:id,name')
                ->orderBy('products.name')
                ->paginate(15)
                ->withQueryString()
                ->through(fn (ProductInventoryItem $item) => [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'name' => $item->product?->name,
                    'sku' => $item->product?->sku,
                    'type' => $item->product?->productType?->name,
                    'image_url' => $item->product?->image_path === null ? null : Storage::disk('public')->url($item->product->image_path),
                    'quantity' => (int) $item->quantity,
                    'is_negative' => (int) $item->quantity < 0,
                ]);
        }

        return Inertia::render('ProductInventory/Index', [
            'branches' => $branches->values(),
            'selectedBranchId' => $selectedBranch?->id,
            'items' => $items,
            'stats' => $stats,
            'filters' => ['type' => $typeId ?: null],
            'typeOptions' => ProductType::query()->active()->orderBy('name')->get(['id', 'name'])
                ->map(fn (ProductType $t): array => ['value' => $t->id, 'label' => $t->name])->all(),
            'canSwitchBranch' => $canSwitchBranch,
            'can' => [
                'restock' => $actor->can('restock', ProductInventoryItem::class),
                'adjust' => $actor->can('adjust', ProductInventoryItem::class),
            ],
        ]);
    }
}
```

`app/Http/Controllers/ProductRestockController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Actions\RestockProduct;
use App\Http\Requests\RestockProductRequest;
use Illuminate\Http\RedirectResponse;

class ProductRestockController extends Controller
{
    public function store(RestockProductRequest $request, RestockProduct $restocker): RedirectResponse
    {
        $data = $request->validated();
        $restocker->add((int) $data['branch_id'], (int) $data['product_id'], (int) $data['quantity'], $request->user()->id);

        return back()->with('success', 'Reabastecimiento registrado.');
    }
}
```

`app/Http/Controllers/ProductInventoryAdjustmentController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Actions\AdjustProductInventory;
use App\Http\Requests\AdjustProductInventoryRequest;
use Illuminate\Http\RedirectResponse;

class ProductInventoryAdjustmentController extends Controller
{
    public function store(AdjustProductInventoryRequest $request, AdjustProductInventory $adjuster): RedirectResponse
    {
        $data = $request->validated();
        $adjuster->handle((int) $data['branch_id'], (int) $data['product_id'], (int) $data['quantity'], $data['reason'], $request->user()->id);

        return back()->with('success', 'Ajuste registrado.');
    }
}
```

En `routes/web.php`, agrega los tres `use` en orden alfabético y, después de la línea de `supply-inventory-logs.index`:

```php
    Route::get('/stock/productos', [ProductInventoryController::class, 'index'])->name('product-inventory.index');
    Route::post('/stock/productos/reabastecer', [ProductRestockController::class, 'store'])->name('product-inventory.restock');
    Route::post('/stock/productos/ajustar', [ProductInventoryAdjustmentController::class, 'store'])->name('product-inventory.adjust');
```

- [ ] **Paso 7: Extender `StockTabs` y `AdjustStockDialog`**

En `resources/js/Components/StockTabs.jsx`, la constante pasa a:

```jsx
const TABS = [
    { key: 'extractos', label: 'Extractos', route: 'inventory.index' },
    { key: 'insumos', label: 'Insumos', route: 'supply-inventory.index' },
    { key: 'productos', label: 'Productos', route: 'product-inventory.index' },
];
```

En `resources/js/Components/AdjustStockDialog.jsx`, reemplaza el bloque de las líneas 9–16 por:

```jsx
// kind: 'extract' | 'supply' | 'product'
export default function AdjustStockDialog({ kind, branchId, item, onClose }) {
    const CONFIG = {
        extract: { routeName: 'inventory.adjust', idField: 'perfume_id', step: '0.01', unit: 'oz' },
        supply: { routeName: 'supply-inventory.adjust', idField: 'supply_id', step: '0.001', unit: item.unit_abbr },
        // Las unidades no se parten: step entero y sin abreviatura de unidad.
        product: { routeName: 'product-inventory.adjust', idField: 'product_id', step: '1', unit: 'unidades' },
    };

    const { routeName, idField, step, unit } = CONFIG[kind];
    const idValue = item[idField];
```

El resto del componente queda igual: `useForm({ branch_id: branchId, [idField]: idValue, quantity: '', reason: '' })` y abajo.

- [ ] **Paso 8: Escribir el diálogo de reabastecer y la pantalla**

`resources/js/Components/RestockProductDialog.jsx`:

```jsx
import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';

export default function RestockProductDialog({ branchId, product, onClose }) {
    const form = useForm({ branch_id: branchId, product_id: product?.product_id, quantity: '' });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('product-inventory.restock'), { preserveScroll: true, onSuccess: () => onClose() });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Reabastecer</DialogTitle>
                    <DialogDescription>{product?.name} — actual {product?.quantity} unidades.</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4" id="restock-product-form">
                    <div className="space-y-2">
                        <Label htmlFor="quantity">Unidades a sumar</Label>
                        <Input id="quantity" type="number" step="1" min="1" inputMode="numeric" value={form.data.quantity} autoFocus required aria-invalid={Boolean(form.errors.quantity)} onChange={(e) => form.setData('quantity', e.target.value)} />
                        {form.errors.quantity && <p role="alert" className="text-sm text-danger">{form.errors.quantity}</p>}
                    </div>
                </form>
                <DialogFooter>
                    <Button variant="ghost" type="button" onClick={onClose} disabled={form.processing}>Cancelar</Button>
                    <Button type="submit" form="restock-product-form" disabled={form.processing}>
                        {form.processing && <Loader2 className="size-4 animate-spin" />}Sumar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
```

`resources/js/Pages/ProductInventory/Index.jsx` — copia [SupplyInventory/Index.jsx](../../../resources/js/Pages/SupplyInventory/Index.jsx) y cambia:

- Título «Stock de Productos», descripción «Unidades de cada producto terminado en la sucursal.»
- `StockTabs active="productos"`, ruta del selector de sucursal y del filtro → `product-inventory.index`.
- Las `StatCard`: `stats.products` con etiqueta «Productos», más «Sin stock» y «Negativos».
- Envuelve la rejilla de `StatCard` en `<div className="@container">` con `grid gap-4 @md:grid-cols-2 @3xl:grid-cols-3`, en vez del `sm:grid-cols-3` del original.
- El `SelectItem` del filtro de tipo usa `value={String(t.value)}`; la opción de todos, `value="todos"` con etiqueta «Todos los tipos».
- Columnas: **(imagen) · Nombre · SKU · Tipo · Unidades · Acciones**. La celda de cantidad:

```jsx
<TableCell className="text-right tabular-nums">
    <span className={item.is_negative ? 'text-danger' : ''}>{item.quantity}</span>
</TableCell>
```

- Los dos diálogos del final:

```jsx
            {restocking && <RestockProductDialog branchId={selectedBranchId} product={restocking} onClose={() => setRestocking(null)} />}
            {adjusting && <AdjustStockDialog kind="product" branchId={selectedBranchId} item={{ name: adjusting.name, product_id: adjusting.product_id }} onClose={() => setAdjusting(null)} />}
```

- [ ] **Paso 9: Correr las pruebas**

Corre: `php artisan test tests/Feature/ProductInventoryTest.php`
Esperado: PASA, 7 pruebas.

Corre: `php artisan test`
Esperado: PASA.

- [ ] **Paso 10: Commit**

```bash
git add app/Actions/RestockProduct.php app/Actions/AdjustProductInventory.php app/Policies/ProductInventoryItemPolicy.php app/Http/Requests/RestockProductRequest.php app/Http/Requests/AdjustProductInventoryRequest.php app/Http/Controllers/ProductInventoryController.php app/Http/Controllers/ProductRestockController.php app/Http/Controllers/ProductInventoryAdjustmentController.php app/Providers/AppServiceProvider.php routes/web.php resources/js/Components/RestockProductDialog.jsx resources/js/Components/StockTabs.jsx resources/js/Components/AdjustStockDialog.jsx resources/js/Pages/ProductInventory tests/Feature/ProductInventoryTest.php
git commit -m "$(cat <<'EOF'
feat: stock de productos por sucursal

Reabastecer suma; ajustar fija la cantidad absoluta con motivo
obligatorio y puede bajar. Cada toque escribe un movimiento inmutable,
y las cantidades son enteras porque las unidades no se parten.

AdjustStockDialog gana un tercer kind en vez de reusarse tal cual: el
componente tenia cableados exactamente dos, con su ruta, su campo de id
y su step.

Co-Authored-By: Claude Opus 5 <noreply@anthropic.com>
EOF
)"
```

---

### Tarea 6: Movimientos de productos

Paridad con extractos e insumos. Solo Superadmin, como manda la matriz de acceso.

**Files:**
- Crear: `app/Policies/ProductInventoryLogPolicy.php`
- Crear: `app/Http/Controllers/ProductInventoryLogController.php`
- Crear: `resources/js/Pages/ProductInventory/Logs.jsx`
- Modificar: `app/Providers/AppServiceProvider.php`
- Modificar: `routes/web.php`
- Modificar: `resources/js/Components/MovementTabs.jsx:3-6`
- Crear: `tests/Feature/ProductInventoryLogTest.php`

**Interfaces:**
- Consume: `ProductInventoryLog` (Tarea 2); `RestockProduct` (Tarea 5, para sembrar movimientos en la prueba).
- Produce: ruta `product-inventory-logs.index` (`/stock/productos/movimientos`); `ProductInventoryLogPolicy::viewAny` (solo Superadmin).

- [ ] **Paso 1: Escribir la prueba que falla**

Crea `tests/Feature/ProductInventoryLogTest.php`:

```php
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
```

- [ ] **Paso 2: Correr la prueba para verificar que falla**

Corre: `php artisan test tests/Feature/ProductInventoryLogTest.php`
Esperado: FALLA con «Route [product-inventory-logs.index] not defined».

- [ ] **Paso 3: Escribir la policy y registrarla**

`app/Policies/ProductInventoryLogPolicy.php`:

```php
<?php

namespace App\Policies;

use App\Models\User;

class ProductInventoryLogPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isSuperadmin();
    }
}
```

En `app/Providers/AppServiceProvider.php`, agrega los `use` y:

```php
        Gate::policy(ProductInventoryLog::class, ProductInventoryLogPolicy::class);
```

- [ ] **Paso 4: Escribir el controlador y la ruta**

`app/Http/Controllers/ProductInventoryLogController.php`: copia [SupplyInventoryLogController.php](../../../app/Http/Controllers/SupplyInventoryLogController.php) cambiando el modelo, el filtro `supply` → `product`, las relaciones y la vista:

```php
<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductInventoryLog;
use App\Models\User;
use App\Support\BusinessDay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

class ProductInventoryLogController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', ProductInventoryLog::class);

        // Sin $request->validate(): redirige y pierde los demas filtros en
        // cualquier GET de Inertia. Mismo criterio que las otras bitacoras.
        $validator = Validator::make($request->query(), [
            'branch' => ['nullable', 'integer'],
            'product' => ['nullable', 'integer'],
            'user' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], [
            'to.after_or_equal' => 'La fecha "Hasta" no puede ser anterior a "Desde".',
            'from.date_format' => 'Ingresa una fecha válida en "Desde".',
            'to.date_format' => 'Ingresa una fecha válida en "Hasta".',
        ]);

        $fieldErrors = $validator->errors();

        $valid = fn (string $key): ?string => $fieldErrors->has($key) ? null : $request->query($key);

        $branchId = (int) ($valid('branch') ?? 0);
        $productId = (int) ($valid('product') ?? 0);
        $userId = (int) ($valid('user') ?? 0);
        [$from, $to] = BusinessDay::range($valid('from'), $valid('to'));

        $logs = ProductInventoryLog::query()
            ->with(['user:id,name', 'item.branch:id,name', 'item.product:id,name'])
            ->when($branchId > 0, fn ($q) => $q->whereHas('item', fn ($i) => $i->where('branch_id', $branchId)))
            ->when($productId > 0, fn ($q) => $q->whereHas('item', fn ($i) => $i->where('product_id', $productId)))
            ->when($userId > 0, fn ($q) => $q->where('product_inventory_logs.user_id', $userId))
            ->when($from !== null, fn ($q) => $q->where('product_inventory_logs.created_at', '>=', $from))
            ->when($to !== null, fn ($q) => $q->where('product_inventory_logs.created_at', '<=', $to))
            ->latest('product_inventory_logs.created_at')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (ProductInventoryLog $log) => [
                'id' => $log->id,
                'user' => $log->user?->name ?? 'Usuario eliminado',
                'branch' => $log->item->branch?->name ?? 'Sucursal eliminada',
                'product' => $log->item->product?->name ?? 'Producto eliminado',
                'quantity_before' => (int) $log->quantity_before,
                'quantity_after' => (int) $log->quantity_after,
                'note' => $log->note,
                'created_at' => $log->created_at->toIso8601String(),
            ]);

        return Inertia::render('ProductInventory/Logs', [
            'logs' => $logs,
            'filters' => [
                'branch' => $branchId ?: null,
                'product' => $productId ?: null,
                'user' => $userId ?: null,
                'from' => $request->query('from') ?: null,
                'to' => $request->query('to') ?: null,
            ],
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'products' => Product::orderBy('name')->get(['id', 'name']),
            'users' => User::query()->active()->orderBy('name')->get(['id', 'name']),
            'today' => BusinessDay::today(),
            'filterErrors' => Inertia::always(
                collect($fieldErrors->messages())->map(fn (array $messages) => $messages[0])->all()
            ),
        ]);
    }
}
```

En `routes/web.php`, después de `product-inventory.adjust`:

```php
    Route::get('/stock/productos/movimientos', [ProductInventoryLogController::class, 'index'])->name('product-inventory-logs.index');
```

- [ ] **Paso 5: Extender `MovementTabs` y escribir la pantalla**

En `resources/js/Components/MovementTabs.jsx`:

```jsx
const TABS = [
    { key: 'extractos', label: 'Extractos', route: 'inventory-logs.index' },
    { key: 'insumos', label: 'Insumos', route: 'supply-inventory-logs.index' },
    { key: 'productos', label: 'Productos', route: 'product-inventory-logs.index' },
];
```

`resources/js/Pages/ProductInventory/Logs.jsx` — copia [SupplyInventory/Logs.jsx](../../../resources/js/Pages/SupplyInventory/Logs.jsx) y cambia:

- `export default function Logs({ logs, filters, branches, products, users, today, filterErrors })`
- `PageHeader title="Movimientos de productos"`, descripción «Cada reabastecimiento, ajuste y venta deducida: quién, cuándo y cuánto. Solo lectura.»
- `MovementTabs active="productos"`, `LogFilters routeName="product-inventory-logs.index"`.
- El segundo select: `{ key: 'product', label: 'Filtrar por producto', allLabel: 'Todos los productos', options: products }`.
- Encabezado de columna «Insumo» → «Producto», y la celda `{log.product}`.
- Las celdas de cantidad son enteras, así que no usan `formatQuantity`: `{log.quantity_before}` y `{log.quantity_after}` (esta última conserva el `text-danger` cuando es negativa). Quita `formatQuantity` del `import` si queda sin uso.

- [ ] **Paso 6: Correr las pruebas**

Corre: `php artisan test tests/Feature/ProductInventoryLogTest.php`
Esperado: PASA, 4 pruebas.

Corre: `php artisan test`
Esperado: PASA.

- [ ] **Paso 7: Commit**

```bash
git add app/Policies/ProductInventoryLogPolicy.php app/Http/Controllers/ProductInventoryLogController.php app/Providers/AppServiceProvider.php routes/web.php resources/js/Components/MovementTabs.jsx resources/js/Pages/ProductInventory/Logs.jsx tests/Feature/ProductInventoryLogTest.php
git commit -m "$(cat <<'EOF'
feat: bitacora de movimientos de productos

Paridad con extractos e insumos, y solo para Superadmin como manda la
matriz de acceso. La prosa del spec nombraba tres policies pero su
matriz exige cuatro: esta es la que faltaba.

Co-Authored-By: Claude Opus 5 <noreply@anthropic.com>
EOF
)"
```

---

### Tarea 7: `CycleSales` y `Sale::summariesByUser()`

La nómina deja de preguntar un número y pasa a preguntar tres. Van juntos en un objeto de valor: pasarlos como parámetros sueltos a `Earnings::for()` es invitar a que alguien los cruce.

**Files:**
- Crear: `app/Support/CycleSales.php`
- Modificar: `app/Models/Sale.php:65-88` (reemplazar `subtotalsByUser()` por `summariesByUser()`)
- Modificar: `tests/Feature/PayrollSalesTest.php` (8 llamados)
- Crear: `tests/Feature/CycleSalesTest.php`

**Interfaces:**
- Consume: `SaleProductItem` (Tarea 2), `PayCycle::bounds()`.
- Produce:
  - `App\Support\CycleSales` — `readonly float $salesTotal`, `readonly int $commissionedUnits`, `readonly float $productCommission`; `CycleSales::empty(): self`.
  - `Sale::summariesByUser(string $cycle, ?int $userId = null): Collection<int, CycleSales>`, indexada por id de vendedor. **`Sale::subtotalsByUser()` deja de existir.**

- [ ] **Paso 1: Escribir la prueba que falla**

Crea `tests/Feature/CycleSalesTest.php`:

```php
<?php

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleProductItem;
use App\Models\User;
use App\Support\CycleSales;

/** Una venta del vendedor con una linea de producto congelada. */
function productSale(User $seller, float $subtotal, string $createdAt, int $quantity, float $unitPrice, float $commissionPerUnit): void
{
    sellerSale($seller, $subtotal, $createdAt);

    SaleProductItem::factory()->create([
        'sale_id' => Sale::query()->where('user_id', $seller->id)->latest('id')->value('id'),
        'product_id' => Product::factory()->create()->id,
        'quantity' => $quantity,
        'unit_price' => $unitPrice,
        'commission_per_unit' => $commissionPerUnit,
        'line_total' => round($quantity * $unitPrice, 2),
    ]);
}

it('gives an empty summary its own identity', function () {
    $empty = CycleSales::empty();

    expect($empty->salesTotal)->toBe(0.0)
        ->and($empty->commissionedUnits)->toBe(0)
        ->and($empty->productCommission)->toBe(0.0);
});

it('adds up sales, commissioned units and product commission per seller', function () {
    $seller = User::factory()->vendedor()->create();

    productSale($seller, 2200000, '2026-07-10 15:00:00', 3, 200000, 20000);
    productSale($seller, 500000, '2026-07-20 15:00:00', 2, 150000, 10000);

    $summary = Sale::summariesByUser('2026-07')->get($seller->id);

    expect($summary->salesTotal)->toBe(2700000.0)
        ->and($summary->commissionedUnits)->toBe(5)
        ->and($summary->productCommission)->toBe(80000.0);
});

// El desprendible dice "12 unidades -> $84.000". Si contara las unidades que
// no comisionan, los dos numeros se contradirian.
it('counts only the units whose frozen commission is above zero', function () {
    $seller = User::factory()->vendedor()->create();

    productSale($seller, 1000000, '2026-07-10 15:00:00', 4, 200000, 0);
    productSale($seller, 400000, '2026-07-11 15:00:00', 2, 200000, 20000);

    $summary = Sale::summariesByUser('2026-07')->get($seller->id);

    expect($summary->commissionedUnits)->toBe(2)
        ->and($summary->productCommission)->toBe(40000.0);
});

it('ignores sales from another cycle', function () {
    $seller = User::factory()->vendedor()->create();

    productSale($seller, 1000000, '2026-06-28 15:00:00', 1, 200000, 20000);
    productSale($seller, 2000000, '2026-07-02 15:00:00', 2, 200000, 20000);

    expect(Sale::summariesByUser('2026-07')->get($seller->id)->productCommission)->toBe(40000.0)
        ->and(Sale::summariesByUser('2026-06')->get($seller->id)->productCommission)->toBe(20000.0);
});

it('returns a summary with zero product figures for a seller who sold no products', function () {
    $seller = User::factory()->vendedor()->create();
    sellerSale($seller, 900000, '2026-07-15 15:00:00');

    $summary = Sale::summariesByUser('2026-07')->get($seller->id);

    expect($summary->salesTotal)->toBe(900000.0)
        ->and($summary->commissionedUnits)->toBe(0)
        ->and($summary->productCommission)->toBe(0.0);
});

it('leaves a seller with no sales out of the map', function () {
    $seller = User::factory()->vendedor()->create();

    expect(Sale::summariesByUser('2026-07')->get($seller->id))->toBeNull();
});

it('narrows to one seller when asked', function () {
    $ana = User::factory()->vendedor()->create();
    $beto = User::factory()->vendedor()->create();

    productSale($ana, 1000000, '2026-07-10 15:00:00', 1, 200000, 20000);
    productSale($beto, 2000000, '2026-07-10 15:00:00', 1, 200000, 20000);

    $only = Sale::summariesByUser('2026-07', $ana->id);

    expect($only)->toHaveCount(1)
        ->and($only->get($ana->id)->salesTotal)->toBe(1000000.0);
});
```

- [ ] **Paso 2: Correr la prueba para verificar que falla**

Corre: `php artisan test tests/Feature/CycleSalesTest.php`
Esperado: FALLA con «Class "App\Support\CycleSales" not found».

- [ ] **Paso 3: Escribir el objeto de valor**

`app/Support/CycleSales.php`:

```php
<?php

namespace App\Support;

/**
 * Las tres cifras que la nomina necesita de un vendedor en un ciclo.
 *
 * Van juntas y no como parametros sueltos de Earnings::for() porque tres
 * numeros del mismo orden de magnitud en fila son tres numeros que alguien
 * va a cruzar sin que el compilador diga nada.
 */
final class CycleSales
{
    public function __construct(
        /** Todo lo vendido, en subtotales: decantados y productos. */
        public readonly float $salesTotal,
        /** Unidades de productos que si comisionan (comision congelada > 0). */
        public readonly int $commissionedUnits,
        /** Suma de cantidad x comision congelada. */
        public readonly float $productCommission,
    ) {}

    /**
     * Un ciclo sin nada vendido.
     *
     * Existe para que un vendedor sin ventas y uno con ventas en cero
     * recorran exactamente el mismo camino: sin esto, cada consumidor
     * inventaria su propio null y tarde o temprano uno de ellos lo trataria
     * distinto.
     */
    public static function empty(): self
    {
        return new self(0.0, 0, 0.0);
    }
}
```

- [ ] **Paso 4: Reemplazar `subtotalsByUser()` por `summariesByUser()`**

En `app/Models/Sale.php`, borra el método `subtotalsByUser()` completo y pon en su lugar:

```php
    /**
     * Lo que vendio cada vendedor dentro de un ciclo, con las tres cifras que
     * la nomina necesita.
     *
     * Comisiona el subtotal y no el total: el recargo del medio de pago es un
     * costo del cobro, no valor vendido.
     *
     * Devuelve el mapa completo agrupado por usuario en vez de un total por
     * vendedor porque la pantalla de nomina los necesita todos a la vez, y un
     * metodo por modelo la volveria N+1 desde el primer dia.
     *
     * Las unidades se cuentan solo donde la comision congelada es mayor que
     * cero, para que el desprendible pueda decir "12 unidades -> $84.000" sin
     * que los dos numeros se contradigan. El conteo va con CASE WHEN y no con
     * FILTER porque la aplicacion corre sobre PostgreSQL y las pruebas sobre
     * SQLite.
     *
     * @return Collection<int, CycleSales>
     */
    public static function summariesByUser(string $cycle, ?int $userId = null): Collection
    {
        [$from, $to] = PayCycle::bounds($cycle);

        $totals = static::query()
            ->selectRaw('user_id, SUM(subtotal) as aggregate')
            ->whereBetween('created_at', [$from, $to])
            ->when($userId !== null, fn (Builder $query) => $query->where('user_id', $userId))
            ->groupBy('user_id')
            ->pluck('aggregate', 'user_id');

        $products = SaleProductItem::query()
            ->join('sales', 'sales.id', '=', 'sale_product_items.sale_id')
            ->selectRaw('sales.user_id as user_id')
            ->selectRaw('SUM(CASE WHEN sale_product_items.commission_per_unit > 0 THEN sale_product_items.quantity ELSE 0 END) as units')
            ->selectRaw('SUM(sale_product_items.quantity * sale_product_items.commission_per_unit) as commission')
            ->whereBetween('sales.created_at', [$from, $to])
            ->when($userId !== null, fn (Builder $query) => $query->where('sales.user_id', $userId))
            ->groupBy('sales.user_id')
            ->get()
            ->keyBy('user_id');

        // Se recorre $totals y no la union de las dos claves: toda linea de
        // producto cuelga de una venta, y esa venta ya trajo su subtotal en
        // el mismo rango de fechas. Las claves de $products son siempre un
        // subconjunto de las de $totals.
        return $totals->mapWithKeys(fn ($total, $id): array => [
            (int) $id => new CycleSales(
                (float) $total,
                (int) ($products->get($id)?->units ?? 0),
                round((float) ($products->get($id)?->commission ?? 0), 2),
            ),
        ]);
    }
```

Y agrega el `use App\Support\CycleSales;` a la cabecera del archivo, junto al `use App\Support\PayCycle;` que ya está.

- [ ] **Paso 5: Actualizar `PayrollSalesTest`**

En `tests/Feature/PayrollSalesTest.php`, cambia los ocho llamados. El patrón es `Sale::subtotalsByUser($c)->get($id)` → `Sale::summariesByUser($c)->get($id)?->salesTotal`, y donde antes se esperaba `toBeNull()` sobre el total, ahora se espera sobre el resumen entero:

| Línea | Antes | Después |
|---|---|---|
| 17 | `->get($seller->id))->toBe(50000.0)` | `->get($seller->id)?->salesTotal)->toBe(50000.0)` |
| 18 | `->get($seller->id))->toBeNull()` | `->get($seller->id))->toBeNull()` (sin cambio) |
| 31 | `->get($seller->id))->toBeNull()` | sin cambio |
| 32 | `->get($seller->id))->toBe(50000.0)` | `->get($seller->id)?->salesTotal)->toBe(50000.0)` |
| 41 | `$totals = Sale::subtotalsByUser('2026-07');` | `$totals = Sale::summariesByUser('2026-07');` |
| 53 | `$totals = Sale::subtotalsByUser('2026-07', $ana->id);` | `$totals = Sale::summariesByUser('2026-07', $ana->id);` |
| 72 | `->get($seller->id))->toBe(100000.0)` | `->get($seller->id)?->salesTotal)->toBe(100000.0)` |
| 76 | `expect(Sale::subtotalsByUser('2026-01'))->toBeEmpty()` | `expect(Sale::summariesByUser('2026-01'))->toBeEmpty()` |

Después de tocar las líneas 41 y 53, revisa cómo se usa `$totals` más abajo en esas dos pruebas: si comparan un monto (`$totals->get($x)`), agrégales `?->salesTotal`. Corre la prueba para confirmarlo en vez de adivinar.

- [ ] **Paso 6: Correr las pruebas**

Corre: `php artisan test tests/Feature/CycleSalesTest.php tests/Feature/PayrollSalesTest.php`
Esperado: PASA, 7 + las que ya tenía `PayrollSalesTest`.

El resto de la suite sigue **roja** en este punto: `PayrollController`, `DashboardController`, `RegisterPayrollPayment` y `PayrollDemoSeeder` todavía llaman a `subtotalsByUser()`. Los arregla la Tarea 8, que es la que cierra el cambio. Confírmalo:

Corre: `php artisan test`
Esperado: FALLA con «Call to undefined method App\Models\Sale::subtotalsByUser()».

- [ ] **Paso 7: No hay commit todavía**

Esta tarea y la 8 son un solo cambio partido en dos para poder revisarlo por mitades. El commit va al final de la Tarea 8, con todo en verde. No commitees aquí.

---

### Tarea 8: `Earnings::for()` con `CycleSales` y sus cinco consumidores

La regla del negocio, y el único sitio donde vive: al de comisión pura el producto le sube el volumen sobre el cual comisiona y nada más; al de salario fijo le pagan además la comisión por unidad, y el producto también le ayuda a parar los topes.

**Files:**
- Modificar: `app/Support/Earnings.php:29-101`
- Modificar: `app/Http/Controllers/PayrollController.php:45,75-80,138-151`
- Modificar: `app/Http/Controllers/DashboardController.php:107-113,173-176`
- Modificar: `app/Actions/RegisterPayrollPayment.php:43-44`
- Modificar: `database/seeders/PayrollDemoSeeder.php:282-283`
- Modificar: `tests/Unit/EarningsTest.php` (9 llamados)
- Modificar: `tests/Feature/CycleSalesTest.php` (una prueba más)
- Crear: `tests/Feature/PayrollProductCommissionTest.php`

**Interfaces:**
- Consume: `CycleSales`, `Sale::summariesByUser()` (Tarea 7).
- Produce: `Earnings::for(CompensationProfile $profile, CycleSales $sales): array` — **la misma forma de arreglo que hoy**: `sales_total`, `base_salary`, `commission_total`, `total`, `breakdown`. Ninguna tabla de nómina cambia, ni el desprendible, ni el Excel.

- [ ] **Paso 1: Escribir las pruebas que fallan**

En `tests/Unit/EarningsTest.php`, agrega el `use App\Support\CycleSales;` a la cabecera y, debajo del helper `profile()`, este segundo helper:

```php
/** Azucar para no repetir new CycleSales(...) en cada prueba. */
function sales(float $total, int $units = 0, float $commission = 0): CycleSales
{
    return new CycleSales($total, $units, $commission);
}
```

Después, envuelve el segundo argumento de los nueve `Earnings::for(...)` que ya existen: `15000000` → `sales(15000000)`, `0` → `sales(0)`, `12000000` → `sales(12000000)`, y así con todos. Ninguna de esas pruebas cambia su valor esperado: sin productos, la aritmética es la de hoy.

Y agrega al final del archivo los tres ejemplos que fijan la regla, más los dos casos de borde:

```php
// ---------------------------------------------------------------------
// Los tres ejemplos que fijan la regla de la comision por producto.
// ---------------------------------------------------------------------

// Uno: salario fijo con topes fijos acumulables. Vendio $16.000.000 en
// decantados y un producto de $200.000 que comisiona $20.000. El frasco
// entra al total que mide los topes, asi que ayuda a pararlos.
it('adds the product commission and lets the product help reach fixed tiers', function () {
    $result = Earnings::for(
        profile(
            CompensationType::Fixed,
            ['base_salary' => 1000000, 'tier_type' => CommissionType::Fixed],
            [[10000000, 100000], [15000000, 150000]],
        ),
        sales(16200000, 1, 20000),
    );

    expect($result['base_salary'])->toBe(1000000.0)
        ->and($result['commission_total'])->toBe(270000.0)
        ->and($result['total'])->toBe(1270000.0)
        ->and($result['breakdown'])->toHaveCount(4)
        ->and($result['breakdown'][1]['concepto'])->toBe('Comisión por productos')
        ->and($result['breakdown'][1]['detalle'])->toBe('1 unidad')
        ->and($result['breakdown'][1]['monto'])->toBe(20000.0)
        ->and($result['breakdown'][2]['concepto'])->toBe('Tope alcanzado')
        ->and($result['breakdown'][3]['detalle'])->toBe('Ventas ≥ $15.000.000');
});

// Dos: salario fijo con tope porcentual. Los $200.000 del frasco estan
// dentro del excedente, asi que ese tramo paga dos veces: los $20.000 por
// unidad y $10.000 mas por el 5%. Es intencional y coherente con el tope
// fijo, donde el producto tambien ayuda a alcanzarlo y ademas paga sus
// unidades.
it('pays the product commission on top of the percent tier', function () {
    $result = Earnings::for(
        profile(
            CompensationType::Fixed,
            ['base_salary' => 1000000, 'tier_type' => CommissionType::Percent],
            [[15000000, 5]],
        ),
        sales(16200000, 1, 20000),
    );

    expect($result['commission_total'])->toBe(80000.0)
        ->and($result['total'])->toBe(1080000.0)
        ->and($result['breakdown'])->toHaveCount(3)
        ->and($result['breakdown'][1]['concepto'])->toBe('Comisión por productos')
        ->and($result['breakdown'][2]['concepto'])->toBe('Comisión sobre el excedente')
        ->and($result['breakdown'][2]['detalle'])->toBe('5,00% sobre $1.200.000')
        ->and($result['breakdown'][2]['monto'])->toBe(60000.0);
});

// Tres: comision pura. Los $20.000 no se pagan, ya van dentro del 10%. El
// producto le sube el volumen sobre el cual comisiona, y eso es todo lo que
// le da.
it('never pays a product commission on pure commission', function () {
    $result = Earnings::for(
        profile(CompensationType::Commission, ['commission_rate' => 10]),
        sales(2200000, 1, 20000),
    );

    expect($result['commission_total'])->toBe(220000.0)
        ->and($result['total'])->toBe(220000.0)
        ->and($result['breakdown'])->toHaveCount(1)
        ->and($result['breakdown'][0]['concepto'])->toBe('Comisión sobre ventas')
        ->and($result['breakdown'][0]['detalle'])->toBe('10,00% sobre $2.200.000');
});

// Una linea de $0 sugiere un error de calculo donde solo faltaron ventas.
// Misma postura que la linea del excedente.
it('emits no product line when the commission is zero', function () {
    $result = Earnings::for(
        profile(CompensationType::Fixed, ['base_salary' => 1200000]),
        sales(3000000, 0, 0),
    );

    expect($result['breakdown'])->toHaveCount(1)
        ->and($result['breakdown'][0]['concepto'])->toBe('Salario base')
        ->and($result['total'])->toBe(1200000.0);
});

it('says "unidades" in the plural and counts them', function () {
    $result = Earnings::for(
        profile(CompensationType::Fixed, ['base_salary' => 1400000]),
        sales(5000000, 12, 84000),
    );

    expect($result['breakdown'][1]['detalle'])->toBe('12 unidades')
        ->and($result['breakdown'][1]['monto'])->toBe(84000.0)
        ->and($result['commission_total'])->toBe(84000.0);
});
```

- [ ] **Paso 2: Correr la prueba para verificar que falla**

Corre: `php artisan test tests/Unit/EarningsTest.php`
Esperado: FALLA con un `TypeError` — `Earnings::for()` espera `float` y recibe `CycleSales`.

- [ ] **Paso 3: Reescribir `Earnings::for()`**

En `app/Support/Earnings.php`, agrega `use App\Support\CycleSales;`… no hace falta: `CycleSales` vive en el mismo namespace `App\Support`. Reemplaza la firma y el cuerpo del método:

```php
    /**
     * @return array{
     *     sales_total: float,
     *     base_salary: float,
     *     commission_total: float,
     *     total: float,
     *     breakdown: array<int, array{concepto: string, detalle: ?string, monto: float}>
     * }
     */
    public static function for(CompensationProfile $profile, CycleSales $sales): array
    {
        $salesTotal = $sales->salesTotal;
        $breakdown = [];
        $base = 0.0;
        $commission = 0.0;

        if ($profile->type === CompensationType::Commission) {
            $rate = (float) $profile->commission_rate;
            $commission = round($salesTotal * $rate / 100, 2);

            $breakdown[] = [
                'concepto' => 'Comisión sobre ventas',
                'detalle' => self::percent($rate).' sobre '.self::money($salesTotal),
                'monto' => $commission,
            ];

            // Y nada mas: al de comision pura no se le paga la comision por
            // unidad del producto. Su porcentaje sobre el volumen ya cubre esa
            // venta, porque el producto ya esta dentro de $salesTotal.
        } else {
            $base = round((float) $profile->base_salary, 2);
            $breakdown[] = ['concepto' => 'Salario base', 'detalle' => null, 'monto' => $base];

            // La comision por producto va antes de los topes, y suma al mismo
            // commission_total: ese campo sigue significando "todo lo que no
            // es salario base", asi que payroll_payments no necesita columnas
            // nuevas ni el desprendible campos nuevos.
            $productCommission = round($sales->productCommission, 2);

            // Sin comision no se emite linea: una de $0 sugiere un error de
            // calculo donde solo faltaron ventas. Misma postura que el
            // excedente de abajo.
            if ($productCommission > 0) {
                $commission = $productCommission;
                $units = $sales->commissionedUnits;

                $breakdown[] = [
                    'concepto' => 'Comisión por productos',
                    'detalle' => $units === 1 ? '1 unidad' : "{$units} unidades",
                    'monto' => $productCommission,
                ];
            }

            // Ordena aqui tambien, ademas de en la relacion: un perfil armado
            // en memoria (pruebas, o un futuro consumidor) no pasa por el
            // orderBy de tiers(), y el calculo acumulativo depende del orden.
            $tiers = $profile->tiers->sortBy(fn (CommissionTier $tier): float => (float) $tier->threshold_amount)->values();

            if ($profile->tier_type === CommissionType::Percent) {
                $tier = $tiers->first();

                if ($tier !== null) {
                    // El producto tambien entra aqui: su valor esta dentro de
                    // $salesTotal, asi que engorda el excedente. Ese tramo
                    // paga dos veces —por unidad y por porcentaje— y es
                    // intencional: es el mismo trato que en el tope fijo.
                    $excess = max(0.0, $salesTotal - (float) $tier->threshold_amount);

                    if ($excess > 0) {
                        $rate = (float) $tier->reward_value;
                        $tierCommission = round($excess * $rate / 100, 2);
                        // Suma, no asigna: si asignara, borraria la comision
                        // por productos que ya esta acumulada arriba.
                        $commission = round($commission + $tierCommission, 2);

                        $breakdown[] = [
                            'concepto' => 'Comisión sobre el excedente',
                            'detalle' => self::percent($rate).' sobre '.self::money($excess),
                            'monto' => $tierCommission,
                        ];
                    }
                }
            } elseif ($profile->tier_type === CommissionType::Fixed) {
                foreach ($tiers as $tier) {
                    $threshold = (float) $tier->threshold_amount;

                    if ($salesTotal < $threshold) {
                        continue;
                    }

                    // Acumulables: quien llega al segundo tope cobra tambien
                    // el primero.
                    $reward = round((float) $tier->reward_value, 2);
                    $commission = round($commission + $reward, 2);

                    $breakdown[] = [
                        'concepto' => 'Tope alcanzado',
                        'detalle' => 'Ventas ≥ '.self::money($threshold),
                        'monto' => $reward,
                    ];
                }
            }
        }

        return [
            'sales_total' => round($salesTotal, 2),
            'base_salary' => $base,
            'commission_total' => $commission,
            'total' => round($base + $commission, 2),
            'breakdown' => $breakdown,
        ];
    }
```

Actualiza también el docblock de la clase, que hoy dice «un esquema de pago y un total de ventas»: cámbialo a «un esquema de pago y lo que se vendió en el ciclo».

- [ ] **Paso 4: Correr la prueba de la aritmética**

Corre: `php artisan test tests/Unit/EarningsTest.php`
Esperado: PASA, 14 pruebas — los tres ejemplos dan $1.270.000, $1.080.000 y $220.000.

- [ ] **Paso 5: Actualizar `PayrollController`**

Tres cambios en `app/Http/Controllers/PayrollController.php`:

Línea 45:

```php
        $sales = Sale::summariesByUser($cycle);
```

En el `map` de `rows` (líneas 75–80), el segundo argumento de `openRow()`:

```php
                        : $this->openRow(
                            $seller->compensationProfile,
                            $sales->get($seller->id) ?? CycleSales::empty(),
                            $cycle,
                            $isOpen,
                            in_array($cycle, $owed->get($seller->id, []), true),
                        )),
```

Y la firma y el cuerpo de `openRow()` (líneas 138–151):

```php
    private function openRow(
        ?CompensationProfile $profile,
        CycleSales $sales,
        string $cycle,
        bool $isOpen,
        bool $isOwed,
    ): array {
        $earnings = $profile === null ? null : Earnings::for($profile, $sales);

        return [
            'scheme' => $profile?->type->label(),
            'scheme_tone' => $profile?->type->tone(),
            'sales_total' => $sales->salesTotal,
```

El resto de `openRow()` (el `match` del estado, `can_pay`, `payment`) no cambia. Agrega `use App\Support\CycleSales;` a la cabecera.

- [ ] **Paso 6: Actualizar `DashboardController`**

Dos cambios en `app/Http/Controllers/DashboardController.php`. En `earnings()` (líneas 107–113):

```php
        $cycle = PayCycle::current();
        $sales = Sale::summariesByUser($cycle, $user->id)->get($user->id) ?? CycleSales::empty();

        return [
            ...Earnings::for($profile, $sales),
            'cycle_label' => PayCycle::label($cycle),
            'type' => $profile->type->value,
            'next_tier' => $this->nextTier($profile, $sales->salesTotal),
            'pending' => $this->pendingForSeller($user, $profile),
        ];
```

`nextTier()` no cambia: sigue recibiendo un `float`, porque mide el avance contra los topes y el producto ya está dentro de ese total.

En `pendingForSeller()` (líneas 173–176):

```php
                'total' => Earnings::for(
                    $profile,
                    Sale::summariesByUser($cycle, $user->id)->get($user->id) ?? CycleSales::empty(),
                )['total'],
```

Agrega `use App\Support\CycleSales;` a la cabecera.

El widget del vendedor no necesita nada más: ya pinta el desglose que le llega, así que la línea de productos aparece sola.

- [ ] **Paso 7: Actualizar `RegisterPayrollPayment`**

En `app/Actions/RegisterPayrollPayment.php`, líneas 43–44:

```php
        $sales = Sale::summariesByUser($cycle, $seller->id)->get($seller->id) ?? CycleSales::empty();
        $earnings = Earnings::for($profile, $sales);
```

Agrega `use App\Support\CycleSales;` a la cabecera. Nada más cambia: `$earnings` sigue teniendo las mismas cinco claves, y `PayrollPayment::create()` sigue guardando las mismas columnas.

- [ ] **Paso 8: Actualizar `PayrollDemoSeeder`**

En `database/seeders/PayrollDemoSeeder.php`, líneas 282–283:

```php
            $sales = Sale::summariesByUser($cycle, $seller->id)->get($seller->id) ?? CycleSales::empty();
            $calculated = Earnings::for($profile, $sales)['total'];
```

Agrega `use App\Support\CycleSales;` a la cabecera.

- [ ] **Paso 9a: Escribir la prueba de que la comisión queda congelada**

Agrega al final de `tests/Feature/CycleSalesTest.php`:

```php
// El mismo defecto que nomina-ciclo-congelado vino a cerrar: si la nomina
// preguntara el commission_per_unit de hoy, subirlo reescribiria lo que se
// reclama de un mes ya trabajado.
it('does not restate a past cycle when the catalog commission goes up', function () {
    $seller = User::factory()->vendedor()->create();
    productSale($seller, 2000000, '2026-07-10 15:00:00', 2, 200000, 20000);

    $before = Sale::summariesByUser('2026-07')->get($seller->id)->productCommission;

    Product::query()->update(['commission_per_unit' => 50000]);

    expect(Sale::summariesByUser('2026-07')->get($seller->id)->productCommission)->toBe($before)
        ->and($before)->toBe(40000.0);
});
```

- [ ] **Paso 9b: Escribir la prueba de que el pago congela la línea nueva**

Crea `tests/Feature/PayrollProductCommissionTest.php`:

```php
<?php

use App\Actions\RegisterPayrollPayment;
use App\Enums\CommissionType;
use App\Enums\CompensationType;
use App\Models\CommissionTier;
use App\Models\CompensationProfile;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleProductItem;
use App\Models\User;

/** Un vendedor con salario fijo, un tope fijo y ventas del ciclo pasado. */
function sellerWithProducts(): array
{
    $seller = User::factory()->vendedor()->create();

    $profile = CompensationProfile::create([
        'user_id' => $seller->id,
        'type' => CompensationType::Fixed,
        'base_salary' => 1000000,
        'tier_type' => CommissionType::Fixed,
    ]);
    CommissionTier::create([
        'compensation_profile_id' => $profile->id,
        'threshold_amount' => 10000000,
        'reward_value' => 100000,
    ]);

    $cycle = '2026-06';
    sellerSale($seller, 16000000, "{$cycle}-10 15:00:00");

    SaleProductItem::create([
        'sale_id' => Sale::query()->where('user_id', $seller->id)->latest('id')->value('id'),
        'product_id' => Product::factory()->create()->id,
        'quantity' => 1,
        'unit_price' => 200000,
        'commission_per_unit' => 20000,
        'line_total' => 200000,
    ]);

    return [$seller, $cycle];
}

it('freezes the product commission line into the payment', function () {
    [$seller, $cycle] = sellerWithProducts();
    $admin = User::factory()->admin()->create();

    $payment = app(RegisterPayrollPayment::class)->handle($admin, $seller, $cycle, 1120000, null);

    expect((float) $payment->calculated_amount)->toBe(1120000.0)
        ->and((float) $payment->commission_total)->toBe(120000.0)
        ->and(collect($payment->breakdown)->pluck('concepto'))->toContain('Comisión por productos')
        ->and(collect($payment->breakdown)->firstWhere('concepto', 'Comisión por productos')['detalle'])->toBe('1 unidad');
});

// El mismo principio que nomina-ciclo-congelado: la tabla no puede
// contradecir al desprendible que ya circulo.
it('does not restate a paid cycle when the catalog commission goes up', function () {
    [$seller, $cycle] = sellerWithProducts();
    $admin = User::factory()->admin()->create();

    $payment = app(RegisterPayrollPayment::class)->handle($admin, $seller, $cycle, 1120000, null);

    Product::query()->update(['commission_per_unit' => 90000]);

    expect((float) $payment->refresh()->calculated_amount)->toBe(1120000.0);
});

it('prints the new line on the pay stub and still exports the report', function () {
    [$seller, $cycle] = sellerWithProducts();
    $admin = User::factory()->admin()->create();

    $payment = app(RegisterPayrollPayment::class)->handle($admin, $seller, $cycle, 1120000, null);

    $this->actingAs($admin)
        ->get(route('payroll-payments.stub', $payment))
        ->assertOk();

    $this->actingAs($admin)
        ->get(route('payroll-payments.export'))
        ->assertOk();
});
```

Sobre el monto esperado: salario $1.000.000 + comisión por producto $20.000 + tope de $100.000 (las ventas del ciclo son $16.000.000, muy por encima del umbral de $10.000.000) = **$1.120.000**. Si el pago se rechaza pidiendo justificación, es que la aritmética no dio eso: revisa `Earnings::for()` antes de tocar la cifra de la prueba.

El ciclo `2026-06` tiene que estar cerrado para que `RegisterPayrollPayment` lo acepte. Si la fecha de hoy hiciera que siga abierto, envuelve las pruebas en `travelTo()` como hacen las de `PayrollPaymentTest`; mira cómo lo resuelve ese archivo antes de improvisar.

- [ ] **Paso 10: Correr la suite completa**

Corre: `php artisan test`
Esperado: PASA. Es el punto donde el cambio de la Tarea 7 queda cerrado.

Si algo sigue rojo, busca llamados que se hayan quedado atrás:

```bash
grep -rn "subtotalsByUser" app database tests
```

Esperado: sin resultados fuera de `docs/`.

- [ ] **Paso 11: Verificar el desprendible y el Excel a mano**

Corre: `php artisan migrate:fresh --seed --seeder=Database\\Seeders\\PayrollDemoSeeder`

Abre `/pagos`, descarga un desprendible en PDF de un vendedor con salario fijo y confirma que la tabla de conceptos se imprime completa. Descarga el Excel desde `/pagos/exportar` y confirma que abre. Ninguno de los dos debería haber cambiado —el desglose es una lista y ambos la recorren genérica—, y eso es justamente lo que hay que comprobar.

- [ ] **Paso 12: Commit**

```bash
git add app/Support/CycleSales.php app/Support/Earnings.php app/Models/Sale.php app/Http/Controllers/PayrollController.php app/Http/Controllers/DashboardController.php app/Actions/RegisterPayrollPayment.php database/seeders/PayrollDemoSeeder.php tests/Unit/EarningsTest.php tests/Feature/PayrollSalesTest.php tests/Feature/CycleSalesTest.php tests/Feature/PayrollProductCommissionTest.php
git commit -m "$(cat <<'EOF'
feat: la nomina paga la comision por producto

La nomina deja de preguntar un numero por vendedor y pasa a preguntar
tres, agrupados en CycleSales para que nadie los cruce: lo vendido, las
unidades que comisionan y la comision congelada.

Al de comision pura el producto le sube el volumen sobre el cual
comisiona y nada mas: su porcentaje ya cubre esa venta. Al de salario
fijo le pagan ademas la comision por unidad, y el producto tambien le
ayuda a parar los topes.

Earnings::for() sigue siendo una funcion pura y sigue devolviendo la
misma forma de arreglo, asi que ni payroll_payments ni el desprendible
ni el Excel necesitan campos nuevos. Esa era la costura que Fase 5 dejo
puesta a proposito.

Co-Authored-By: Claude Opus 5 <noreply@anthropic.com>
EOF
)"
```

---

### Tarea 9: `RegisterSale` con líneas de producto

Las dos mitades del carrito quedan adyacentes en la firma. Esto rompe **todos** los llamados existentes, que pasan a mandar `[]`; es el precio de tener la firma legible, y el compilador los señala uno por uno.

**Files:**
- Modificar: `app/Actions/RegisterSale.php` (firma, resolución de productos, descuento de stock)
- Modificar: `app/Http/Requests/StoreSaleRequest.php`
- Modificar: `app/Http/Controllers/SaleController.php`
- Modificar: `database/seeders/DemoSeeder.php:77,84` (dos llamados)
- Modificar: todos los llamados en `tests/` (ver Paso 6)
- Crear: `tests/Feature/RegisterSaleProductTest.php`

**Interfaces:**
- Consume: `Product`, `ProductInventoryItem`, `ProductInventoryLog`, `SaleProductItem` (Tarea 2); `saleFixture()` (Tarea 1).
- Produce:
  - `RegisterSale::handle(User $actor, array $lines, array $productLines, array $payments, OunceSource $source = OunceSource::Manual): array` — `$productLines` con forma `array<int, array{product_id:int, quantity:int}>`. Devuelve `['sale' => Sale, 'shortages' => array<int, string>]` como hoy.
  - `StoreSaleRequest` acepta `products` opcional; `items` pasa a opcional.

- [ ] **Paso 1: Escribir la prueba que falla**

Crea `tests/Feature/RegisterSaleProductTest.php`:

```php
<?php

use App\Actions\RegisterSale;
use App\Models\Product;
use App\Models\ProductInventoryItem;
use App\Models\ProductInventoryLog;
use App\Models\Setting;
use App\Models\SupplyInventoryItem;
use Illuminate\Validation\ValidationException;

afterEach(function (): void {
    (new ReflectionProperty(Setting::class, 'memo'))->setValue(null, null);
});

/** Un producto con stock en la sucursal del fixture. */
function stockedProduct(int $branchId, float $price, float $commission = 0, int $quantity = 10): Product
{
    $product = Product::factory()->create(['price' => $price, 'commission_per_unit' => $commission]);
    ProductInventoryItem::factory()->create(['branch_id' => $branchId, 'product_id' => $product->id, 'quantity' => $quantity]);

    return $product;
}

it('prices a product line as quantity times the server price', function () {
    $f = saleFixture();
    $product = stockedProduct($f['branch']->id, 200000);

    $result = app(RegisterSale::class)->handle($f['user'], [], [
        ['product_id' => $product->id, 'quantity' => 3],
    ], cashPayment(600000));

    $sale = $result['sale'];

    expect((float) $sale->subtotal)->toBe(600000.0)
        ->and($sale->productItems)->toHaveCount(1)
        ->and((float) $sale->productItems[0]->line_total)->toBe(600000.0)
        ->and($sale->productItems[0]->quantity)->toBe(3);
});

it('freezes the unit price and the commission on the line', function () {
    $f = saleFixture();
    $product = stockedProduct($f['branch']->id, 200000, 20000);

    $result = app(RegisterSale::class)->handle($f['user'], [], [
        ['product_id' => $product->id, 'quantity' => 1],
    ], cashPayment(200000));

    $product->update(['price' => 300000, 'commission_per_unit' => 30000]);

    $line = $result['sale']->productItems[0];

    expect((float) $line->refresh()->unit_price)->toBe(200000.0)
        ->and((float) $line->commission_per_unit)->toBe(20000.0);
});

it('deducts units from the shift branch and writes one movement per product', function () {
    $f = saleFixture();
    $one = stockedProduct($f['branch']->id, 100000, 0, 10);
    $two = stockedProduct($f['branch']->id, 50000, 0, 4);

    $result = app(RegisterSale::class)->handle($f['user'], [], [
        ['product_id' => $one->id, 'quantity' => 2],
        ['product_id' => $two->id, 'quantity' => 1],
    ], cashPayment(250000));

    $itemOne = ProductInventoryItem::where('product_id', $one->id)->first();
    $itemTwo = ProductInventoryItem::where('product_id', $two->id)->first();

    expect($itemOne->quantity)->toBe(8)
        ->and($itemTwo->quantity)->toBe(3)
        ->and(ProductInventoryLog::count())->toBe(2)
        ->and(ProductInventoryLog::where('product_inventory_item_id', $itemOne->id)->value('note'))
        ->toBe("Venta {$result['sale']->uuid}");
});

it('collapses the same product on two lines into a single deduction', function () {
    $f = saleFixture();
    $product = stockedProduct($f['branch']->id, 100000, 0, 10);

    app(RegisterSale::class)->handle($f['user'], [], [
        ['product_id' => $product->id, 'quantity' => 2],
        ['product_id' => $product->id, 'quantity' => 3],
    ], cashPayment(500000));

    $item = ProductInventoryItem::where('product_id', $product->id)->first();

    expect($item->quantity)->toBe(5)
        ->and($item->logs)->toHaveCount(1);
});

it('never blocks: it leaves the stock negative and reports the shortage', function () {
    $f = saleFixture();
    $product = stockedProduct($f['branch']->id, 100000, 0, 1);

    $result = app(RegisterSale::class)->handle($f['user'], [], [
        ['product_id' => $product->id, 'quantity' => 4],
    ], cashPayment(400000));

    expect(ProductInventoryItem::where('product_id', $product->id)->value('quantity'))->toBe(-3)
        ->and($result['shortages'])->toContain($product->name);
});

// Un producto terminado se vende entero: no consume envase, ni alcohol, ni
// feromonas.
it('touches no container, alcohol or pheromone on a products only sale', function () {
    $f = saleFixture();
    $product = stockedProduct($f['branch']->id, 100000);

    app(RegisterSale::class)->handle($f['user'], [], [
        ['product_id' => $product->id, 'quantity' => 1],
    ], cashPayment(100000));

    expect(SupplyInventoryItem::where('supply_id', $f['alcohol']->id)->value('quantity'))->toBe('5.000')
        ->and(SupplyInventoryItem::where('supply_id', $f['pheromone']->id)->value('quantity'))->toBe('100.000')
        ->and(SupplyInventoryItem::where('supply_id', $f['free']->id)->value('quantity'))->toBe('10.000');
});

it('adds both halves of a mixed cart into the subtotal', function () {
    $f = saleFixture();
    $product = stockedProduct($f['branch']->id, 200000);

    // 2 oz x $20/oz + envase gratis = 40, mas 1 producto de 200.000.
    $result = app(RegisterSale::class)->handle($f['user'], [
        ['container_id' => $f['free']->id, 'perfume_id' => $f['perfumeD']->id, 'ounces' => 2, 'pheromone_drops' => 0],
    ], [
        ['product_id' => $product->id, 'quantity' => 1],
    ], cashPayment(200040));

    expect((float) $result['sale']->subtotal)->toBe(200040.0)
        ->and($result['sale']->items)->toHaveCount(1)
        ->and($result['sale']->productItems)->toHaveCount(1);
});

it('rejects a sale with no line at all', function () {
    $f = saleFixture();

    expect(fn () => app(RegisterSale::class)->handle($f['user'], [], [], cashPayment(0)))
        ->toThrow(ValidationException::class);
});
```

- [ ] **Paso 2: Correr la prueba para verificar que falla**

Corre: `php artisan test tests/Feature/RegisterSaleProductTest.php`
Esperado: FALLA — `handle()` recibe un arreglo donde espera los pagos.

- [ ] **Paso 3: Extender `RegisterSale`**

En `app/Actions/RegisterSale.php`, agrega a la cabecera:

```php
use App\Models\Product;
use App\Models\ProductInventoryItem;
use App\Models\ProductInventoryLog;
```

Cambia el docblock y la firma de `handle()`:

```php
    /**
     * Register a sale and deduct every stock it consumes in one atomic
     * transaction. Nothing blocks on shortage: stock may go negative and the
     * offending components are returned so the POS can nudge a restock.
     *
     * @param  array<int, array{container_id:int, perfume_id:int, ounces:float, pheromone_drops:int}>  $lines
     * @param  array<int, array{product_id:int, quantity:int}>  $productLines
     * @param  array<int, array{payment_method_id:int, amount:float, reference?:?string}>  $payments
     * @return array{sale: Sale, shortages: array<int, string>}
     *
     * @throws ValidationException if the cart is empty, the payments do not
     *                             add up to the subtotal, a required
     *                             reference is missing, an unknown payment
     *                             method slips through, or no payment is
     *                             given.
     */
    public function handle(User $actor, array $lines, array $productLines, array $payments, OunceSource $source = OunceSource::Manual): array
    {
        // Un llamado directo (DemoSeeder, pruebas) no pasa por
        // StoreSaleRequest::after(). Mismo razonamiento que el guardia de
        // $payments en resolvePayments(): sin esto, un carrito vacio deja
        // pasar en silencio una venta de cero pesos sin una sola linea.
        if ($lines === [] && $productLines === []) {
            throw ValidationException::withMessages([
                'items' => 'Agrega al menos un ítem a la venta.',
            ]);
        }

        return DB::transaction(function () use ($actor, $lines, $productLines, $payments, $source) {
```

Dentro de la transacción, después del bloque que resuelve `$perfumes`, `$containers` y `$dropPrice`, agrega:

```php
            $products = Product::query()
                ->whereIn('id', collect($productLines)->pluck('product_id')->unique())
                ->get()->keyBy('id');
```

Junto a `$itemsData = []` declara los dos acumuladores nuevos:

```php
            $productItemsData = [];
            $unitsByProduct = [];
```

Después del `foreach ($lines as $line)` que ya existe —y **antes** de `$subtotal = round($total, 2);`— agrega el segundo bucle:

```php
            foreach ($productLines as $line) {
                $product = $products[$line['product_id']];
                $quantity = (int) $line['quantity'];
                // El precio lo pone el servidor: el cliente dice que producto
                // y cuantas unidades, nunca a cuanto.
                $unitPrice = (float) $product->price;
                $lineTotal = round($quantity * $unitPrice, 2);

                $total += $lineTotal;
                $unitsByProduct[$product->id] = ($unitsByProduct[$product->id] ?? 0) + $quantity;

                $productItemsData[] = [
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    // La comision se congela junto con el precio: subirla
                    // manana en el catalogo no puede reescribir la nomina de
                    // un mes ya trabajado.
                    'commission_per_unit' => (float) $product->commission_per_unit,
                    'line_total' => $lineTotal,
                ];
            }
```

Justo después de `$sale->items()->createMany($itemsData);`:

```php
            $sale->productItems()->createMany($productItemsData);
```

Agrega `ksort($unitsByProduct);` junto a los dos `ksort` que ya están (el comentario del bloque los cubre a los tres; extiéndelo mencionando `$unitsByProduct`).

Después del bucle de envases y **antes** del bloque del alcohol, agrega el descuento de productos:

```php
            // Products (units). Un producto terminado se vende entero: no
            // consume envase, ni alcohol, ni feromonas, asi que este bucle no
            // alimenta $fillMl ni $totalDrops.
            foreach ($unitsByProduct as $productId => $units) {
                $item = ProductInventoryItem::query()
                    ->where('branch_id', $branchId)->where('product_id', $productId)
                    ->lockForUpdate()->first()
                    ?? ProductInventoryItem::create(['branch_id' => $branchId, 'product_id' => $productId, 'quantity' => 0]);
                $before = (int) $item->quantity;
                $after = $before - $units;
                $item->update(['quantity' => $after]);
                ProductInventoryLog::create([
                    'product_inventory_item_id' => $item->id,
                    'user_id' => $actor->id,
                    'quantity_before' => $before,
                    'quantity_after' => $after,
                    'note' => "Venta {$sale->uuid}",
                ]);
                if ($after <= 0) {
                    $shortages[] = $products[$productId]->name;
                }
            }
```

Y en el `return` final de la transacción:

```php
            return ['sale' => $sale->load('items', 'productItems', 'payments'), 'shortages' => array_values(array_unique($shortages))];
```

- [ ] **Paso 4: Extender `StoreSaleRequest`**

En `app/Http/Requests/StoreSaleRequest.php`, agrega `use Illuminate\Validation\Validator;` y reemplaza `rules()`, agregando `after()` y las reglas de productos:

```php
    public function rules(): array
    {
        return [
            // items y products son opcionales por separado: dejar items en
            // required impediria una venta de solo productos. Que el carrito
            // no venga vacio lo exige after().
            'items' => ['nullable', 'array', 'max:100'],
            'items.*.container_id' => ['required', 'integer', Rule::exists('supplies', 'id')->where('type', SupplyType::Container->value)->where('is_active', true)->whereNull('deleted_at')],
            'items.*.perfume_id' => ['required', 'integer', Rule::exists('perfumes', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'items.*.ounces' => ['required', 'numeric', 'gt:0', 'max:99999.99', 'decimal:0,2'],
            'items.*.pheromone_drops' => ['required', 'integer', 'gte:0', 'max:100000'],
            'products' => ['nullable', 'array', 'max:100'],
            'products.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'products.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'payments' => ['required', 'array', 'min:1', 'max:10'],
            'payments.*.payment_method_id' => ['required', 'integer', Rule::exists('payment_methods', 'id')->where('is_active', true)],
            'payments.*.amount' => ['required', 'numeric', 'gt:0', 'max:9999999999.99', 'decimal:0,2'],
            'payments.*.reference' => ['nullable', 'string', 'max:50'],
        ];
    }

    /**
     * La union de las dos mitades tiene que traer al menos una linea.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                // is_array antes de comparar: las callbacks de after() corren
                // aunque las reglas de arriba hayan fallado, asi que un
                // "items=hola" armado a mano llegaria hasta aqui.
                $hasItems = is_array($this->input('items')) && $this->input('items') !== [];
                $hasProducts = is_array($this->input('products')) && $this->input('products') !== [];

                if (! $hasItems && ! $hasProducts) {
                    $validator->errors()->add('items', 'Agrega al menos un ítem a la venta.');
                }
            },
        ];
    }
```

En `messages()`, quita las dos entradas `items.required` e `items.min` —ya no hay tales reglas— y agrega las de productos:

```php
            'products.*.product_id.exists' => 'El producto seleccionado no está disponible.',
            'products.*.quantity.min' => 'Ingresa al menos una unidad.',
            'products.*.quantity.integer' => 'Las unidades no se parten: ingresa un número entero.',
```

- [ ] **Paso 5: Actualizar `SaleController`**

En `app/Http/Controllers/SaleController.php`:

```php
        $lines = array_map(fn (array $i) => [
            'container_id' => (int) $i['container_id'],
            'perfume_id' => (int) $i['perfume_id'],
            'ounces' => (float) $i['ounces'],
            'pheromone_drops' => (int) $i['pheromone_drops'],
        ], $request->validated('items') ?? []);

        $productLines = array_map(fn (array $p): array => [
            'product_id' => (int) $p['product_id'],
            'quantity' => (int) $p['quantity'],
        ], $request->validated('products') ?? []);

        $payments = array_map(fn (array $p): array => [
            'payment_method_id' => (int) $p['payment_method_id'],
            'amount' => (float) $p['amount'],
            'reference' => $p['reference'] ?? null,
        ], $request->validated('payments'));

        $result = $register->handle($request->user(), $lines, $productLines, $payments, OunceSource::Manual);
```

El `?? []` no es adorno: `validated('items')` devuelve `null` cuando la clave no vino, y `array_map` sobre `null` es un error fatal.

- [ ] **Paso 6: Actualizar todos los llamados existentes**

Encuéntralos:

```bash
grep -rn "RegisterSale::class)->handle(" app database tests
```

En **cada** uno, mete `[], ` como tercer argumento, justo antes del arreglo de pagos. Ejemplo, en `database/seeders/DemoSeeder.php:77`:

```php
            app(RegisterSale::class)->handle($vendedor, [
                ['container_id' => $env100->id, 'perfume_id' => $perfumes->first()->id, 'ounces' => 2, 'pheromone_drops' => 0],
            ], [], [
                ['payment_method_id' => $efectivo, 'amount' => 40],
            ]);
```

Los archivos con llamados son: `database/seeders/DemoSeeder.php` (2), `tests/Feature/PosSaleTest.php`, `tests/Feature/RegisterSaleTest.php`, `tests/Feature/SalePaymentTest.php`, `tests/Feature/SettingControllerTest.php`, `tests/Feature/ShiftActionsTest.php`, `tests/Feature/ShiftCashTotalTest.php`, `tests/Feature/ShiftControllerTest.php`. No cambies ningún valor esperado: sin productos, todos siguen dando lo mismo.

Cuando termines, verifica que no quede ninguno con la firma vieja corriendo la suite; un llamado olvidado revienta con «Argument #4 ($payments) must be of type array, App\Enums\OunceSource given» o similar.

- [ ] **Paso 7: Correr las pruebas**

Corre: `php artisan test tests/Feature/RegisterSaleProductTest.php`
Esperado: PASA, 8 pruebas.

Corre: `php artisan test`
Esperado: PASA.

- [ ] **Paso 8: Commit**

```bash
git add app/Actions/RegisterSale.php app/Http/Requests/StoreSaleRequest.php app/Http/Controllers/SaleController.php database/seeders/DemoSeeder.php tests/
git commit -m "$(cat <<'EOF'
feat: la venta acepta lineas de producto terminado

Las dos mitades del carrito quedan adyacentes en la firma de handle().
El precio y la comision se congelan en la linea; el subtotal suma las
dos clases y el recargo del medio de pago se calcula sobre ese subtotal,
sin cambios.

Las unidades se agregan por producto y se ordenan por id antes de
bloquear, por el mismo motivo que los otros dos ksort: dos ventas
simultaneas tomando los mismos candados en orden contrario son un abrazo
mortal en PostgreSQL.

Un producto terminado no consume envase, ni alcohol, ni feromonas.

Co-Authored-By: Claude Opus 5 <noreply@anthropic.com>
EOF
)"
```

---

### Tarea 10: El POS vende productos

Dos pestañas en el constructor de línea, carrito mixto, y el aviso de faltante extendido a las unidades.

**Files:**
- Modificar: `app/Http/Controllers/PosController.php` (catálogo de productos)
- Modificar: `resources/js/Components/PosLineBuilder.jsx` (pestañas)
- Crear: `resources/js/Components/ProductCombobox.jsx`
- Modificar: `resources/js/Components/PosCart.jsx`
- Modificar: `resources/js/Pages/Pos/Index.jsx` (`detectShortages`, `submit`)
- Crear: `tests/Feature/PosProductTest.php`

**Interfaces:**
- Consume: `Product`, `ProductInventoryItem` (Tarea 2); `RegisterSale` extendido y `StoreSaleRequest` (Tarea 9).
- Produce:
  - Prop `catalog.products`: `array<int, {id, sku, name, type, price, image_url, quantity}>`. **No lleva la comisión**: es dato de nómina y el POS no lo necesita para cobrar.
  - Línea de carrito de producto: `{ id, kind: 'product', product, quantity, lineTotal }`. Línea de decantado: la de hoy, más `kind: 'decant'`.

- [ ] **Paso 1: Escribir la prueba que falla**

Crea `tests/Feature/PosProductTest.php`:

```php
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
```

- [ ] **Paso 2: Correr la prueba para verificar que falla**

Corre: `php artisan test tests/Feature/PosProductTest.php`
Esperado: FALLA — `catalog.products` no existe.

- [ ] **Paso 3: Mandar el catálogo de productos desde `PosController`**

En `app/Http/Controllers/PosController.php`, agrega a la cabecera:

```php
use App\Models\Product;
use App\Models\ProductInventoryItem;
```

Junto a `$supplyStock`, agrega:

```php
        $productStock = ProductInventoryItem::query()
            ->where('branch_id', $branchId)->pluck('quantity', 'product_id');
```

Después del bloque de `$containers`, agrega:

```php
        // Sin commission_per_unit a proposito: es dato de nomina y el POS no
        // lo necesita para cobrar. Lo que no se envia no se puede inspeccionar
        // en las herramientas del navegador.
        $products = Product::query()->active()->with('productType:id,name')
            ->orderBy('name')->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'sku' => $p->sku,
                'name' => $p->name,
                'type' => $p->productType?->name,
                'price' => (float) $p->price,
                'image_url' => $p->image_path === null ? null : Storage::disk('public')->url($p->image_path),
                'quantity' => (int) ($productStock[$p->id] ?? 0),
            ]);
```

Y dentro del arreglo `catalog` del `Inertia::render`, después de `'containers' => $containers,`:

```php
                'products' => $products,
```

- [ ] **Paso 4: Escribir `ProductCombobox`**

`resources/js/Components/ProductCombobox.jsx` — mismo patrón que [PerfumeCombobox.jsx](../../../resources/js/Components/PerfumeCombobox.jsx), buscando por nombre y por SKU y mostrando miniatura:

```jsx
import { useMemo, useState } from 'react';
import { Check, ChevronsUpDown } from 'lucide-react';
import SupplyImage from '@/Components/SupplyImage';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/Components/ui/popover';
import { formatCurrency } from '@/lib/format';
import { matches } from '@/lib/search';

// Mismo tope que PerfumeCombobox: quien tenga que ver mas de 50 coincidencias
// necesita escribir dos letras mas, no una lista mas larga.
const MAX_RESULTS = 50;

export default function ProductCombobox({ id, products, value, onChange }) {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');

    const selected = products.find((p) => String(p.id) === value) ?? null;

    const results = useMemo(() => {
        const q = query.trim();
        const pool = q === ''
            ? products
            // El SKU es el codigo que mira una persona y el que queda
            // impreso: buscar por el tiene que funcionar igual que por nombre.
            : products.filter((p) => matches(p.name, q) || matches(p.sku, q));
        return pool.slice(0, MAX_RESULTS);
    }, [products, query]);

    const choose = (product) => {
        onChange(String(product.id));
        setQuery('');
        setOpen(false);
    };

    return (
        <Popover open={open} onOpenChange={(next) => { setOpen(next); if (!next) setQuery(''); }}>
            <PopoverTrigger asChild>
                <Button
                    id={id}
                    type="button" variant="outline" role="combobox" aria-expanded={open}
                    aria-label={selected ? `Producto: ${selected.name}` : 'Producto'}
                    className="w-full justify-between font-normal"
                >
                    <span className={selected ? 'truncate' : 'truncate text-muted-foreground'}>
                        {selected ? selected.name : 'Busca por nombre o código'}
                    </span>
                    <ChevronsUpDown className="size-4 shrink-0 opacity-50" />
                </Button>
            </PopoverTrigger>

            <PopoverContent className="w-(--radix-popover-trigger-width) p-0">
                <div className="border-b p-2">
                    <Input
                        autoFocus value={query} placeholder="Nombre o código…" aria-label="Buscar producto"
                        onChange={(e) => setQuery(e.target.value)}
                    />
                </div>

                {results.length === 0 ? (
                    <p className="p-4 text-center text-sm text-muted-foreground">Ningún producto coincide.</p>
                ) : (
                    <ul role="listbox" className="max-h-72 overflow-y-auto p-1">
                        {results.map((product) => {
                            const isSelected = String(product.id) === value;
                            return (
                                <li key={product.id}>
                                    <button
                                        type="button" role="option" aria-selected={isSelected}
                                        className="flex w-full items-start gap-2 rounded-sm px-2 py-2 text-left text-sm hover:bg-accent focus:bg-accent focus:outline-none"
                                        onClick={() => choose(product)}
                                    >
                                        <Check className={`mt-0.5 size-4 shrink-0 ${isSelected ? 'opacity-100' : 'opacity-0'}`} />
                                        <SupplyImage url={product.image_url} alt={product.name} className="size-8 shrink-0" />
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate font-medium">{product.name}</span>
                                            <span className="block truncate text-xs text-muted-foreground">
                                                {product.type ?? 'Sin tipo'} · {formatCurrency(product.price)} · {product.quantity} u.
                                                {product.sku && ` · ${product.sku}`}
                                            </span>
                                        </span>
                                    </button>
                                </li>
                            );
                        })}
                    </ul>
                )}
            </PopoverContent>
        </Popover>
    );
}
```

- [ ] **Paso 5: Dar dos pestañas a `PosLineBuilder`**

En `resources/js/Components/PosLineBuilder.jsx`:

1. Cambia la firma a `export default function PosLineBuilder({ containers, perfumes, products, pheromonePricePerDrop, onAdd })`.
2. Agrega los imports de `Tabs, TabsContent, TabsList, TabsTrigger` desde `@/Components/ui/tabs` y de `ProductCombobox`.
3. Agrega los dos estados de la pestaña de producto:

```jsx
    const [productId, setProductId] = useState('');
    const [units, setUnits] = useState('1');

    const product = products.find((p) => String(p.id) === productId) ?? null;
    const nUnits = Number(units) || 0;
    const productLineTotal = product ? round2(nUnits * Number(product.price ?? 0)) : 0;
    const canAddProduct = Boolean(product) && nUnits > 0;
```

4. En el `add()` que ya existe, agrega `kind: 'decant'` al objeto que pasa a `onAdd`:

```jsx
        onAdd({ id: lineId, kind: 'decant', container, perfume, ounces: roundedOz, drops: wholeDrops, lineTotal: total });
```

5. Agrega la función que arma la línea de producto:

```jsx
    const addProduct = () => {
        if (!canAddProduct) return;
        // Se trunca aqui igual que las gotas: el step="1" solo restringe un
        // submit nativo, y Agregar es un boton simple, asi que un "2,5"
        // escrito a mano llegaria al carrito con buena cara y solo fallaria
        // contra la validacion del servidor, sin recurso para el cajero.
        const wholeUnits = Math.trunc(nUnits);
        const total = round2(wholeUnits * Number(product.price ?? 0));
        const lineId = crypto.randomUUID?.() ?? `${Date.now()}-${Math.random().toString(36).slice(2)}`;
        onAdd({ id: lineId, kind: 'product', product, quantity: wholeUnits, lineTotal: total });
        setProductId('');
        setUnits('1');
    };
```

6. Envuelve todo el JSX que devuelve en las pestañas. La de decantado contiene el formulario de hoy **intacto**; la de producto, el nuevo:

```jsx
    return (
        <Tabs defaultValue="decantado">
            <TabsList className="grid w-full grid-cols-2">
                <TabsTrigger value="decantado">Decantado</TabsTrigger>
                <TabsTrigger value="producto">Producto</TabsTrigger>
            </TabsList>

            <TabsContent value="decantado" className="space-y-4 pt-4">
                {/* …el formulario de hoy, sin cambios: envase, extracto,
                    onzas, gotas, total de linea y el boton Agregar… */}
            </TabsContent>

            <TabsContent value="producto" className="space-y-4 pt-4">
                <div className="space-y-2">
                    <Label htmlFor="pos-product">Producto</Label>
                    <ProductCombobox id="pos-product" products={products} value={productId} onChange={setProductId} />
                </div>

                {product && (
                    <div className="flex items-center gap-3 rounded-lg bg-muted/50 px-4 py-3">
                        <SupplyImage url={product.image_url} alt={product.name} className="size-12" />
                        <div className="min-w-0 flex-1">
                            <p className="truncate text-sm font-medium">{product.name}</p>
                            <p className="text-xs text-muted-foreground">
                                {formatCurrency(product.price)} · {product.quantity} u. disponibles
                            </p>
                        </div>
                    </div>
                )}

                {product && product.quantity <= 0 && (
                    <p role="status" className="text-sm text-danger">Este producto no tiene stock en el sistema.</p>
                )}

                <div className="space-y-2">
                    <Label htmlFor="pos-units">Cantidad</Label>
                    <Input id="pos-units" type="number" step="1" min="1" inputMode="numeric" value={units} onChange={(e) => setUnits(e.target.value)} />
                </div>

                <div className="flex items-center justify-between rounded-lg bg-muted/50 px-4 py-3">
                    <span className="text-sm text-muted-foreground">Total de la línea</span>
                    <span className="text-lg font-semibold tabular-nums">{formatCurrency(productLineTotal)}</span>
                </div>

                <Button type="button" className="w-full" disabled={!canAddProduct} onClick={addProduct}>
                    <Plus className="size-4" />Agregar al carrito
                </Button>
            </TabsContent>
        </Tabs>
    );
```

Agrega el import de `SupplyImage` desde `@/Components/SupplyImage`.

Si `resources/js/Components/ui/tabs.jsx` no existe todavía, agrégalo con la CLI de shadcn (`npx shadcn@latest add tabs`) o cópialo del registro; el proyecto ya usa Radix, así que la dependencia está.

- [ ] **Paso 6: Pintar las dos clases de línea en `PosCart`**

En `resources/js/Components/PosCart.jsx`, reemplaza el bloque `<div>` de cada `<li>` por:

```jsx
                        <div className="min-w-0">
                            {l.kind === 'product' ? (
                                <>
                                    <p className="truncate font-medium">{l.product.name}</p>
                                    <p className="text-xs text-muted-foreground">
                                        Producto · {l.quantity} u.{l.product.sku ? ` · ${l.product.sku}` : ''}
                                    </p>
                                </>
                            ) : (
                                <>
                                    <p className="truncate font-medium">{l.perfume.name}</p>
                                    <p className="text-xs text-muted-foreground">
                                        Decantado · {l.container.name} · {formatOunces(l.ounces)}{l.drops > 0 ? ` · ${l.drops} gotas` : ''}
                                    </p>
                                </>
                            )}
                        </div>
```

El total sigue sumando `l.lineTotal` de todas las líneas, sin distinguir: no cambia.

- [ ] **Paso 7: Partir el carrito al enviar y avisar del faltante de unidades**

En `resources/js/Pages/Pos/Index.jsx`:

En `detectShortages`, separa las dos clases y agrega el conteo de unidades:

```jsx
function detectShortages(lines, designated) {
    const short = new Set();
    const decants = lines.filter((l) => l.kind !== 'product');
    const productLines = lines.filter((l) => l.kind === 'product');
    const ozByPerfume = {}; const unitsByContainer = {}; const unitsByProduct = {};
    let drops = 0; let fillMl = 0;

    for (const l of decants) {
        ozByPerfume[l.perfume.id] = (ozByPerfume[l.perfume.id] ?? 0) + l.ounces;
        unitsByContainer[l.container.id] = (unitsByContainer[l.container.id] ?? 0) + 1;
        drops += l.drops;
        fillMl += Math.max(0, Number(l.container.capacity_ml) - ozToMl(l.ounces));
    }
    for (const l of decants) {
        if (ozByPerfume[l.perfume.id] > Number(l.perfume.quantity_oz)) short.add(l.perfume.name);
        if (unitsByContainer[l.container.id] > Number(l.container.quantity)) short.add(l.container.name);
    }

    // El mismo producto en dos lineas se suma antes de comparar: el servidor
    // tambien lo agrega antes de descontar.
    for (const l of productLines) {
        unitsByProduct[l.product.id] = (unitsByProduct[l.product.id] ?? 0) + l.quantity;
    }
    for (const l of productLines) {
        if (unitsByProduct[l.product.id] > Number(l.product.quantity)) short.add(l.product.name);
    }

    // …el bloque de feromona y alcohol de hoy, sin cambios…
    return [...short];
}
```

Y en `submit`:

```jsx
        router.post(route('sales.store'), {
            items: lines.filter((l) => l.kind !== 'product').map((l) => ({ container_id: l.container.id, perfume_id: l.perfume.id, ounces: l.ounces, pheromone_drops: l.drops })),
            products: lines.filter((l) => l.kind === 'product').map((l) => ({ product_id: l.product.id, quantity: l.quantity })),
            payments,
        }, {
```

Y pásale el catálogo nuevo al constructor de línea:

```jsx
<PosLineBuilder containers={catalog.containers} perfumes={catalog.perfumes} products={catalog.products} pheromonePricePerDrop={catalog.pheromonePricePerDrop} onAdd={(line) => setLines((prev) => [...prev, line])} />
```

`StockWarningDialog` **no cambia**: recibe una lista de nombres, y los productos entran a esa misma lista.

- [ ] **Paso 8: Correr las pruebas y compilar**

Corre: `php artisan test tests/Feature/PosProductTest.php`
Esperado: PASA, 5 pruebas.

Corre: `php artisan test`
Esperado: PASA.

Corre: `npm run build`
Esperado: compila sin error. Si falla por `@/Components/ui/tabs`, vuelve al Paso 5 y agrega el componente.

- [ ] **Paso 9: Probar el POS a mano**

Corre: `npm run dev` y `php artisan serve` en otra terminal. Entra como vendedor con turno abierto y comprueba, en este orden:

1. La pestaña *Decantado* funciona exactamente como antes.
2. La pestaña *Producto* busca por nombre y por SKU, muestra la miniatura y el total de línea en vivo.
3. Un carrito mixto suma bien y el diálogo de cobro precarga el subtotal correcto.
4. Pedir más unidades de las que hay abre `StockWarningDialog` con el nombre del producto, y *Continuar* deja pasar la venta.
5. Después de vender, `/stock/productos` muestra las unidades descontadas y `/stock/productos/movimientos` el movimiento con el UUID de la venta.

- [ ] **Paso 10: Commit**

```bash
git add app/Http/Controllers/PosController.php resources/js/Components/ProductCombobox.jsx resources/js/Components/PosLineBuilder.jsx resources/js/Components/PosCart.jsx resources/js/Pages/Pos/Index.jsx tests/Feature/PosProductTest.php
git commit -m "$(cat <<'EOF'
feat: el POS vende productos terminados

Dos pestanas en el constructor de linea —Decantado y Producto— y un
carrito que pinta las dos clases con una etiqueta que las distingue. El
combobox busca por nombre y por SKU, que es lo que queda impreso.

El catalogo que baja al POS no lleva la comision: es dato de nomina y no
hace falta para cobrar, y lo que no se envia no se puede inspeccionar en
el navegador.

Co-Authored-By: Claude Opus 5 <noreply@anthropic.com>
EOF
)"
```

---

### Tarea 11: El detalle del turno pinta las líneas de producto

Sin esto, una venta de solo productos aparece en el arqueo como un comprobante con un total y ninguna línea que lo explique.

**Files:**
- Modificar: `app/Http/Controllers/ShiftController.php:61,103-109`
- Modificar: `resources/js/Pages/Shifts/Show.jsx:106-118`
- Modificar: `tests/Feature/ShiftControllerTest.php` (una prueba nueva)

**Interfaces:**
- Consume: `Sale::productItems()` (Tarea 2); `RegisterSale` extendido (Tarea 9).
- Produce: cada venta de la prop `shift.sales` gana `product_items`: `array<int, {product: string, quantity: int, unit_price: float, line_total: float}>`.

- [ ] **Paso 1: Escribir la prueba que falla**

Agrega al final de `tests/Feature/ShiftControllerTest.php`:

```php
it('shows the product lines of a sale in the shift detail', function () {
    $f = saleFixture();
    $product = App\Models\Product::factory()->create(['name' => 'Sauvage 100ml', 'price' => 200000]);
    App\Models\ProductInventoryItem::factory()->create([
        'branch_id' => $f['branch']->id, 'product_id' => $product->id, 'quantity' => 5,
    ]);

    app(App\Actions\RegisterSale::class)->handle($f['user'], [], [
        ['product_id' => $product->id, 'quantity' => 2],
    ], cashPayment(400000));

    $shift = App\Models\Shift::where('user_id', $f['user']->id)->firstOrFail();

    $this->actingAs($f['user'])
        ->get(route('shifts.show', $shift))
        ->assertOk()
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->has('shift.sales.0.product_items', 1)
            ->where('shift.sales.0.product_items.0.product', 'Sauvage 100ml')
            ->where('shift.sales.0.product_items.0.quantity', 2)
            ->where('shift.sales.0.product_items.0.line_total', money(400000)));
});
```

Ajusta los `use` de la cabecera del archivo si prefieres importarlos en vez de usar el nombre completo; mantén el estilo que ya tenga.

- [ ] **Paso 2: Correr la prueba para verificar que falla**

Corre: `php artisan test tests/Feature/ShiftControllerTest.php`
Esperado: FALLA — `shift.sales.0.product_items` no existe.

- [ ] **Paso 3: Cargar y presentar las líneas de producto**

En `app/Http/Controllers/ShiftController.php`, línea 61, agrega la relación al `load`:

```php
        $shift->load(['user:id,name', 'branch:id,name', 'sales' => fn ($q) => $q->latest('id'), 'sales.items.perfume:id,name', 'sales.items.container:id,name', 'sales.productItems.product:id,name', 'sales.payments.paymentMethod:id,name']);
```

Y en el `map` de `sales`, después del bloque `'items' => …`:

```php
                    'product_items' => $sale->productItems->map(fn ($i) => [
                        'product' => $i->product?->name ?? 'Producto eliminado',
                        'quantity' => $i->quantity,
                        'unit_price' => (float) $i->unit_price,
                        'line_total' => (float) $i->line_total,
                    ]),
```

- [ ] **Paso 4: Pintarlas en la pantalla**

En `resources/js/Pages/Shifts/Show.jsx`, reemplaza el bloque `{sale.items.length > 0 && (…)}` por uno que muestre las dos clases bajo el mismo borde:

```jsx
                                    {(sale.items.length > 0 || sale.product_items.length > 0) && (
                                        <div className="space-y-2 border-t pt-3 text-sm">
                                            {sale.items.map((item, idx) => (
                                                <div key={`d-${idx}`} className="flex items-center justify-between text-xs text-muted-foreground">
                                                    <span>
                                                        {item.perfume} • {item.container} • {formatOunces(item.ounces)}
                                                        {item.pheromone_drops > 0 && ` • ${item.pheromone_drops} gotas`}
                                                    </span>
                                                    <span className="tabular-nums">{formatCurrency(item.line_total)}</span>
                                                </div>
                                            ))}
                                            {sale.product_items.map((item, idx) => (
                                                <div key={`p-${idx}`} className="flex items-center justify-between text-xs text-muted-foreground">
                                                    <span>{item.product} • {item.quantity} u. × {formatCurrency(item.unit_price)}</span>
                                                    <span className="tabular-nums">{formatCurrency(item.line_total)}</span>
                                                </div>
                                            ))}
                                        </div>
                                    )}
```

Las claves llevan prefijo (`d-` / `p-`) porque las dos listas se pintan como hermanas y sus índices se repetirían.

- [ ] **Paso 5: Correr las pruebas**

Corre: `php artisan test tests/Feature/ShiftControllerTest.php`
Esperado: PASA.

Corre: `php artisan test`
Esperado: PASA.

Corre: `npm run build`
Esperado: compila sin error.

- [ ] **Paso 6: Commit**

```bash
git add app/Http/Controllers/ShiftController.php resources/js/Pages/Shifts/Show.jsx tests/Feature/ShiftControllerTest.php
git commit -m "$(cat <<'EOF'
feat: el arqueo muestra las lineas de producto

Sin esto, una venta de solo productos aparecia en el detalle del turno
como un comprobante con un total y ninguna linea que lo explicara.

Co-Authored-By: Claude Opus 5 <noreply@anthropic.com>
EOF
)"
```

---

### Tarea 12: Seeders de demostración

Para poder ver la fase corriendo sin cargar nada a mano — sobre todo que al vendedor de comisión pura **no** le aparece la línea de productos.

**Files:**
- Modificar: `database/seeders/DemoSeeder.php`
- Modificar: `database/seeders/PayrollDemoSeeder.php`

**Interfaces:**
- Consume: todo lo anterior.
- Produce: nada que otro código consuma. Producción sigue sembrando solo el Superadmin.

- [ ] **Paso 1: Sembrar tipos, productos, stock y una venta mixta en `DemoSeeder`**

En `database/seeders/DemoSeeder.php`, agrega los `use` de `Product`, `ProductInventoryItem` y `ProductType`, y después del bloque de `SupplyInventoryItem` (línea 66) inserta:

```php
        $tipos = collect(['Original', 'Splash', 'Crema'])
            ->mapWithKeys(fn (string $name) => [$name => ProductType::create(['name' => $name])]);

        // Comisiones mezcladas a proposito, una en cero: asi se ve en pantalla
        // que "12 unidades -> $84.000" cuenta solo las que comisionan.
        $productos = collect([
            ['Sauvage 100ml', 'ORI-001', 'Original', 320000, 20000, 12],
            ['Bleu de Chanel 100ml', 'ORI-002', 'Original', 380000, 25000, 6],
            ['Splash Coco 250ml', 'SPL-001', 'Splash', 45000, 5000, 30],
            ['Splash Vainilla 250ml', 'SPL-002', 'Splash', 45000, 5000, 24],
            ['Crema corporal 200ml', 'CRE-001', 'Crema', 28000, 0, 40],
        ])->map(function (array $row) use ($branch, $tipos) {
            [$name, $sku, $tipo, $price, $commission, $stock] = $row;

            $product = Product::create([
                'sku' => $sku,
                'product_type_id' => $tipos[$tipo]->id,
                'name' => $name,
                'price' => $price,
                'commission_per_unit' => $commission,
            ]);

            ProductInventoryItem::create([
                'branch_id' => $branch->id,
                'product_id' => $product->id,
                'quantity' => $stock,
            ]);

            return $product;
        });
```

Y dentro del `if ($vendedor !== null)`, después de las dos ventas que ya hay, agrega una tercera, mixta:

```php
            // Carrito mixto: 1 oz Nicho ($35) + envase gratis = 35, mas un
            // splash de $45.000. Total 45.035.
            app(RegisterSale::class)->handle($vendedor, [
                ['container_id' => $env60->id, 'perfume_id' => $perfumes->get(2)->id, 'ounces' => 1, 'pheromone_drops' => 0],
            ], [
                ['product_id' => $productos->get(2)->id, 'quantity' => 1],
            ], [
                ['payment_method_id' => $efectivo, 'amount' => 45035],
            ]);
```

Verifica el monto antes de darlo por bueno: `$perfumes->get(2)` es «Sándalo Místico», que por el `$i % 2 === 0` del `map` de arriba cae en **Diseñador** ($20/oz), no en Nicho. Corre el seeder y, si `RegisterSale` rechaza el pago, ajusta la cifra al subtotal que el error te dice.

- [ ] **Paso 2: Correr el seeder de demostración**

Corre: `php artisan migrate:fresh --seed`
Esperado: termina sin error.

Entra a `/productos`, `/tipos-de-producto` y `/stock/productos` y confirma que hay cinco productos, tres tipos y stock en la sucursal Centro.

- [ ] **Paso 3: Sembrar ventas de productos en los ciclos de `PayrollDemoSeeder`**

En `database/seeders/PayrollDemoSeeder.php`, agrega los `use` de `Product`, `ProductType` y `SaleProductItem`, y un método privado nuevo:

```php
    /**
     * Un producto que comisiona, sembrado una sola vez para todo el plantel.
     *
     * Vive aparte del catalogo de DemoSeeder porque este seeder se corre
     * suelto: no puede depender de que el otro haya pasado antes.
     */
    private function commissionedProduct(): Product
    {
        return Product::firstOrCreate(
            ['sku' => 'NOM-001'],
            [
                'product_type_id' => ProductType::firstOrCreate(['name' => 'Original'])->id,
                'name' => 'Original de nómina',
                'price' => 200_000,
                'commission_per_unit' => 20_000,
            ],
        );
    }
```

En `sell()`, agrega el producto como quinto parámetro y cuélgale una línea a la primera venta de cada ciclo. Cambia la firma:

```php
    private function sell(User $seller, array $cycles, array $targets, int $index, ?int $cashMethodId, Product $product, bool $sellsProducts): void
```

y, dentro del `foreach ($amounts as $i => $amount)`, después de crear los pagos de la venta:

```php
                // Solo la primera venta del ciclo lleva producto, y solo para
                // quien el plantel marque: hace falta un vendedor de comision
                // pura CON productos vendidos para poder ver en pantalla que a
                // ese no le aparece la linea de "Comision por productos".
                if ($i === 0 && $sellsProducts) {
                    SaleProductItem::create([
                        'sale_id' => $sale->id,
                        'product_id' => $product->id,
                        'quantity' => 1,
                        'unit_price' => 200_000,
                        'commission_per_unit' => 20_000,
                        'line_total' => 200_000,
                    ]);
                }
```

En `run()`, resuelve el producto una vez y pásalo:

```php
        $product = $this->commissionedProduct();
```

```php
            $this->sell($seller, $cycles, $spec['sales'], $index, $cashMethodId, $product, $spec['sells_products'] ?? false);
```

Y en `roster()`, marca `'sells_products' => true` en al menos estos tres, para cubrir los tres esquemas:

- **Camila Rojas** — comisión pura al 8%: es la que prueba que **no** se le emite la línea de productos.
- **Andrés Molina** — salario fijo con topes fijos.
- **Valentina Suárez** — salario fijo con tope porcentual.

Documenta la clave nueva en el docblock de `roster()`, junto a la explicación que ya tiene de `'cycles'`.

- [ ] **Paso 4: Correr el seeder de nómina y mirarlo en pantalla**

Corre: `php artisan db:seed --class=Database\\Seeders\\PayrollDemoSeeder`
Esperado: termina con el mensaje «Nómina de ejemplo lista…».

Abre `/nomina` y elige un ciclo cerrado. Comprueba:

1. **Andrés Molina** (topes fijos) muestra «Comisión por productos — 1 unidad» en el desglose, además de sus topes.
2. **Valentina Suárez** (tope porcentual) también, encima de la línea del excedente.
3. **Camila Rojas** (comisión pura) **no** muestra la línea, y su total sigue siendo el porcentaje sobre todo lo vendido —producto incluido—.
4. Descarga el desprendible en PDF de Andrés: la línea nueva se imprime.

- [ ] **Paso 5: Correr la suite completa y compilar**

Corre: `php artisan test`
Esperado: PASA.

Corre: `npm run build`
Esperado: compila sin error.

- [ ] **Paso 6: Commit**

```bash
git add database/seeders/DemoSeeder.php database/seeders/PayrollDemoSeeder.php
git commit -m "$(cat <<'EOF'
feat: los seeders de demostracion producen productos terminados

Tres tipos, cinco productos con comisiones mezcladas —uno en cero— y una
venta mixta. La nomina de ejemplo siembra un producto que comisiona en
los tres esquemas, incluido el de comision pura: es la unica forma de
ver en pantalla que a ese vendedor NO le aparece la linea de productos.

Produccion sigue sembrando solo el Superadmin.

Co-Authored-By: Claude Opus 5 <noreply@anthropic.com>
EOF
)"
```

---

## Cierre de la fase

Con las doce tareas en verde:

1. `php artisan test` y `php artisan test --parallel` pasan las dos.
2. `npm run build` compila.
3. `php artisan migrate:fresh --seed` deja el sistema navegable con productos.
4. Los tres ejemplos del spec están en `tests/Unit/EarningsTest.php` y dan $1.270.000, $1.080.000 y $220.000.

Queda para **Fase 7**: prorrateo del salario por días trabajados y anulación de ventas (reponer el stock que consumió y descontarla de la base de comisión del ciclo, sin borrar el registro).
