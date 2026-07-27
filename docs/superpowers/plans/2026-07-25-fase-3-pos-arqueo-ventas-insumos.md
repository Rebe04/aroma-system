# Fase 3 — Ventas (POS), Arqueo de Caja e Insumos — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build the vendor POS (multi-line cart with automatic multi-stock deduction), the cash-shift/arqueo system, and a unified supplies (insumos) catalog with per-branch stock, on top of the Fase 2 foundation.

**Architecture:** Reuse the Fase 2 patterns exactly — `#[Fillable]` models with `casts()`, immutable movement logs written by atomic `Action` classes (`DB::transaction` + `lockForUpdate`), FormRequests that force a Vendedor's branch, policies registered in `AppServiceProvider::boot`, Inertia shared `can` gates, and shadcn/ui React pages. Pricing is recalculated server-side and snapshotted per `sale_item`. A sale never blocks: the client warns pre-submit; the server always records and may leave stock negative.

**Tech Stack:** Laravel 13, Inertia v2, React 18, Tailwind v4, shadcn/ui, Pest v4, Ziggy routes.

## Global Constraints

- **Spec:** `docs/superpowers/specs/2026-07-25-fase-3-pos-arqueo-ventas-insumos-design.md` — the authority for every decision here.
- **Migration timestamps:** all new migrations use prefixes **after** `2026_07_24_120600`; use the `2026_07_25_1201xx…1209xx` sequence in the order below.
- **Money/ounces cast** `decimal:2`; **supply quantity** cast `decimal:3`. Enums cast to their `App\Enums` class.
- **Constant** `OZ_IN_ML = 29.5735` (PHP: `RegisterSale::OZ_IN_ML`; JS: `@/lib/format`).
- **Spanish** for all routes, UI copy, flash messages, and validation messages. Routes live inside the existing `Route::middleware('auth')` group in `routes/web.php`.
- **Immutable logs:** movement rows are never edited or deleted.
- **UUIDs** auto-generated in `booted()` (never fillable), mirroring `Perfume`.
- **Pagination** `paginate(15)->withQueryString()->through(...)`; flash success via `->with('success', …)`; integrity errors via `ValidationException::withMessages`.
- **Branch forcing:** any Vendedor-writable request overwrites `branch_id` with `$this->user()->branch_id` in `prepareForValidation()` (pattern: `RestockInventoryRequest`).
- **Money format** `formatCurrency` (COP), already in `@/lib/format`.
- Run tests with `php artisan test` (Pest). Frontend builds with `npm run build`; lint with `npm run lint` if present.

---

## File Structure

**Enums** (`app/Enums/`): `SupplyType.php`, `SupplyUnit.php`, `OunceSource.php`.

**Migrations** (`database/migrations/`, in order):
`2026_07_25_120100_create_categories_table`, `..120200_add_category_id_to_perfumes_table`, `..120300_create_supplies_table`, `..120400_create_supply_inventory_items_table`, `..120500_create_supply_inventory_logs_table`, `..120600_create_settings_table`, `..120700_create_shifts_table`, `..120800_create_sales_table`, `..120900_create_sale_items_table`.

**Models** (`app/Models/`): `Category`, `Supply`, `SupplyInventoryItem`, `SupplyInventoryLog`, `Setting`, `Shift`, `Sale`, `SaleItem`; edit `Perfume` (add `category()`).

**Actions** (`app/Actions/`): `OpenShift`, `CloseShift`, `AdjustInventory`, `AdjustSupplyInventory`, `RestockSupply`, `RegisterSale`.

**Policies** (`app/Policies/`): `CategoryPolicy`, `SupplyPolicy`, `SettingPolicy`, `ShiftPolicy`, `SalePolicy`, `SupplyInventoryItemPolicy`; edit `InventoryItemPolicy` (+`adjust`).

**Controllers** (`app/Http/Controllers/`): `CategoryController`, `SupplyController`, `SettingController`, `ShiftController`, `PosController`, `SaleController`, `SupplyInventoryController`, `SupplyRestockController`, `SupplyInventoryAdjustmentController`, `SupplyInventoryLogController`, `InventoryAdjustmentController`.

**FormRequests** (`app/Http/Requests/`): `StoreCategoryRequest`, `UpdateCategoryRequest`, `StoreSupplyRequest`, `UpdateSupplyRequest`, `UpdateSettingRequest`, `OpenShiftRequest`, `CloseShiftRequest`, `StoreSaleRequest`, `RestockSupplyRequest`, `AdjustInventoryRequest`, `AdjustSupplyInventoryRequest`.

**Factories** (`database/factories/`): `CategoryFactory`, `SupplyFactory`, `SupplyInventoryItemFactory`, `ShiftFactory`, `SaleFactory`, `SaleItemFactory`.

**Frontend** (`resources/js/`):
- Pages: `Pos/Index.jsx`, `Shifts/Index.jsx`, `Shifts/Show.jsx`, `Categories/{Index,Create,Edit}.jsx`, `Supplies/{Index,Create,Edit}.jsx`, `Settings/Edit.jsx`, `SupplyInventory/Index.jsx`.
- Components: `CategoryForm`, `SupplyForm`, `SupplyImage`, `RestockSupplyDialog`, `AdjustStockDialog`, `OpenShiftPanel`, `CloseShiftDialog`, `StockWarningDialog`, `PosLineBuilder`, `PosCart`.
- Edit: `AppSidebar.jsx`, `lib/format.js`, `Components/PerfumeForm.jsx`, `Pages/Inventory/Index.jsx` (tabs + Ajustar).

**Shared props:** edit `HandleInertiaRequests`.
**Routes:** edit `routes/web.php`.
**Seeder:** edit `DemoSeeder`.

---

## Task 1: Enums (SupplyType, SupplyUnit, OunceSource)

**Files:**
- Create: `app/Enums/SupplyType.php`, `app/Enums/SupplyUnit.php`, `app/Enums/OunceSource.php`
- Test: `tests/Unit/SupplyEnumsTest.php`

**Interfaces:**
- Produces: `SupplyType: string {Container='envase', Alcohol='alcohol', Pheromone='feromona', Other='otro'}` with `label(): string`, `tone(): string`, `options(): array`. `SupplyUnit: string {Unit='unidad', Liter='litro', Milliliter='ml', Drop='gota', Gram='gramo', Ounce='oz'}` with `label()`, `abbr()`, `options()`. `OunceSource: string {Manual='manual', Scale='scale'}` with `label()`. All `options()` return `array<int,array{value:string,label:string}>`, mirroring `ExpenseCategory::options()`.

- [ ] **Step 1: Write the failing test**

```php
<?php // tests/Unit/SupplyEnumsTest.php
use App\Enums\OunceSource;
use App\Enums\SupplyType;
use App\Enums\SupplyUnit;

it('exposes supply type values and options', function () {
    expect(SupplyType::Container->value)->toBe('envase')
        ->and(SupplyType::Pheromone->value)->toBe('feromona')
        ->and(SupplyType::Container->label())->toBe('Envase')
        ->and(SupplyType::options())->toContain(['value' => 'alcohol', 'label' => 'Alcohol']);
});

it('exposes supply unit abbreviations', function () {
    expect(SupplyUnit::Milliliter->abbr())->toBe('ml')
        ->and(SupplyUnit::Ounce->abbr())->toBe('oz')
        ->and(SupplyUnit::options())->toHaveCount(6);
});

it('exposes ounce source labels', function () {
    expect(OunceSource::Manual->value)->toBe('manual')
        ->and(OunceSource::Scale->label())->toBe('Gramera');
});
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `php artisan test --filter=SupplyEnumsTest`
Expected: FAIL (classes not found).

- [ ] **Step 3: Write the enums**

```php
<?php // app/Enums/SupplyType.php
namespace App\Enums;

enum SupplyType: string
{
    case Container = 'envase';
    case Alcohol = 'alcohol';
    case Pheromone = 'feromona';
    case Other = 'otro';

    public function label(): string
    {
        return match ($this) {
            self::Container => 'Envase',
            self::Alcohol => 'Alcohol',
            self::Pheromone => 'Feromona',
            self::Other => 'Otro',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Container => 'primary',
            self::Alcohol => 'info',
            self::Pheromone => 'secondary',
            self::Other => 'warning',
        };
    }

    /** @return array<int, array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(
            fn (self $t): array => ['value' => $t->value, 'label' => $t->label()],
            self::cases(),
        );
    }
}
```

```php
<?php // app/Enums/SupplyUnit.php
namespace App\Enums;

enum SupplyUnit: string
{
    case Unit = 'unidad';
    case Liter = 'litro';
    case Milliliter = 'ml';
    case Drop = 'gota';
    case Gram = 'gramo';
    case Ounce = 'oz';

    public function label(): string
    {
        return match ($this) {
            self::Unit => 'Unidad',
            self::Liter => 'Litro',
            self::Milliliter => 'Mililitro',
            self::Drop => 'Gota',
            self::Gram => 'Gramo',
            self::Ounce => 'Onza',
        };
    }

    public function abbr(): string
    {
        return match ($this) {
            self::Unit => 'u',
            self::Liter => 'L',
            self::Milliliter => 'ml',
            self::Drop => 'gotas',
            self::Gram => 'g',
            self::Ounce => 'oz',
        };
    }

    /** @return array<int, array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(
            fn (self $u): array => ['value' => $u->value, 'label' => $u->label()],
            self::cases(),
        );
    }
}
```

```php
<?php // app/Enums/OunceSource.php
namespace App\Enums;

enum OunceSource: string
{
    case Manual = 'manual';
    case Scale = 'scale';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Manual',
            self::Scale => 'Gramera',
        };
    }
}
```

- [ ] **Step 4: Run the test to verify it passes**

Run: `php artisan test --filter=SupplyEnumsTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Enums tests/Unit/SupplyEnumsTest.php
git commit -m "feat: add SupplyType, SupplyUnit and OunceSource enums"
```

---

## Task 2: Categories table + model + Perfume.category_id

**Files:**
- Create: `database/migrations/2026_07_25_120100_create_categories_table.php`, `database/migrations/2026_07_25_120200_add_category_id_to_perfumes_table.php`, `app/Models/Category.php`, `database/factories/CategoryFactory.php`
- Modify: `app/Models/Perfume.php` (add `belongsTo(Category)` + `category_id` fillable)
- Test: `tests/Feature/CategoryModelTest.php`

**Interfaces:**
- Produces: `Category` with fillable `['name','price_per_oz','is_active']`, cast `price_per_oz => 'decimal:2'`, `is_active => 'boolean'`, `SoftDeletes`, `scopeActive`, `perfumes(): HasMany`. `Perfume::category(): BelongsTo`, `category_id` fillable.

- [ ] **Step 1: Write the failing test**

```php
<?php // tests/Feature/CategoryModelTest.php
use App\Models\Category;
use App\Models\Perfume;

it('links a perfume to its category and exposes the per-ounce price', function () {
    $category = Category::create(['name' => 'Nicho', 'price_per_oz' => 30]);
    $perfume = Perfume::factory()->create(['category_id' => $category->id]);

    expect($perfume->category->name)->toBe('Nicho')
        ->and((float) $perfume->category->price_per_oz)->toBe(30.00)
        ->and($category->perfumes()->count())->toBe(1);
});

it('hides inactive categories from the active scope', function () {
    Category::create(['name' => 'Diseñador', 'price_per_oz' => 20, 'is_active' => false]);
    expect(Category::active()->count())->toBe(0);
});
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `php artisan test --filter=CategoryModelTest`
Expected: FAIL (`categories` table / `Category` missing).

- [ ] **Step 3: Write migrations, model, factory, and Perfume edit**

```php
<?php // database/migrations/2026_07_25_120100_create_categories_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->decimal('price_per_oz', 12, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
```

```php
<?php // database/migrations/2026_07_25_120200_add_category_id_to_perfumes_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('perfumes', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->after('description')
                ->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('perfumes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_id');
        });
    }
};
```

```php
<?php // app/Models/Category.php
namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'price_per_oz', 'is_active'])]
class Category extends Model
{
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return ['price_per_oz' => 'decimal:2', 'is_active' => 'boolean'];
    }

    /** @param Builder<Category> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function perfumes(): HasMany
    {
        return $this->hasMany(Perfume::class);
    }
}
```

```php
<?php // database/factories/CategoryFactory.php
namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Category> */
class CategoryFactory extends Factory
{
    protected $model = Category::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->word(),
            'price_per_oz' => fake()->randomFloat(2, 10, 40),
            'is_active' => true,
        ];
    }
}
```

Edit `app/Models/Perfume.php`: change the attribute to `#[Fillable(['name', 'description', 'category_id', 'is_active'])]`, add `use Illuminate\Database\Eloquent\Relations\BelongsTo;`, and add:

```php
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
```

- [ ] **Step 4: Run the test to verify it passes**

Run: `php artisan test --filter=CategoryModelTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add database/migrations/2026_07_25_1201* database/migrations/2026_07_25_1202* app/Models/Category.php app/Models/Perfume.php database/factories/CategoryFactory.php tests/Feature/CategoryModelTest.php
git commit -m "feat: add category model with per-ounce price and link to perfume"
```

---

## Task 3: Supplies table + model + factory

**Files:**
- Create: `database/migrations/2026_07_25_120300_create_supplies_table.php`, `app/Models/Supply.php`, `database/factories/SupplyFactory.php`
- Test: `tests/Feature/SupplyModelTest.php`

**Interfaces:**
- Produces: `Supply` fillable `['type','unit','name','price','capacity_ml','image_path','is_active']`; casts `type => SupplyType::class`, `unit => SupplyUnit::class`, `price => 'decimal:2'`, `capacity_ml => 'integer'`, `is_active => 'boolean'`; `SoftDeletes`; `scopeActive`; `scopeOfType(Builder,SupplyType)`; `supplyInventoryItems(): HasMany`. Factory states `container()`, `alcohol()`, `pheromone()`.

- [ ] **Step 1: Write the failing test**

```php
<?php // tests/Feature/SupplyModelTest.php
use App\Enums\SupplyType;
use App\Enums\SupplyUnit;
use App\Models\Supply;

it('casts type and unit to enums', function () {
    $supply = Supply::factory()->container()->create();
    expect($supply->type)->toBe(SupplyType::Container)
        ->and($supply->unit)->toBe(SupplyUnit::Unit);
});

it('filters supplies by type with the ofType scope', function () {
    Supply::factory()->container()->create();
    Supply::factory()->alcohol()->create();
    expect(Supply::ofType(SupplyType::Alcohol)->count())->toBe(1);
});
```

- [ ] **Step 2: Run to verify it fails**

Run: `php artisan test --filter=SupplyModelTest` → FAIL.

- [ ] **Step 3: Write migration, model, factory**

```php
<?php // database/migrations/2026_07_25_120300_create_supplies_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplies', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->string('unit');
            $table->string('name');
            $table->decimal('price', 12, 2)->nullable();
            $table->unsignedInteger('capacity_ml')->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplies');
    }
};
```

```php
<?php // app/Models/Supply.php
namespace App\Models;

use App\Enums\SupplyType;
use App\Enums\SupplyUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['type', 'unit', 'name', 'price', 'capacity_ml', 'image_path', 'is_active'])]
class Supply extends Model
{
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'type' => SupplyType::class,
            'unit' => SupplyUnit::class,
            'price' => 'decimal:2',
            'capacity_ml' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @param Builder<Supply> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @param Builder<Supply> $query */
    public function scopeOfType(Builder $query, SupplyType $type): void
    {
        $query->where('type', $type->value);
    }

    public function supplyInventoryItems(): HasMany
    {
        return $this->hasMany(SupplyInventoryItem::class);
    }
}
```

```php
<?php // database/factories/SupplyFactory.php
namespace Database\Factories;

use App\Enums\SupplyType;
use App\Enums\SupplyUnit;
use App\Models\Supply;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Supply> */
class SupplyFactory extends Factory
{
    protected $model = Supply::class;

    public function definition(): array
    {
        return [
            'type' => SupplyType::Other,
            'unit' => SupplyUnit::Unit,
            'name' => fake()->words(2, true),
            'price' => null,
            'capacity_ml' => null,
            'image_path' => null,
            'is_active' => true,
        ];
    }

    public function container(int $capacityMl = 100, float $price = 0): static
    {
        return $this->state(fn () => [
            'type' => SupplyType::Container,
            'unit' => SupplyUnit::Unit,
            'name' => "Envase {$capacityMl}ml",
            'price' => $price,
            'capacity_ml' => $capacityMl,
        ]);
    }

    public function alcohol(): static
    {
        return $this->state(fn () => [
            'type' => SupplyType::Alcohol,
            'unit' => SupplyUnit::Liter,
            'name' => 'Alcohol etílico',
        ]);
    }

    public function pheromone(): static
    {
        return $this->state(fn () => [
            'type' => SupplyType::Pheromone,
            'unit' => SupplyUnit::Drop,
            'name' => 'Feromona',
        ]);
    }
}
```

- [ ] **Step 4: Run to verify it passes**

Run: `php artisan test --filter=SupplyModelTest` → PASS.

- [ ] **Step 5: Commit**

```bash
git add database/migrations/2026_07_25_1203* app/Models/Supply.php database/factories/SupplyFactory.php tests/Feature/SupplyModelTest.php
git commit -m "feat: add unified Supply model with type and unit"
```

---

## Task 4: Supply inventory items + logs (tables, models, factory)

**Files:**
- Create: `database/migrations/2026_07_25_120400_create_supply_inventory_items_table.php`, `database/migrations/2026_07_25_120500_create_supply_inventory_logs_table.php`, `app/Models/SupplyInventoryItem.php`, `app/Models/SupplyInventoryLog.php`, `database/factories/SupplyInventoryItemFactory.php`
- Test: `tests/Feature/SupplyInventoryModelTest.php`

**Interfaces:**
- Produces: `SupplyInventoryItem` fillable `['branch_id','supply_id','quantity']`, cast `quantity => 'decimal:3'`, `branch()`, `supply()`, `logs(): HasMany`. `SupplyInventoryLog` fillable `['supply_inventory_item_id','user_id','quantity_before','quantity_after','note']`, casts the two quantities `decimal:3`, `item(): BelongsTo`. Unique `(branch_id, supply_id)`.

- [ ] **Step 1: Write the failing test**

```php
<?php // tests/Feature/SupplyInventoryModelTest.php
use App\Models\Branch;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;

it('stores supply stock per branch with three-decimal precision', function () {
    $item = SupplyInventoryItem::factory()->create([
        'branch_id' => Branch::factory()->create()->id,
        'supply_id' => Supply::factory()->alcohol()->create()->id,
        'quantity' => 2.505,
    ]);
    expect((float) $item->fresh()->quantity)->toBe(2.505);
});

it('rejects a duplicate branch/supply pair', function () {
    $branch = Branch::factory()->create();
    $supply = Supply::factory()->container()->create();
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $supply->id]);

    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $supply->id]);
})->throws(Illuminate\Database\QueryException::class);
```

- [ ] **Step 2: Run to verify it fails**

Run: `php artisan test --filter=SupplyInventoryModelTest` → FAIL.

- [ ] **Step 3: Write migrations, models, factory**

```php
<?php // database/migrations/2026_07_25_120400_create_supply_inventory_items_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supply_inventory_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supply_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 12, 3)->default(0);
            $table->timestamps();
            $table->unique(['branch_id', 'supply_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supply_inventory_items');
    }
};
```

```php
<?php // database/migrations/2026_07_25_120500_create_supply_inventory_logs_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supply_inventory_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supply_inventory_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('quantity_before', 12, 3);
            $table->decimal('quantity_after', 12, 3);
            $table->string('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supply_inventory_logs');
    }
};
```

```php
<?php // app/Models/SupplyInventoryItem.php
namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['branch_id', 'supply_id', 'quantity'])]
class SupplyInventoryItem extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function supply(): BelongsTo
    {
        return $this->belongsTo(Supply::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(SupplyInventoryLog::class);
    }
}
```

```php
<?php // app/Models/SupplyInventoryLog.php
namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['supply_inventory_item_id', 'user_id', 'quantity_before', 'quantity_after', 'note'])]
class SupplyInventoryLog extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['quantity_before' => 'decimal:3', 'quantity_after' => 'decimal:3'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(SupplyInventoryItem::class, 'supply_inventory_item_id');
    }
}
```

```php
<?php // database/factories/SupplyInventoryItemFactory.php
namespace Database\Factories;

use App\Models\Branch;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SupplyInventoryItem> */
class SupplyInventoryItemFactory extends Factory
{
    protected $model = SupplyInventoryItem::class;

    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'supply_id' => Supply::factory(),
            'quantity' => fake()->randomFloat(3, 0, 100),
        ];
    }
}
```

- [ ] **Step 4: Run to verify it passes**

Run: `php artisan test --filter=SupplyInventoryModelTest` → PASS.

- [ ] **Step 5: Commit**

```bash
git add database/migrations/2026_07_25_1204* database/migrations/2026_07_25_1205* app/Models/SupplyInventoryItem.php app/Models/SupplyInventoryLog.php database/factories/SupplyInventoryItemFactory.php tests/Feature/SupplyInventoryModelTest.php
git commit -m "feat: add per-branch supply stock with immutable movement log"
```

---

## Task 5: Settings table + model (cached key/value)

**Files:**
- Create: `database/migrations/2026_07_25_120600_create_settings_table.php`, `app/Models/Setting.php`
- Test: `tests/Feature/SettingModelTest.php`

**Interfaces:**
- Produces: `Setting::get(string $key, ?string $default = null): ?string` and `Setting::set(string $key, ?string $value): void`, request-memoized (memo cleared on `set`). Fillable `['key','value']`.

- [ ] **Step 1: Write the failing test**

```php
<?php // tests/Feature/SettingModelTest.php
use App\Models\Setting;

it('reads a default when the key is missing and persists on set', function () {
    expect(Setting::get('pheromone_price_per_drop', '0'))->toBe('0');

    Setting::set('pheromone_price_per_drop', '500');

    expect(Setting::get('pheromone_price_per_drop'))->toBe('500')
        ->and(Setting::where('key', 'pheromone_price_per_drop')->count())->toBe(1);
});

it('overwrites an existing key without duplicating the row', function () {
    Setting::set('alcohol_supply_id', '3');
    Setting::set('alcohol_supply_id', '4');
    expect(Setting::get('alcohol_supply_id'))->toBe('4')
        ->and(Setting::where('key', 'alcohol_supply_id')->count())->toBe(1);
});
```

- [ ] **Step 2: Run to verify it fails**

Run: `php artisan test --filter=SettingModelTest` → FAIL.

- [ ] **Step 3: Write migration + model**

```php
<?php // database/migrations/2026_07_25_120600_create_settings_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
```

```php
<?php // app/Models/Setting.php
namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['key', 'value'])]
class Setting extends Model
{
    /**
     * Request-lifetime memo of every key/value pair. Loaded once on first
     * read and invalidated whenever a value is written, so the POS and the
     * RegisterSale action can look up designated supplies without hammering
     * the table per line.
     *
     * @var array<string, string|null>|null
     */
    protected static ?array $memo = null;

    public static function get(string $key, ?string $default = null): ?string
    {
        static::$memo ??= static::query()->pluck('value', 'key')->all();

        return static::$memo[$key] ?? $default;
    }

    public static function set(string $key, ?string $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        static::$memo = null;
    }
}
```

- [ ] **Step 4: Run to verify it passes**

Run: `php artisan test --filter=SettingModelTest` → PASS.

- [ ] **Step 5: Commit**

```bash
git add database/migrations/2026_07_25_1206* app/Models/Setting.php tests/Feature/SettingModelTest.php
git commit -m "feat: add cached key/value settings store"
```

---

## Task 6: Shifts table + model + factory

**Files:**
- Create: `database/migrations/2026_07_25_120700_create_shifts_table.php`, `app/Models/Shift.php`, `database/factories/ShiftFactory.php`
- Test: `tests/Feature/ShiftModelTest.php`

**Interfaces:**
- Produces: `Shift` fillable `['user_id','branch_id','opened_at','closed_at','opening_float','counted_amount','sales_total','sales_count','difference','note']`; casts `opened_at`/`closed_at` `datetime`, money `decimal:2`, `sales_count` `integer`; auto `uuid` in `booted()`; `scopeOpen(Builder)` (`whereNull('closed_at')`); `user()`, `branch()`, `sales(): HasMany`; helper `isOpen(): bool`. Factory default = open shift; state `closed()`.

- [ ] **Step 1: Write the failing test**

```php
<?php // tests/Feature/ShiftModelTest.php
use App\Models\Shift;

it('assigns a uuid and reports open state', function () {
    $shift = Shift::factory()->create();
    expect($shift->uuid)->not->toBeNull()
        ->and($shift->isOpen())->toBeTrue()
        ->and(Shift::open()->count())->toBe(1);
});

it('reports a closed shift as not open', function () {
    $shift = Shift::factory()->closed()->create();
    expect($shift->isOpen())->toBeFalse()
        ->and(Shift::open()->count())->toBe(0);
});
```

- [ ] **Step 2: Run to verify it fails** → `php artisan test --filter=ShiftModelTest` → FAIL.

- [ ] **Step 3: Write migration, model, factory**

```php
<?php // database/migrations/2026_07_25_120700_create_shifts_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->decimal('opening_float', 12, 2)->default(0);
            $table->decimal('counted_amount', 12, 2)->nullable();
            $table->decimal('sales_total', 12, 2)->nullable();
            $table->unsignedInteger('sales_count')->nullable();
            $table->decimal('difference', 12, 2)->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'closed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shifts');
    }
};
```

```php
<?php // app/Models/Shift.php
namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['user_id', 'branch_id', 'opened_at', 'closed_at', 'opening_float', 'counted_amount', 'sales_total', 'sales_count', 'difference', 'note'])]
class Shift extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'opening_float' => 'decimal:2',
            'counted_amount' => 'decimal:2',
            'sales_total' => 'decimal:2',
            'sales_count' => 'integer',
            'difference' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Shift $shift): void {
            $shift->uuid ??= (string) Str::uuid();
        });
    }

    /** @param Builder<Shift> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('closed_at');
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }
}
```

```php
<?php // database/factories/ShiftFactory.php
namespace Database\Factories;

use App\Models\Branch;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Shift> */
class ShiftFactory extends Factory
{
    protected $model = Shift::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'branch_id' => Branch::factory(),
            'opened_at' => now()->subHours(2),
            'closed_at' => null,
            'opening_float' => 1000,
        ];
    }

    public function closed(): static
    {
        return $this->state(fn () => [
            'closed_at' => now(),
            'counted_amount' => 1000,
            'sales_total' => 0,
            'sales_count' => 0,
            'difference' => 0,
        ]);
    }
}
```

- [ ] **Step 4: Run to verify it passes** → PASS.

- [ ] **Step 5: Commit**

```bash
git add database/migrations/2026_07_25_1207* app/Models/Shift.php database/factories/ShiftFactory.php tests/Feature/ShiftModelTest.php
git commit -m "feat: add shift model for cash arqueo"
```

---

## Task 7: Sales + sale_items tables + models + factories

**Files:**
- Create: `database/migrations/2026_07_25_120800_create_sales_table.php`, `database/migrations/2026_07_25_120900_create_sale_items_table.php`, `app/Models/Sale.php`, `app/Models/SaleItem.php`, `database/factories/SaleFactory.php`, `database/factories/SaleItemFactory.php`
- Test: `tests/Feature/SaleModelTest.php`

**Interfaces:**
- Produces: `Sale` fillable `['shift_id','user_id','branch_id','total']`, cast `total => 'decimal:2'`, auto `uuid`, `shift()`, `user()`, `branch()`, `items(): HasMany`. `SaleItem` fillable `['container_id','perfume_id','ounces','pheromone_drops','price_per_oz','container_price','pheromone_price_per_drop','line_total','ounce_source']`; casts money `decimal:2`, `ounces => 'decimal:2'`, `pheromone_drops => 'integer'`, `ounce_source => OunceSource::class`; `sale()`, `container(): BelongsTo` (Supply, `container_id`), `perfume()`.

- [ ] **Step 1: Write the failing test**

```php
<?php // tests/Feature/SaleModelTest.php
use App\Enums\OunceSource;
use App\Models\Sale;
use App\Models\SaleItem;

it('assigns a uuid ticket number and sums its items', function () {
    $sale = Sale::factory()->create(['total' => 0]);
    SaleItem::factory()->for($sale)->create(['line_total' => 1500]);

    expect($sale->uuid)->not->toBeNull()
        ->and($sale->items()->sum('line_total'))->toEqual(1500);
});

it('casts the ounce source to its enum', function () {
    $item = SaleItem::factory()->create(['ounce_source' => 'manual']);
    expect($item->ounce_source)->toBe(OunceSource::Manual);
});
```

- [ ] **Step 2: Run to verify it fails** → FAIL.

- [ ] **Step 3: Write migrations, models, factories**

```php
<?php // database/migrations/2026_07_25_120800_create_sales_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('shift_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->decimal('total', 12, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales');
    }
};
```

```php
<?php // database/migrations/2026_07_25_120900_create_sale_items_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('container_id')->constrained('supplies')->cascadeOnDelete();
            $table->foreignId('perfume_id')->constrained()->cascadeOnDelete();
            $table->decimal('ounces', 10, 2);
            $table->unsignedInteger('pheromone_drops')->default(0);
            $table->decimal('price_per_oz', 12, 2);
            $table->decimal('container_price', 12, 2);
            $table->decimal('pheromone_price_per_drop', 12, 2);
            $table->decimal('line_total', 12, 2);
            $table->string('ounce_source')->default('manual');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_items');
    }
};
```

```php
<?php // app/Models/Sale.php
namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['shift_id', 'user_id', 'branch_id', 'total'])]
class Sale extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['total' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::creating(function (Sale $sale): void {
            $sale->uuid ??= (string) Str::uuid();
        });
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }
}
```

```php
<?php // app/Models/SaleItem.php
namespace App\Models;

use App\Enums\OunceSource;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['container_id', 'perfume_id', 'ounces', 'pheromone_drops', 'price_per_oz', 'container_price', 'pheromone_price_per_drop', 'line_total', 'ounce_source'])]
class SaleItem extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'ounces' => 'decimal:2',
            'pheromone_drops' => 'integer',
            'price_per_oz' => 'decimal:2',
            'container_price' => 'decimal:2',
            'pheromone_price_per_drop' => 'decimal:2',
            'line_total' => 'decimal:2',
            'ounce_source' => OunceSource::class,
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function container(): BelongsTo
    {
        return $this->belongsTo(Supply::class, 'container_id');
    }

    public function perfume(): BelongsTo
    {
        return $this->belongsTo(Perfume::class);
    }
}
```

```php
<?php // database/factories/SaleFactory.php
namespace Database\Factories;

use App\Models\Branch;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Sale> */
class SaleFactory extends Factory
{
    protected $model = Sale::class;

    public function definition(): array
    {
        return [
            'shift_id' => Shift::factory(),
            'user_id' => User::factory(),
            'branch_id' => Branch::factory(),
            'total' => fake()->randomFloat(2, 1000, 20000),
        ];
    }
}
```

```php
<?php // database/factories/SaleItemFactory.php
namespace Database\Factories;

use App\Models\Perfume;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Supply;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SaleItem> */
class SaleItemFactory extends Factory
{
    protected $model = SaleItem::class;

    public function definition(): array
    {
        return [
            'sale_id' => Sale::factory(),
            'container_id' => Supply::factory()->container(),
            'perfume_id' => Perfume::factory(),
            'ounces' => 2,
            'pheromone_drops' => 0,
            'price_per_oz' => 20,
            'container_price' => 0,
            'pheromone_price_per_drop' => 500,
            'line_total' => 40,
            'ounce_source' => 'manual',
        ];
    }
}
```

- [ ] **Step 4: Run to verify it passes** → PASS.

- [ ] **Step 5: Commit**

```bash
git add database/migrations/2026_07_25_1208* database/migrations/2026_07_25_1209* app/Models/Sale.php app/Models/SaleItem.php database/factories/SaleFactory.php database/factories/SaleItemFactory.php tests/Feature/SaleModelTest.php
git commit -m "feat: add sale and sale_item models with price snapshots"
```

---

## Task 8: OpenShift + CloseShift Actions

**Files:**
- Create: `app/Actions/OpenShift.php`, `app/Actions/CloseShift.php`
- Test: `tests/Feature/ShiftActionsTest.php`

**Interfaces:**
- Consumes: `Shift`, `Sale`, `User`.
- Produces: `OpenShift::handle(User $actor, float $openingFloat): Shift` — throws `ValidationException` (key `opening_float`) if the actor already has an open shift or has no branch. `CloseShift::handle(Shift $shift, float $countedAmount, ?string $note): Shift` — snapshots `sales_count`/`sales_total`, sets `difference = countedAmount − (opening_float + sales_total)`, sets `closed_at`; throws `ValidationException` (key `counted_amount`) if already closed.

- [ ] **Step 1: Write the failing test**

```php
<?php // tests/Feature/ShiftActionsTest.php
use App\Actions\CloseShift;
use App\Actions\OpenShift;
use App\Models\Branch;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Validation\ValidationException;

it('opens a shift for a user with a branch', function () {
    $user = User::factory()->create(['branch_id' => Branch::factory()->create()->id]);
    $shift = app(OpenShift::class)->handle($user, 1500);
    expect($shift->isOpen())->toBeTrue()
        ->and((float) $shift->opening_float)->toBe(1500.00);
});

it('refuses a second open shift for the same user', function () {
    $user = User::factory()->create(['branch_id' => Branch::factory()->create()->id]);
    app(OpenShift::class)->handle($user, 1000);
    app(OpenShift::class)->handle($user, 1000);
})->throws(ValidationException::class);

it('refuses to open without a branch', function () {
    $user = User::factory()->create(['branch_id' => null]);
    app(OpenShift::class)->handle($user, 1000);
})->throws(ValidationException::class);

it('closes a shift and computes the difference against float plus sales', function () {
    $user = User::factory()->create(['branch_id' => Branch::factory()->create()->id]);
    $shift = app(OpenShift::class)->handle($user, 1000);
    Sale::factory()->for($shift)->create(['total' => 2500]);
    Sale::factory()->for($shift)->create(['total' => 500]);

    $closed = app(CloseShift::class)->handle($shift, 4200, 'ok');

    expect($closed->sales_count)->toBe(2)
        ->and((float) $closed->sales_total)->toBe(3000.00)
        ->and((float) $closed->difference)->toBe(200.00) // 4200 - (1000 + 3000)
        ->and($closed->isOpen())->toBeFalse();
});

it('refuses to close an already closed shift', function () {
    $shift = Shift::factory()->closed()->create();
    app(CloseShift::class)->handle($shift, 1000, null);
})->throws(ValidationException::class);
```

- [ ] **Step 2: Run to verify it fails** → `php artisan test --filter=ShiftActionsTest` → FAIL.

- [ ] **Step 3: Write the Actions**

```php
<?php // app/Actions/OpenShift.php
namespace App\Actions;

use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OpenShift
{
    public function handle(User $actor, float $openingFloat): Shift
    {
        return DB::transaction(function () use ($actor, $openingFloat) {
            if ($actor->branch_id === null) {
                throw ValidationException::withMessages([
                    'opening_float' => 'Necesitás una sucursal asignada para abrir turno.',
                ]);
            }

            $hasOpen = Shift::query()
                ->where('user_id', $actor->id)
                ->whereNull('closed_at')
                ->lockForUpdate()
                ->exists();

            if ($hasOpen) {
                throw ValidationException::withMessages([
                    'opening_float' => 'Ya tenés un turno abierto.',
                ]);
            }

            return Shift::create([
                'user_id' => $actor->id,
                'branch_id' => $actor->branch_id,
                'opened_at' => now(),
                'opening_float' => $openingFloat,
            ]);
        });
    }
}
```

```php
<?php // app/Actions/CloseShift.php
namespace App\Actions;

use App\Models\Sale;
use App\Models\Shift;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CloseShift
{
    public function handle(Shift $shift, float $countedAmount, ?string $note): Shift
    {
        return DB::transaction(function () use ($shift, $countedAmount, $note) {
            $shift = Shift::query()->whereKey($shift->id)->lockForUpdate()->firstOrFail();

            if (! $shift->isOpen()) {
                throw ValidationException::withMessages([
                    'counted_amount' => 'Este turno ya fue cerrado.',
                ]);
            }

            $aggregate = Sale::query()
                ->where('shift_id', $shift->id)
                ->selectRaw('COUNT(*) as sales_count, COALESCE(SUM(total), 0) as sales_total')
                ->first();

            $salesCount = (int) $aggregate->sales_count;
            $salesTotal = (float) $aggregate->sales_total;
            $difference = round($countedAmount - ((float) $shift->opening_float + $salesTotal), 2);

            $shift->update([
                'closed_at' => now(),
                'counted_amount' => $countedAmount,
                'sales_total' => $salesTotal,
                'sales_count' => $salesCount,
                'difference' => $difference,
                'note' => $note,
            ]);

            return $shift;
        });
    }
}
```

- [ ] **Step 4: Run to verify it passes** → PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Actions/OpenShift.php app/Actions/CloseShift.php tests/Feature/ShiftActionsTest.php
git commit -m "feat: add open and close shift actions with arqueo totals"
```

---

## Task 9: Adjust + RestockSupply Actions (stock reconciliation)

**Files:**
- Create: `app/Actions/AdjustInventory.php`, `app/Actions/AdjustSupplyInventory.php`, `app/Actions/RestockSupply.php`
- Test: `tests/Feature/StockAdjustmentActionsTest.php`

**Interfaces:**
- Consumes: `InventoryItem`, `InventoryLog`, `SupplyInventoryItem`, `SupplyInventoryLog`.
- Produces:
  - `AdjustInventory::handle(int $branchId, int $perfumeId, float $quantity, string $reason, int $actorId): InventoryItem` — sets absolute `quantity_oz` (rounded 2), logs `note = $reason`.
  - `AdjustSupplyInventory::handle(int $branchId, int $supplyId, float $quantity, string $reason, int $actorId): SupplyInventoryItem` — sets absolute `quantity` (rounded 3), logs `note = $reason`.
  - `RestockSupply::add(int $branchId, int $supplyId, float $quantity, int $actorId): SupplyInventoryItem` — adds `quantity` (rounded 3), logs (no note). Mirrors `RestockInventory::add`.

- [ ] **Step 1: Write the failing test**

```php
<?php // tests/Feature/StockAdjustmentActionsTest.php
use App\Actions\AdjustInventory;
use App\Actions\AdjustSupplyInventory;
use App\Actions\RestockSupply;
use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\Perfume;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
use App\Models\User;

it('sets an extract stock to an absolute quantity and logs the reason', function () {
    $branch = Branch::factory()->create();
    $perfume = Perfume::factory()->create();
    $actor = User::factory()->create();
    InventoryItem::factory()->create(['branch_id' => $branch->id, 'perfume_id' => $perfume->id, 'quantity_oz' => 10]);

    $item = app(AdjustInventory::class)->handle($branch->id, $perfume->id, 8.5, 'Merma servida de más', $actor->id);

    expect((float) $item->quantity_oz)->toBe(8.50)
        ->and($item->logs()->latest('id')->first()->note)->toBe('Merma servida de más');
});

it('restocks a supply by adding to its quantity', function () {
    $branch = Branch::factory()->create();
    $supply = Supply::factory()->alcohol()->create();
    $actor = User::factory()->create();
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $supply->id, 'quantity' => 2]);

    $item = app(RestockSupply::class)->add($branch->id, $supply->id, 1.5, $actor->id);

    expect((float) $item->quantity)->toBe(3.5);
});

it('adjusts a supply to an absolute quantity, allowing a decrease', function () {
    $branch = Branch::factory()->create();
    $supply = Supply::factory()->container()->create();
    $actor = User::factory()->create();
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $supply->id, 'quantity' => 50]);

    $item = app(AdjustSupplyInventory::class)->handle($branch->id, $supply->id, 42, 'Conteo físico', $actor->id);

    expect((float) $item->quantity)->toBe(42.0);
});
```

- [ ] **Step 2: Run to verify it fails** → FAIL.

- [ ] **Step 3: Write the Actions**

```php
<?php // app/Actions/AdjustInventory.php
namespace App\Actions;

use App\Models\InventoryItem;
use App\Models\InventoryLog;
use Illuminate\Support\Facades\DB;

class AdjustInventory
{
    /**
     * Set a branch's extract stock to an absolute figure (reconcile physical
     * vs system, record mermas). Writes an immutable log carrying the reason.
     * May lower the quantity, unlike RestockInventory which only adds.
     */
    public function handle(int $branchId, int $perfumeId, float $quantity, string $reason, int $actorId): InventoryItem
    {
        return DB::transaction(function () use ($branchId, $perfumeId, $quantity, $reason, $actorId) {
            $item = InventoryItem::query()
                ->where('branch_id', $branchId)
                ->where('perfume_id', $perfumeId)
                ->lockForUpdate()
                ->first();

            $item ??= InventoryItem::create([
                'branch_id' => $branchId,
                'perfume_id' => $perfumeId,
                'quantity_oz' => 0,
            ]);

            $before = (float) $item->quantity_oz;
            $after = round($quantity, 2);

            $item->update(['quantity_oz' => $after]);

            InventoryLog::create([
                'inventory_item_id' => $item->id,
                'user_id' => $actorId,
                'quantity_before' => $before,
                'quantity_after' => $after,
                'note' => $reason,
            ]);

            return $item;
        });
    }
}
```

```php
<?php // app/Actions/AdjustSupplyInventory.php
namespace App\Actions;

use App\Models\SupplyInventoryItem;
use App\Models\SupplyInventoryLog;
use Illuminate\Support\Facades\DB;

class AdjustSupplyInventory
{
    public function handle(int $branchId, int $supplyId, float $quantity, string $reason, int $actorId): SupplyInventoryItem
    {
        return DB::transaction(function () use ($branchId, $supplyId, $quantity, $reason, $actorId) {
            $item = SupplyInventoryItem::query()
                ->where('branch_id', $branchId)
                ->where('supply_id', $supplyId)
                ->lockForUpdate()
                ->first();

            $item ??= SupplyInventoryItem::create([
                'branch_id' => $branchId,
                'supply_id' => $supplyId,
                'quantity' => 0,
            ]);

            $before = (float) $item->quantity;
            $after = round($quantity, 3);

            $item->update(['quantity' => $after]);

            SupplyInventoryLog::create([
                'supply_inventory_item_id' => $item->id,
                'user_id' => $actorId,
                'quantity_before' => $before,
                'quantity_after' => $after,
                'note' => $reason,
            ]);

            return $item;
        });
    }
}
```

```php
<?php // app/Actions/RestockSupply.php
namespace App\Actions;

use App\Models\SupplyInventoryItem;
use App\Models\SupplyInventoryLog;
use Illuminate\Support\Facades\DB;

class RestockSupply
{
    /**
     * Add quantity to a branch's supply stock, in the supply's own unit,
     * appending an immutable movement. Mirrors RestockInventory; the unique
     * (branch_id, supply_id) index is the backstop against a duplicate row.
     */
    public function add(int $branchId, int $supplyId, float $quantity, int $actorId): SupplyInventoryItem
    {
        return DB::transaction(function () use ($branchId, $supplyId, $quantity, $actorId) {
            $item = SupplyInventoryItem::query()
                ->where('branch_id', $branchId)
                ->where('supply_id', $supplyId)
                ->lockForUpdate()
                ->first();

            $item ??= SupplyInventoryItem::create([
                'branch_id' => $branchId,
                'supply_id' => $supplyId,
                'quantity' => 0,
            ]);

            $before = (float) $item->quantity;
            $after = round($before + $quantity, 3);

            $item->update(['quantity' => $after]);

            SupplyInventoryLog::create([
                'supply_inventory_item_id' => $item->id,
                'user_id' => $actorId,
                'quantity_before' => $before,
                'quantity_after' => $after,
            ]);

            return $item;
        });
    }
}
```

- [ ] **Step 4: Run to verify it passes** → PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Actions/AdjustInventory.php app/Actions/AdjustSupplyInventory.php app/Actions/RestockSupply.php tests/Feature/StockAdjustmentActionsTest.php
git commit -m "feat: add stock adjustment and supply restock actions"
```

---

## Task 10: RegisterSale Action (atomic multi-stock deduction)

**Files:**
- Create: `app/Actions/RegisterSale.php`
- Test: `tests/Feature/RegisterSaleTest.php`

**Interfaces:**
- Consumes: `Shift` (open, resolved from actor), `Perfume` (+`category`), `Supply`, `Setting`, `InventoryItem`/`InventoryLog`, `SupplyInventoryItem`/`SupplyInventoryLog`, `OunceSource`.
- Produces: `RegisterSale::OZ_IN_ML = 29.5735` and
  `RegisterSale::handle(User $actor, array $lines, OunceSource $source = OunceSource::Manual): array` returning `['sale' => Sale, 'shortages' => array<int,string>]`.
  Each `$lines` entry: `['container_id'=>int, 'perfume_id'=>int, 'ounces'=>float, 'pheromone_drops'=>int]`. Throws `ModelNotFoundException` if the actor has no open shift (the POS guarantees one).

- [ ] **Step 1: Write the failing test**

```php
<?php // tests/Feature/RegisterSaleTest.php
use App\Actions\OpenShift;
use App\Actions\RegisterSale;
use App\Enums\OunceSource;
use App\Models\Branch;
use App\Models\Category;
use App\Models\InventoryItem;
use App\Models\Perfume;
use App\Models\Setting;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
use App\Models\User;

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
    ]);

    $sale = $result['sale'];
    expect((float) $sale->total)->toBe(3070.00)
        ->and($sale->items)->toHaveCount(2)
        ->and((float) $sale->items[0]->line_total)->toBe(40.00)
        ->and((float) $sale->items[1]->line_total)->toBe(3030.00)
        ->and($sale->items[1]->ounce_source)->toBe(OunceSource::Manual);
});

it('deducts extract ounces, container units, alcohol fill and pheromone drops', function () {
    $f = saleFixture();
    app(RegisterSale::class)->handle($f['user'], [
        ['container_id' => $f['free']->id, 'perfume_id' => $f['perfumeD']->id, 'ounces' => 2, 'pheromone_drops' => 3],
    ]);

    // extract: 5 - 2 = 3 oz
    expect((float) InventoryItem::where('perfume_id', $f['perfumeD']->id)->first()->quantity_oz)->toBe(3.00);
    // container: 10 - 1 = 9 units
    expect((float) SupplyInventoryItem::where('supply_id', $f['free']->id)->first()->quantity)->toBe(9.0);
    // alcohol fill: max(0, 100 - 2*29.5735) = 40.853 ml -> /1000 L
    $alcoholLeft = (float) SupplyInventoryItem::where('supply_id', $f['alcohol']->id)->first()->quantity;
    expect($alcoholLeft)->toBe(round(5 - round(max(0, 100 - 2 * 29.5735) / 1000, 3), 3)); // 4.959
    // pheromone: 100 - 3 = 97 drops
    expect((float) SupplyInventoryItem::where('supply_id', $f['pheromone']->id)->first()->quantity)->toBe(97.0);
});

it('never blocks and leaves stock negative, reporting shortages', function () {
    $f = saleFixture();
    $result = app(RegisterSale::class)->handle($f['user'], [
        ['container_id' => $f['free']->id, 'perfume_id' => $f['perfumeD']->id, 'ounces' => 9, 'pheromone_drops' => 0],
    ]);
    expect((float) InventoryItem::where('perfume_id', $f['perfumeD']->id)->first()->quantity_oz)->toBe(-4.00)
        ->and($result['shortages'])->toContain($f['perfumeD']->name);
});

it('aggregates a repeated perfume and container into single deductions and one log each', function () {
    $f = saleFixture();
    app(RegisterSale::class)->handle($f['user'], [
        ['container_id' => $f['free']->id, 'perfume_id' => $f['perfumeD']->id, 'ounces' => 1, 'pheromone_drops' => 0],
        ['container_id' => $f['free']->id, 'perfume_id' => $f['perfumeD']->id, 'ounces' => 1, 'pheromone_drops' => 0],
    ]);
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
    ]);
    expect((float) SupplyInventoryItem::where('supply_id', $f['alcohol']->id)->first()->quantity)->toBe(5.0)
        ->and((float) SupplyInventoryItem::where('supply_id', $f['pheromone']->id)->first()->quantity)->toBe(100.0);
});
```

- [ ] **Step 2: Run to verify it fails** → `php artisan test --filter=RegisterSaleTest` → FAIL.

- [ ] **Step 3: Write the Action**

```php
<?php // app/Actions/RegisterSale.php
namespace App\Actions;

use App\Enums\OunceSource;
use App\Enums\SupplyUnit;
use App\Models\InventoryItem;
use App\Models\InventoryLog;
use App\Models\Perfume;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
use App\Models\SupplyInventoryLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RegisterSale
{
    public const OZ_IN_ML = 29.5735;

    /**
     * Register a sale and deduct every stock it consumes in one atomic
     * transaction. Nothing blocks on shortage: stock may go negative and the
     * offending components are returned so the POS can nudge a restock.
     *
     * @param  array<int, array{container_id:int, perfume_id:int, ounces:float, pheromone_drops:int}>  $lines
     * @return array{sale: Sale, shortages: array<int, string>}
     */
    public function handle(User $actor, array $lines, OunceSource $source = OunceSource::Manual): array
    {
        return DB::transaction(function () use ($actor, $lines, $source) {
            $shift = Shift::query()
                ->where('user_id', $actor->id)
                ->whereNull('closed_at')
                ->lockForUpdate()
                ->firstOrFail();

            $branchId = $shift->branch_id;

            $perfumes = Perfume::query()->with('category')
                ->whereIn('id', collect($lines)->pluck('perfume_id')->unique())
                ->get()->keyBy('id');
            $containers = Supply::query()
                ->whereIn('id', collect($lines)->pluck('container_id')->unique())
                ->get()->keyBy('id');
            $dropPrice = (float) Setting::get('pheromone_price_per_drop', '0');

            $itemsData = [];
            $total = 0.0;
            $fillMl = 0.0;
            $totalDrops = 0;
            $ozByPerfume = [];
            $unitsByContainer = [];

            foreach ($lines as $line) {
                $perfume = $perfumes[$line['perfume_id']];
                $container = $containers[$line['container_id']];
                $ounces = round((float) $line['ounces'], 2);
                $drops = (int) $line['pheromone_drops'];

                $pricePerOz = (float) ($perfume->category?->price_per_oz ?? 0);
                $containerPrice = (float) ($container->price ?? 0);
                $lineTotal = round($ounces * $pricePerOz + $containerPrice + $drops * $dropPrice, 2);

                $total += $lineTotal;
                $totalDrops += $drops;
                $fillMl += max(0, (float) $container->capacity_ml - $ounces * self::OZ_IN_ML);
                $ozByPerfume[$perfume->id] = ($ozByPerfume[$perfume->id] ?? 0) + $ounces;
                $unitsByContainer[$container->id] = ($unitsByContainer[$container->id] ?? 0) + 1;

                $itemsData[] = [
                    'container_id' => $container->id,
                    'perfume_id' => $perfume->id,
                    'ounces' => $ounces,
                    'pheromone_drops' => $drops,
                    'price_per_oz' => $pricePerOz,
                    'container_price' => $containerPrice,
                    'pheromone_price_per_drop' => $dropPrice,
                    'line_total' => $lineTotal,
                    'ounce_source' => $source->value,
                ];
            }

            $sale = Sale::create([
                'shift_id' => $shift->id,
                'user_id' => $actor->id,
                'branch_id' => $branchId,
                'total' => round($total, 2),
            ]);
            $sale->items()->createMany($itemsData);

            $shortages = [];

            // Extracts (oz).
            foreach ($ozByPerfume as $perfumeId => $oz) {
                $item = InventoryItem::query()
                    ->where('branch_id', $branchId)->where('perfume_id', $perfumeId)
                    ->lockForUpdate()->first()
                    ?? InventoryItem::create(['branch_id' => $branchId, 'perfume_id' => $perfumeId, 'quantity_oz' => 0]);
                $before = (float) $item->quantity_oz;
                $after = round($before - $oz, 2);
                $item->update(['quantity_oz' => $after]);
                InventoryLog::create([
                    'inventory_item_id' => $item->id,
                    'user_id' => $actor->id,
                    'quantity_before' => $before,
                    'quantity_after' => $after,
                    'note' => "Venta {$sale->uuid}",
                ]);
                if ($after <= 0) {
                    $shortages[] = $perfumes[$perfumeId]->name;
                }
            }

            // Containers (units).
            foreach ($unitsByContainer as $containerId => $units) {
                $after = $this->deductSupply($branchId, $containerId, $units, $actor->id, "Venta {$sale->uuid}");
                if ($after <= 0) {
                    $shortages[] = $containers[$containerId]->name;
                }
            }

            // Alcohol (fill volume, converted to the supply's unit).
            $alcoholId = Setting::get('alcohol_supply_id');
            if ($alcoholId !== null && $fillMl > 0) {
                $alcohol = Supply::find((int) $alcoholId);
                $amount = $alcohol === null ? null : match ($alcohol->unit) {
                    SupplyUnit::Liter => round($fillMl / 1000, 3),
                    SupplyUnit::Milliliter => round($fillMl, 3),
                    default => null,
                };
                if ($alcohol !== null && $amount !== null) {
                    $after = $this->deductSupply($branchId, $alcohol->id, $amount, $actor->id, "Relleno venta {$sale->uuid}");
                    if ($after <= 0) {
                        $shortages[] = $alcohol->name;
                    }
                }
            }

            // Pheromone (drops, 1:1).
            $pheromoneId = Setting::get('pheromone_supply_id');
            if ($pheromoneId !== null && $totalDrops > 0) {
                $pheromone = Supply::find((int) $pheromoneId);
                if ($pheromone !== null) {
                    $after = $this->deductSupply($branchId, $pheromone->id, $totalDrops, $actor->id, "Feromonas venta {$sale->uuid}");
                    if ($after <= 0) {
                        $shortages[] = $pheromone->name;
                    }
                }
            }

            return ['sale' => $sale->load('items'), 'shortages' => array_values(array_unique($shortages))];
        });
    }

    private function deductSupply(int $branchId, int $supplyId, float $amount, int $actorId, string $note): float
    {
        $item = SupplyInventoryItem::query()
            ->where('branch_id', $branchId)->where('supply_id', $supplyId)
            ->lockForUpdate()->first()
            ?? SupplyInventoryItem::create(['branch_id' => $branchId, 'supply_id' => $supplyId, 'quantity' => 0]);
        $before = (float) $item->quantity;
        $after = round($before - $amount, 3);
        $item->update(['quantity' => $after]);
        SupplyInventoryLog::create([
            'supply_inventory_item_id' => $item->id,
            'user_id' => $actorId,
            'quantity_before' => $before,
            'quantity_after' => $after,
            'note' => $note,
        ]);

        return $after;
    }
}
```

- [ ] **Step 4: Run to verify it passes** → PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Actions/RegisterSale.php tests/Feature/RegisterSaleTest.php
git commit -m "feat: add RegisterSale action with atomic multi-stock deduction"
```

---

## Task 11: Policies + registration + Inertia gates

**Files:**
- Create: `app/Policies/CategoryPolicy.php`, `app/Policies/SupplyPolicy.php`, `app/Policies/SettingPolicy.php`, `app/Policies/ShiftPolicy.php`, `app/Policies/SalePolicy.php`, `app/Policies/SupplyInventoryItemPolicy.php`
- Modify: `app/Policies/InventoryItemPolicy.php` (add `adjust`), `app/Providers/AppServiceProvider.php` (register 6 new policies), `app/Http/Middleware/HandleInertiaRequests.php` (new gates + `openShiftUuid`)
- Test: `tests/Feature/Fase3PolicyTest.php`

**Interfaces:**
- Produces gate methods:
  - `CategoryPolicy`/`SupplyPolicy`/`SettingPolicy`: `viewAny`, `create`, `update`, `delete` → true for Superadmin/Admin only.
  - `ShiftPolicy`: `viewAny` → Super/Admin; `viewOwn`/`open`/`close` → any user with `branch_id !== null`; plus `view(User,Shift)` → owner or Super/Admin.
  - `SalePolicy`: `create` → user has an open shift; `viewAny` → Super/Admin.
  - `SupplyInventoryItemPolicy`: `viewAny` → all three; `restock` → same rule as `InventoryItemPolicy::restock`; `adjust` → Super/Admin only.
  - `InventoryItemPolicy::adjust(User): bool` → Super/Admin only.
- Adds to `auth.user.can`: `manageCategories`, `manageSupplies`, `viewSettings`, `operatePos`, `viewShifts`, `adjustStock`; and `auth.user.openShiftUuid` (string|null).

Helper convention: a "manager" is `in_array($actor->role, [Role::Superadmin, Role::Admin], true)`.

- [ ] **Step 1: Write the failing test**

```php
<?php // tests/Feature/Fase3PolicyTest.php
use App\Enums\Role;
use App\Models\Branch;
use App\Models\Category;
use App\Models\InventoryItem;
use App\Models\Setting;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
use App\Models\User;

it('lets only managers manage categories, supplies, settings and adjust stock', function () {
    $vendedor = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);
    $admin = User::factory()->create(['role' => Role::Admin]);

    expect($vendedor->can('viewAny', Category::class))->toBeFalse()
        ->and($vendedor->can('adjust', InventoryItem::class))->toBeFalse()
        ->and($vendedor->can('adjust', SupplyInventoryItem::class))->toBeFalse()
        ->and($admin->can('create', Supply::class))->toBeTrue()
        ->and($admin->can('adjust', InventoryItem::class))->toBeTrue();
});

it('lets a vendedor with a branch restock supplies but not without one', function () {
    $withBranch = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);
    $without = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => null]);

    expect($withBranch->can('restock', SupplyInventoryItem::class))->toBeTrue()
        ->and($without->can('restock', SupplyInventoryItem::class))->toBeFalse();
});
```

- [ ] **Step 2: Run to verify it fails** → `php artisan test --filter=Fase3PolicyTest` → FAIL.

- [ ] **Step 3: Write the policies + edits**

```php
<?php // app/Policies/CategoryPolicy.php  (SupplyPolicy, SettingPolicy are identical but for the class name)
namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

class CategoryPolicy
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

Create `SupplyPolicy` and `SettingPolicy` as byte-for-byte copies of the above with the class name changed (`SupplyPolicy`, `SettingPolicy`). `SettingPolicy` only needs `viewAny` and `update`, but keeping all four is harmless and consistent.

```php
<?php // app/Policies/ShiftPolicy.php
namespace App\Policies;

use App\Enums\Role;
use App\Models\Shift;
use App\Models\User;

class ShiftPolicy
{
    private function isManager(User $actor): bool
    {
        return in_array($actor->role, [Role::Superadmin, Role::Admin], true);
    }

    public function viewAny(User $actor): bool
    {
        return true; // vendedor sees own; controller narrows the query
    }

    public function view(User $actor, Shift $shift): bool
    {
        return $this->isManager($actor) || $shift->user_id === $actor->id;
    }

    public function open(User $actor): bool
    {
        return $actor->branch_id !== null;
    }

    public function close(User $actor): bool
    {
        return $actor->branch_id !== null;
    }
}
```

```php
<?php // app/Policies/SalePolicy.php
namespace App\Policies;

use App\Enums\Role;
use App\Models\Shift;
use App\Models\User;

class SalePolicy
{
    public function viewAny(User $actor): bool
    {
        return in_array($actor->role, [Role::Superadmin, Role::Admin], true);
    }

    public function create(User $actor): bool
    {
        return $actor->branch_id !== null
            && Shift::query()->where('user_id', $actor->id)->whereNull('closed_at')->exists();
    }
}
```

```php
<?php // app/Policies/SupplyInventoryItemPolicy.php
namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

class SupplyInventoryItemPolicy
{
    public function viewAny(User $actor): bool
    {
        return true;
    }

    public function restock(User $actor): bool
    {
        if (in_array($actor->role, [Role::Superadmin, Role::Admin], true)) {
            return true;
        }

        return $actor->role === Role::Vendedor && $actor->branch_id !== null;
    }

    public function adjust(User $actor): bool
    {
        return in_array($actor->role, [Role::Superadmin, Role::Admin], true);
    }
}
```

Edit `app/Policies/InventoryItemPolicy.php` — add:

```php
    /**
     * Only Superadmin and Admin may set an absolute quantity (reconcile
     * physical vs system, record mermas). A Vendedor can add but never lower.
     */
    public function adjust(User $actor): bool
    {
        return in_array($actor->role, [Role::Superadmin, Role::Admin], true);
    }
```

Edit `app/Providers/AppServiceProvider.php` — add imports and, in `boot()`, register:

```php
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Supply::class, SupplyPolicy::class);
        Gate::policy(Setting::class, SettingPolicy::class);
        Gate::policy(Shift::class, ShiftPolicy::class);
        Gate::policy(Sale::class, SalePolicy::class);
        Gate::policy(SupplyInventoryItem::class, SupplyInventoryItemPolicy::class);
```

Edit `app/Http/Middleware/HandleInertiaRequests.php` — inside the `can` array add:

```php
                        'manageCategories' => $user->can('viewAny', \App\Models\Category::class),
                        'manageSupplies' => $user->can('viewAny', \App\Models\Supply::class),
                        'viewSettings' => $user->can('viewAny', \App\Models\Setting::class),
                        'operatePos' => $user->can('open', \App\Models\Shift::class),
                        'viewShifts' => $user->can('viewAny', \App\Models\Shift::class),
                        'adjustStock' => $user->can('adjust', \App\Models\InventoryItem::class),
```

and, as a sibling of `can` inside the user array:

```php
                    'openShiftUuid' => $user->branch_id === null ? null : \App\Models\Shift::query()
                        ->where('user_id', $user->id)->whereNull('closed_at')->value('uuid'),
```

(Prefer adding `use` imports at the top instead of fully-qualified names, matching the file's existing style.)

- [ ] **Step 4: Run to verify it passes** → PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Policies app/Providers/AppServiceProvider.php app/Http/Middleware/HandleInertiaRequests.php tests/Feature/Fase3PolicyTest.php
git commit -m "feat: add Fase 3 policies and Inertia gates"
```

---

## Task 12: Category CRUD (controller, requests, routes)

**Files:**
- Create: `app/Http/Controllers/CategoryController.php`, `app/Http/Requests/StoreCategoryRequest.php`, `app/Http/Requests/UpdateCategoryRequest.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/CategoryControllerTest.php`

**Interfaces:**
- Consumes: `Category`, `CategoryPolicy`.
- Produces: routes `categories.{index,create,store,edit,update,destroy}` at `/categorias`. Index renders `Categories/Index` with `categories` (paginated: `id,name,price_per_oz,is_active,perfumes_count`) and `can` (create). Create/Edit render `Categories/{Create,Edit}` with `category` (edit only). Store/update flash success and redirect to `categories.index`.

- [ ] **Step 1: Write the failing test**

```php
<?php // tests/Feature/CategoryControllerTest.php
use App\Enums\Role;
use App\Models\Category;
use App\Models\User;

it('lists categories for a manager', function () {
    Category::create(['name' => 'Nicho', 'price_per_oz' => 30]);
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->get(route('categories.index'))->assertOk();
});

it('creates a category', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->post(route('categories.store'), ['name' => 'Diseñador', 'price_per_oz' => 20, 'is_active' => true])
        ->assertRedirect(route('categories.index'));
    expect(Category::where('name', 'Diseñador')->exists())->toBeTrue();
});

it('rejects a duplicate name', function () {
    Category::create(['name' => 'Nicho', 'price_per_oz' => 30]);
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->post(route('categories.store'), ['name' => 'Nicho', 'price_per_oz' => 10, 'is_active' => true])
        ->assertSessionHasErrors('name');
});

it('forbids a vendedor', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Vendedor]))
        ->get(route('categories.index'))->assertForbidden();
});
```

- [ ] **Step 2: Run to verify it fails** → FAIL (routes/controller missing).

- [ ] **Step 3: Write requests, controller, routes**

```php
<?php // app/Http/Requests/StoreCategoryRequest.php
namespace App\Http\Requests;

use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Category::class);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('categories', 'name')->whereNull('deleted_at')],
            'price_per_oz' => ['required', 'numeric', 'gte:0', 'max:9999999999.99', 'decimal:0,2'],
            'is_active' => ['boolean'],
        ];
    }
}
```

`UpdateCategoryRequest` is identical except `authorize()` uses `->can('update', $this->route('category'))` and the unique rule ignores the current id: `Rule::unique('categories', 'name')->ignore($this->route('category'))->whereNull('deleted_at')`.

```php
<?php // app/Http/Controllers/CategoryController.php
namespace App\Http\Controllers;

use App\Http\Requests\StoreCategoryRequest;
use App\Http\Requests\UpdateCategoryRequest;
use App\Models\Category;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Category::class);

        $search = trim((string) $request->string('search'));

        $categories = Category::query()
            ->withCount('perfumes')
            ->when($search !== '', fn (Builder $q) => $q->where('name', 'like', "%{$search}%"))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Category $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'price_per_oz' => $c->price_per_oz,
                'is_active' => $c->is_active,
                'perfumes_count' => $c->perfumes_count,
            ]);

        return Inertia::render('Categories/Index', [
            'categories' => $categories,
            'filters' => ['search' => $search],
            'can' => ['create' => $request->user()->can('create', Category::class)],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Category::class);

        return Inertia::render('Categories/Create');
    }

    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        Category::create($request->validated());

        return to_route('categories.index')->with('success', 'Categoría creada.');
    }

    public function edit(Category $category): Response
    {
        $this->authorize('update', $category);

        return Inertia::render('Categories/Edit', [
            'category' => [
                'id' => $category->id,
                'name' => $category->name,
                'price_per_oz' => $category->price_per_oz,
                'is_active' => $category->is_active,
            ],
        ]);
    }

    public function update(UpdateCategoryRequest $request, Category $category): RedirectResponse
    {
        $category->update($request->validated());

        return to_route('categories.index')->with('success', 'Categoría actualizada.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        $this->authorize('delete', $category);

        $category->delete();

        return to_route('categories.index')->with('success', 'Categoría eliminada.');
    }
}
```

Edit `routes/web.php` — add the import `use App\Http\Controllers\CategoryController;` and, inside the `auth` group:

```php
    Route::resource('categorias', CategoryController::class)
        ->parameters(['categorias' => 'category'])
        ->names('categories')
        ->except(['show']);
```

- [ ] **Step 4: Run to verify it passes** → PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/CategoryController.php app/Http/Requests/StoreCategoryRequest.php app/Http/Requests/UpdateCategoryRequest.php routes/web.php tests/Feature/CategoryControllerTest.php
git commit -m "feat: add category CRUD"
```

---

## Task 13: Supply CRUD with image upload (controller, requests, routes)

**Files:**
- Create: `app/Http/Controllers/SupplyController.php`, `app/Http/Requests/StoreSupplyRequest.php`, `app/Http/Requests/UpdateSupplyRequest.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/SupplyControllerTest.php`

**Interfaces:**
- Consumes: `Supply`, `SupplyType`, `SupplyUnit`, `SupplyPolicy`, `Storage` (`public` disk).
- Produces: routes `supplies.{index,create,store,edit,update,destroy}` at `/insumos`. Store/update persist an optional image to `public` disk under `supplies/`, replacing the previous file on update and deleting it on destroy. Index renders `Supplies/Index` with paginated supplies (`id,type,type_label,type_tone,unit,unit_label,name,price,capacity_ml,image_url,is_active`) + `typeOptions`/`unitOptions` + `can.create`. Create/Edit pass `typeOptions`, `unitOptions`.

**Validation (both requests):**
- `type` → `['required', Rule::enum(SupplyType::class)]`
- `unit` → `['required', Rule::enum(SupplyUnit::class)]`
- `name` → `['required','string','max:255']`
- `price` → `['nullable','numeric','gte:0','max:9999999999.99','decimal:0,2']`
- `capacity_ml` → `['nullable','integer','gt:0','max:100000']`, but **required when `type === 'envase'`**: `Rule::requiredIf(fn () => $this->input('type') === SupplyType::Container->value)`
- `image` → `['nullable','image','mimes:jpg,jpeg,png,webp','max:2048']`
- `is_active` → `['boolean']`

- [ ] **Step 1: Write the failing test**

```php
<?php // tests/Feature/SupplyControllerTest.php
use App\Enums\Role;
use App\Enums\SupplyType;
use App\Enums\SupplyUnit;
use App\Models\Supply;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('public'));

it('creates a container supply with an image and capacity', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->post(route('supplies.store'), [
            'type' => SupplyType::Container->value,
            'unit' => SupplyUnit::Unit->value,
            'name' => 'Envase Lujo 100ml',
            'price' => 1500,
            'capacity_ml' => 100,
            'image' => UploadedFile::fake()->image('envase.jpg'),
            'is_active' => true,
        ])->assertRedirect(route('supplies.index'));

    $supply = Supply::first();
    expect($supply->image_path)->not->toBeNull();
    Storage::disk('public')->assertExists($supply->image_path);
});

it('requires capacity_ml for a container', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->post(route('supplies.store'), [
            'type' => SupplyType::Container->value,
            'unit' => SupplyUnit::Unit->value,
            'name' => 'Envase sin capacidad',
        ])->assertSessionHasErrors('capacity_ml');
});

it('allows a non-container supply without capacity or price', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->post(route('supplies.store'), [
            'type' => SupplyType::Alcohol->value,
            'unit' => SupplyUnit::Liter->value,
            'name' => 'Alcohol etílico',
        ])->assertRedirect(route('supplies.index'));
});

it('forbids a vendedor', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Vendedor]))
        ->get(route('supplies.index'))->assertForbidden();
});
```

- [ ] **Step 2: Run to verify it fails** → FAIL.

- [ ] **Step 3: Write requests, controller, routes**

```php
<?php // app/Http/Requests/StoreSupplyRequest.php
namespace App\Http\Requests;

use App\Enums\SupplyType;
use App\Enums\SupplyUnit;
use App\Models\Supply;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupplyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Supply::class);
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(SupplyType::class)],
            'unit' => ['required', Rule::enum(SupplyUnit::class)],
            'name' => ['required', 'string', 'max:255'],
            'price' => ['nullable', 'numeric', 'gte:0', 'max:9999999999.99', 'decimal:0,2'],
            'capacity_ml' => [
                Rule::requiredIf(fn () => $this->input('type') === SupplyType::Container->value),
                'nullable', 'integer', 'gt:0', 'max:100000',
            ],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'is_active' => ['boolean'],
        ];
    }
}
```

`UpdateSupplyRequest` is identical except `authorize()` uses `->can('update', $this->route('supply'))`.

```php
<?php // app/Http/Controllers/SupplyController.php
namespace App\Http\Controllers;

use App\Enums\SupplyType;
use App\Enums\SupplyUnit;
use App\Http\Requests\StoreSupplyRequest;
use App\Http\Requests\UpdateSupplyRequest;
use App\Models\Supply;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class SupplyController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Supply::class);

        $search = trim((string) $request->string('search'));
        $type = $request->string('type')->toString();

        $supplies = Supply::query()
            ->when($search !== '', fn (Builder $q) => $q->where('name', 'like', "%{$search}%"))
            ->when(SupplyType::tryFrom($type) !== null, fn (Builder $q) => $q->where('type', $type))
            ->orderBy('type')->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Supply $s) => $this->present($s));

        return Inertia::render('Supplies/Index', [
            'supplies' => $supplies,
            'filters' => ['search' => $search, 'type' => $type ?: null],
            'typeOptions' => SupplyType::options(),
            'can' => ['create' => $request->user()->can('create', Supply::class)],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Supply::class);

        return Inertia::render('Supplies/Create', [
            'typeOptions' => SupplyType::options(),
            'unitOptions' => SupplyUnit::options(),
        ]);
    }

    public function store(StoreSupplyRequest $request): RedirectResponse
    {
        $data = $request->safe()->except('image');

        if ($request->hasFile('image')) {
            $data['image_path'] = $request->file('image')->store('supplies', 'public');
        }

        Supply::create($data);

        return to_route('supplies.index')->with('success', 'Insumo creado.');
    }

    public function edit(Supply $supply): Response
    {
        $this->authorize('update', $supply);

        return Inertia::render('Supplies/Edit', [
            'supply' => $this->present($supply),
            'typeOptions' => SupplyType::options(),
            'unitOptions' => SupplyUnit::options(),
        ]);
    }

    public function update(UpdateSupplyRequest $request, Supply $supply): RedirectResponse
    {
        $data = $request->safe()->except('image');

        if ($request->hasFile('image')) {
            if ($supply->image_path !== null) {
                Storage::disk('public')->delete($supply->image_path);
            }
            $data['image_path'] = $request->file('image')->store('supplies', 'public');
        }

        $supply->update($data);

        return to_route('supplies.index')->with('success', 'Insumo actualizado.');
    }

    public function destroy(Supply $supply): RedirectResponse
    {
        $this->authorize('delete', $supply);

        if ($supply->image_path !== null) {
            Storage::disk('public')->delete($supply->image_path);
        }

        $supply->delete();

        return to_route('supplies.index')->with('success', 'Insumo eliminado.');
    }

    /** @return array<string, mixed> */
    private function present(Supply $s): array
    {
        return [
            'id' => $s->id,
            'type' => $s->type->value,
            'type_label' => $s->type->label(),
            'type_tone' => $s->type->tone(),
            'unit' => $s->unit->value,
            'unit_label' => $s->unit->label(),
            'name' => $s->name,
            'price' => $s->price,
            'capacity_ml' => $s->capacity_ml,
            'image_url' => $s->image_path === null ? null : Storage::disk('public')->url($s->image_path),
            'is_active' => $s->is_active,
        ];
    }
}
```

> Note: on `destroy`, a `Supply` referenced by a `sale_item.container_id` will fail the FK (`cascadeOnDelete` deletes items only when the sale is deleted, not the supply). Because supplies use `SoftDeletes`, `$supply->delete()` is a soft delete and leaves the FK intact — no extra guard needed.

Edit `routes/web.php` — add `use App\Http\Controllers\SupplyController;` and:

```php
    Route::resource('insumos', SupplyController::class)
        ->parameters(['insumos' => 'supply'])
        ->names('supplies')
        ->except(['show']);
```

- [ ] **Step 4: Run to verify it passes** → PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/SupplyController.php app/Http/Requests/StoreSupplyRequest.php app/Http/Requests/UpdateSupplyRequest.php routes/web.php tests/Feature/SupplyControllerTest.php
git commit -m "feat: add supply CRUD with image upload"
```

---

## Task 14: Settings controller (feromonas + designated supplies)

**Files:**
- Create: `app/Http/Controllers/SettingController.php`, `app/Http/Requests/UpdateSettingRequest.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/SettingControllerTest.php`

**Interfaces:**
- Consumes: `Setting`, `Supply`, `SupplyType`, `SettingPolicy`.
- Produces: routes `settings.edit` (GET `/ajustes`), `settings.update` (PATCH `/ajustes`). Edit renders `Settings/Edit` with current `pheromone_price_per_drop`, `alcohol_supply_id`, `pheromone_supply_id`, plus `alcoholOptions` (supplies of type Alcohol) and `pheromoneOptions` (type Pheromone). Update writes all three via `Setting::set` and redirects back with success.

**Validation (`UpdateSettingRequest`):**
- `pheromone_price_per_drop` → `['required','numeric','gte:0','max:9999999999.99','decimal:0,2']`
- `alcohol_supply_id` → `['nullable','integer', Rule::exists('supplies','id')->where('type', SupplyType::Alcohol->value)->whereNull('deleted_at')]`
- `pheromone_supply_id` → `['nullable','integer', Rule::exists('supplies','id')->where('type', SupplyType::Pheromone->value)->whereNull('deleted_at')]`

- [ ] **Step 1: Write the failing test**

```php
<?php // tests/Feature/SettingControllerTest.php
use App\Enums\Role;
use App\Models\Setting;
use App\Models\Supply;
use App\Models\User;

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
```

- [ ] **Step 2: Run to verify it fails** → FAIL.

- [ ] **Step 3: Write request, controller, routes**

```php
<?php // app/Http/Requests/UpdateSettingRequest.php
namespace App\Http\Requests;

use App\Enums\SupplyType;
use App\Models\Setting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', Setting::class);
    }

    public function rules(): array
    {
        return [
            'pheromone_price_per_drop' => ['required', 'numeric', 'gte:0', 'max:9999999999.99', 'decimal:0,2'],
            'alcohol_supply_id' => ['nullable', 'integer', Rule::exists('supplies', 'id')->where('type', SupplyType::Alcohol->value)->whereNull('deleted_at')],
            'pheromone_supply_id' => ['nullable', 'integer', Rule::exists('supplies', 'id')->where('type', SupplyType::Pheromone->value)->whereNull('deleted_at')],
        ];
    }
}
```

```php
<?php // app/Http/Controllers/SettingController.php
namespace App\Http\Controllers;

use App\Enums\SupplyType;
use App\Http\Requests\UpdateSettingRequest;
use App\Models\Setting;
use App\Models\Supply;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class SettingController extends Controller
{
    public function edit(): Response
    {
        $this->authorize('viewAny', Setting::class);

        $options = fn (SupplyType $type) => Supply::query()->active()->ofType($type)
            ->orderBy('name')->get(['id', 'name'])
            ->map(fn (Supply $s) => ['value' => $s->id, 'label' => $s->name]);

        return Inertia::render('Settings/Edit', [
            'settings' => [
                'pheromone_price_per_drop' => Setting::get('pheromone_price_per_drop', '0'),
                'alcohol_supply_id' => Setting::get('alcohol_supply_id'),
                'pheromone_supply_id' => Setting::get('pheromone_supply_id'),
            ],
            'alcoholOptions' => $options(SupplyType::Alcohol),
            'pheromoneOptions' => $options(SupplyType::Pheromone),
        ]);
    }

    public function update(UpdateSettingRequest $request): RedirectResponse
    {
        $data = $request->validated();

        Setting::set('pheromone_price_per_drop', (string) $data['pheromone_price_per_drop']);
        Setting::set('alcohol_supply_id', $data['alcohol_supply_id'] === null ? null : (string) $data['alcohol_supply_id']);
        Setting::set('pheromone_supply_id', $data['pheromone_supply_id'] === null ? null : (string) $data['pheromone_supply_id']);

        return back()->with('success', 'Ajustes guardados.');
    }
}
```

Edit `routes/web.php` — add `use App\Http\Controllers\SettingController;` and:

```php
    Route::get('/ajustes', [SettingController::class, 'edit'])->name('settings.edit');
    Route::patch('/ajustes', [SettingController::class, 'update'])->name('settings.update');
```

- [ ] **Step 4: Run to verify it passes** → PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/SettingController.php app/Http/Requests/UpdateSettingRequest.php routes/web.php tests/Feature/SettingControllerTest.php
git commit -m "feat: add settings screen for pheromone price and designated supplies"
```

---

## Task 15: Shift controller (index, show, open, close)

**Files:**
- Create: `app/Http/Controllers/ShiftController.php`, `app/Http/Requests/OpenShiftRequest.php`, `app/Http/Requests/CloseShiftRequest.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/ShiftControllerTest.php`

**Interfaces:**
- Consumes: `Shift`, `OpenShift`, `CloseShift`, `ShiftPolicy`.
- Produces: routes `shifts.index` (GET `/turnos`), `shifts.show` (GET `/turnos/{shift}`), `shifts.open` (POST `/turnos/abrir`), `shifts.close` (PATCH `/turnos/{shift}/cerrar`). Index narrows to own shifts for a Vendedor, all for managers (with optional `branch` filter). Show authorizes `view` and loads the shift with sales + items (the arqueo report). `open`/`close` call the Actions and redirect (open → `pos.index`; close → `shifts.show`).

**Validation:** `OpenShiftRequest` → `authorize` = `can('open', Shift::class)`, rule `opening_float` → `['required','numeric','gte:0','max:9999999999.99','decimal:0,2']`. `CloseShiftRequest` → `authorize` = `can('close', Shift::class)`, rules `counted_amount` same shape as opening_float, `note` → `['nullable','string','max:1000']`.

- [ ] **Step 1: Write the failing test**

```php
<?php // tests/Feature/ShiftControllerTest.php
use App\Actions\OpenShift;
use App\Enums\Role;
use App\Models\Branch;
use App\Models\Shift;
use App\Models\User;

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

it('lets a vendedor see only their own shifts', function () {
    $mine = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);
    $other = Shift::factory()->create();
    $this->actingAs($mine)->get(route('shifts.show', $other))->assertForbidden();
});
```

- [ ] **Step 2: Run to verify it fails** → FAIL.

- [ ] **Step 3: Write requests, controller, routes**

```php
<?php // app/Http/Requests/OpenShiftRequest.php
namespace App\Http\Requests;

use App\Models\Shift;
use Illuminate\Foundation\Http\FormRequest;

class OpenShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('open', Shift::class);
    }

    public function rules(): array
    {
        return ['opening_float' => ['required', 'numeric', 'gte:0', 'max:9999999999.99', 'decimal:0,2']];
    }
}
```

```php
<?php // app/Http/Requests/CloseShiftRequest.php
namespace App\Http\Requests;

use App\Models\Shift;
use Illuminate\Foundation\Http\FormRequest;

class CloseShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('close', Shift::class);
    }

    public function rules(): array
    {
        return [
            'counted_amount' => ['required', 'numeric', 'gte:0', 'max:9999999999.99', 'decimal:0,2'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
```

```php
<?php // app/Http/Controllers/ShiftController.php
namespace App\Http\Controllers;

use App\Actions\CloseShift;
use App\Actions\OpenShift;
use App\Enums\Role;
use App\Http\Requests\CloseShiftRequest;
use App\Http\Requests\OpenShiftRequest;
use App\Models\Branch;
use App\Models\Shift;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ShiftController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Shift::class);

        $user = $request->user();
        $isManager = in_array($user->role, [Role::Superadmin, Role::Admin], true);
        $branchId = (int) $request->integer('branch');

        $shifts = Shift::query()
            ->with(['user:id,name', 'branch:id,name'])
            ->when(! $isManager, fn (Builder $q) => $q->where('user_id', $user->id))
            ->when($isManager && $branchId > 0, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->latest('opened_at')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Shift $s) => [
                'id' => $s->id,
                'uuid' => $s->uuid,
                'user' => $s->user?->name ?? '—',
                'branch' => $s->branch?->name ?? 'Sucursal eliminada',
                'opened_at' => $s->opened_at->toIso8601String(),
                'closed_at' => $s->closed_at?->toIso8601String(),
                'is_open' => $s->isOpen(),
                'sales_count' => $s->sales_count,
                'sales_total' => $s->sales_total,
                'counted_amount' => $s->counted_amount,
                'difference' => $s->difference,
            ]);

        return Inertia::render('Shifts/Index', [
            'shifts' => $shifts,
            'filters' => ['branch' => $branchId ?: null],
            'branches' => $isManager ? Branch::active()->orderBy('name')->get(['id', 'name']) : [],
            'canFilterBranch' => $isManager,
        ]);
    }

    public function show(Shift $shift): Response
    {
        $this->authorize('view', $shift);

        $shift->load(['user:id,name', 'branch:id,name', 'sales' => fn ($q) => $q->latest('id'), 'sales.items.perfume:id,name', 'sales.items.container:id,name']);

        return Inertia::render('Shifts/Show', [
            'shift' => [
                'id' => $shift->id,
                'uuid' => $shift->uuid,
                'user' => $shift->user?->name ?? '—',
                'branch' => $shift->branch?->name ?? 'Sucursal eliminada',
                'opened_at' => $shift->opened_at->toIso8601String(),
                'closed_at' => $shift->closed_at?->toIso8601String(),
                'is_open' => $shift->isOpen(),
                'opening_float' => $shift->opening_float,
                'sales_count' => $shift->sales_count,
                'sales_total' => $shift->sales_total,
                'counted_amount' => $shift->counted_amount,
                'difference' => $shift->difference,
                'note' => $shift->note,
                'sales' => $shift->sales->map(fn ($sale) => [
                    'id' => $sale->id,
                    'uuid' => $sale->uuid,
                    'total' => $sale->total,
                    'created_at' => $sale->created_at->toIso8601String(),
                    'items' => $sale->items->map(fn ($i) => [
                        'perfume' => $i->perfume?->name ?? '—',
                        'container' => $i->container?->name ?? '—',
                        'ounces' => $i->ounces,
                        'pheromone_drops' => $i->pheromone_drops,
                        'line_total' => $i->line_total,
                    ]),
                ]),
            ],
        ]);
    }

    public function open(OpenShiftRequest $request, OpenShift $opener): RedirectResponse
    {
        $opener->handle($request->user(), (float) $request->validated('opening_float'));

        return to_route('pos.index')->with('success', 'Turno abierto.');
    }

    public function close(CloseShiftRequest $request, Shift $shift, CloseShift $closer): RedirectResponse
    {
        $this->authorize('view', $shift);

        $closer->handle($shift, (float) $request->validated('counted_amount'), $request->validated('note'));

        return to_route('shifts.show', $shift)->with('success', 'Turno cerrado.');
    }
}
```

Edit `routes/web.php` — add `use App\Http\Controllers\ShiftController;` and:

```php
    Route::get('/turnos', [ShiftController::class, 'index'])->name('shifts.index');
    Route::post('/turnos/abrir', [ShiftController::class, 'open'])->name('shifts.open');
    Route::get('/turnos/{shift}', [ShiftController::class, 'show'])->name('shifts.show');
    Route::patch('/turnos/{shift}/cerrar', [ShiftController::class, 'close'])->name('shifts.close');
```

> Route order matters: register `/turnos/abrir` **before** `/turnos/{shift}` so "abrir" is not captured as a shift id.

- [ ] **Step 4: Run to verify it passes** → PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/ShiftController.php app/Http/Requests/OpenShiftRequest.php app/Http/Requests/CloseShiftRequest.php routes/web.php tests/Feature/ShiftControllerTest.php
git commit -m "feat: add shift controller for opening, closing and arqueo report"
```

---

## Task 16: POS controller + Sale store

**Files:**
- Create: `app/Http/Controllers/PosController.php`, `app/Http/Controllers/SaleController.php`, `app/Http/Requests/StoreSaleRequest.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/PosSaleTest.php`

**Interfaces:**
- Consumes: `RegisterSale`, `OpenShift`-created shift (resolved), `SalePolicy`, `Perfume`, `Supply`, `Category`, `Setting`, `SupplyInventoryItem`, `InventoryItem`.
- Produces: route `pos.index` (GET `/ventas`) and `sales.store` (POST `/ventas`). `PosController@index` renders `Pos/Index` with `openShift` (or null) and — only when a shift is open — the catalog for the shift's branch: `perfumes` (id, name, category_id, price_per_oz, quantity_oz), `containers` (id, name, price, capacity_ml, image_url, quantity), `pheromonePricePerDrop`, and `designated` supply stock (alcohol/pheromone quantities, may be null). `SaleController@store` authorizes `create Sale`, calls `RegisterSale`, flashes ticket uuid + shortages.

**Validation (`StoreSaleRequest`):** `authorize` = `can('create', Sale::class)`.
```
'items' => ['required','array','min:1'],
'items.*.container_id' => ['required','integer', Rule::exists('supplies','id')->where('type', SupplyType::Container->value)->where('is_active', true)->whereNull('deleted_at')],
'items.*.perfume_id' => ['required','integer', Rule::exists('perfumes','id')->where('is_active', true)->whereNull('deleted_at')],
'items.*.ounces' => ['required','numeric','gt:0','max:99999.99','decimal:0,2'],
'items.*.pheromone_drops' => ['required','integer','gte:0','max:100000'],
```
(No `branch_id` from the client — the open shift owns the branch.)

- [ ] **Step 1: Write the failing test**

```php
<?php // tests/Feature/PosSaleTest.php
use App\Actions\OpenShift;
use App\Enums\Role;
use App\Models\Branch;
use App\Models\Category;
use App\Models\InventoryItem;
use App\Models\Perfume;
use App\Models\Sale;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
use App\Models\User;

it('shows the open-shift panel when no shift is open', function () {
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);
    $this->actingAs($user)->get(route('pos.index'))->assertOk();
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

    $this->actingAs($user)->post(route('sales.store'), [
        'items' => [['container_id' => $container->id, 'perfume_id' => $perfume->id, 'ounces' => 2, 'pheromone_drops' => 0]],
    ])->assertRedirect();

    expect(Sale::count())->toBe(1)
        ->and((float) InventoryItem::first()->quantity_oz)->toBe(3.00);
});

it('forbids a sale without an open shift', function () {
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => Branch::factory()->create()->id]);
    $this->actingAs($user)->post(route('sales.store'), [
        'items' => [['container_id' => 1, 'perfume_id' => 1, 'ounces' => 2, 'pheromone_drops' => 0]],
    ])->assertForbidden();
});
```

- [ ] **Step 2: Run to verify it fails** → FAIL.

- [ ] **Step 3: Write request, controllers, routes**

```php
<?php // app/Http/Requests/StoreSaleRequest.php
namespace App\Http\Requests;

use App\Enums\SupplyType;
use App\Models\Sale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Sale::class);
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.container_id' => ['required', 'integer', Rule::exists('supplies', 'id')->where('type', SupplyType::Container->value)->where('is_active', true)->whereNull('deleted_at')],
            'items.*.perfume_id' => ['required', 'integer', Rule::exists('perfumes', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'items.*.ounces' => ['required', 'numeric', 'gt:0', 'max:99999.99', 'decimal:0,2'],
            'items.*.pheromone_drops' => ['required', 'integer', 'gte:0', 'max:100000'],
        ];
    }
}
```

```php
<?php // app/Http/Controllers/PosController.php
namespace App\Http\Controllers;

use App\Enums\SupplyType;
use App\Models\Perfume;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class PosController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $shift = $user->branch_id === null ? null : Shift::query()
            ->where('user_id', $user->id)->whereNull('closed_at')
            ->with('branch:id,name')->first();

        if ($shift === null) {
            return Inertia::render('Pos/Index', [
                'openShift' => null,
                'canOpen' => $user->can('open', Shift::class),
            ]);
        }

        $branchId = $shift->branch_id;

        // Stock lookups for the branch, keyed by their foreign id.
        $perfumeStock = \App\Models\InventoryItem::query()
            ->where('branch_id', $branchId)->pluck('quantity_oz', 'perfume_id');
        $supplyStock = SupplyInventoryItem::query()
            ->where('branch_id', $branchId)->pluck('quantity', 'supply_id');
        $salesCount = $shift->sales()->count();
        $salesTotal = (float) $shift->sales()->sum('total');

        $perfumes = Perfume::query()->active()->with('category:id,name,price_per_oz')
            ->orderBy('name')->get()
            ->map(fn (Perfume $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'category' => $p->category?->name,
                'price_per_oz' => $p->category?->price_per_oz,
                'quantity_oz' => (float) ($perfumeStock[$p->id] ?? 0),
            ]);

        $containers = Supply::query()->active()->ofType(SupplyType::Container)
            ->orderBy('capacity_ml')->get()
            ->map(fn (Supply $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'price' => (float) ($s->price ?? 0),
                'capacity_ml' => $s->capacity_ml,
                'image_url' => $s->image_path === null ? null : Storage::disk('public')->url($s->image_path),
                'quantity' => (float) ($supplyStock[$s->id] ?? 0),
            ]);

        $alcoholId = Setting::get('alcohol_supply_id');
        $pheromoneId = Setting::get('pheromone_supply_id');

        return Inertia::render('Pos/Index', [
            'openShift' => [
                'id' => $shift->id,
                'uuid' => $shift->uuid,
                'branch' => $shift->branch?->name,
                'opened_at' => $shift->opened_at->toIso8601String(),
                'opening_float' => (float) $shift->opening_float, // CloseShiftDialog needs it for "Esperado"
                'sales_count' => $salesCount,
                'sales_total' => $salesTotal,
            ],
            'catalog' => [
                'perfumes' => $perfumes,
                'containers' => $containers,
                'pheromonePricePerDrop' => (float) Setting::get('pheromone_price_per_drop', '0'),
                'designated' => [
                    'alcohol' => $alcoholId === null ? null : ['quantity' => (float) ($supplyStock[(int) $alcoholId] ?? 0)],
                    'pheromone' => $pheromoneId === null ? null : ['quantity' => (float) ($supplyStock[(int) $pheromoneId] ?? 0)],
                ],
            ],
        ]);
    }
}
```

```php
<?php // app/Http/Controllers/SaleController.php
namespace App\Http\Controllers;

use App\Actions\RegisterSale;
use App\Enums\OunceSource;
use App\Http\Requests\StoreSaleRequest;
use Illuminate\Http\RedirectResponse;

class SaleController extends Controller
{
    public function store(StoreSaleRequest $request, RegisterSale $register): RedirectResponse
    {
        $lines = array_map(fn (array $i) => [
            'container_id' => (int) $i['container_id'],
            'perfume_id' => (int) $i['perfume_id'],
            'ounces' => (float) $i['ounces'],
            'pheromone_drops' => (int) $i['pheromone_drops'],
        ], $request->validated('items'));

        $result = $register->handle($request->user(), $lines, OunceSource::Manual);

        $message = "Venta {$result['sale']->uuid} registrada.";
        if ($result['shortages'] !== []) {
            $message .= ' Revisá el stock de: '.implode(', ', $result['shortages']).'.';
        }

        return back()->with('success', $message);
    }
}
```

Edit `routes/web.php` — add `use App\Http\Controllers\PosController;` and `use App\Http\Controllers\SaleController;` and:

```php
    Route::get('/ventas', [PosController::class, 'index'])->name('pos.index');
    Route::post('/ventas', [SaleController::class, 'store'])->name('sales.store');
```

- [ ] **Step 4: Run to verify it passes** → PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/PosController.php app/Http/Controllers/SaleController.php app/Http/Requests/StoreSaleRequest.php routes/web.php tests/Feature/PosSaleTest.php
git commit -m "feat: add POS screen data and sale registration endpoint"
```

---

## Task 17: Supply stock + adjust extractos (controllers, requests, routes)

**Files:**
- Create: `app/Http/Controllers/SupplyInventoryController.php`, `app/Http/Controllers/SupplyRestockController.php`, `app/Http/Controllers/SupplyInventoryAdjustmentController.php`, `app/Http/Controllers/SupplyInventoryLogController.php`, `app/Http/Controllers/InventoryAdjustmentController.php`, `app/Http/Requests/RestockSupplyRequest.php`, `app/Http/Requests/AdjustSupplyInventoryRequest.php`, `app/Http/Requests/AdjustInventoryRequest.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/SupplyInventoryControllerTest.php`

**Interfaces:**
- Consumes: `SupplyInventoryItem`, `Supply`, `Branch`, `RestockSupply`, `AdjustSupplyInventory`, `AdjustInventory`, `SupplyInventoryItemPolicy`, `InventoryItemPolicy`.
- Produces routes: `supply-inventory.index` (GET `/stock/insumos`), `supply-inventory.restock` (POST `/stock/insumos/reabastecer`), `supply-inventory.adjust` (POST `/stock/insumos/ajustar`), `supply-inventory-logs.index` (GET `/stock/insumos/movimientos`), `inventory.adjust` (POST `/stock/ajustar`).
- Index resolves the branch exactly like `InventoryController@index` (Vendedor forced to their own; managers pick via `?branch=`), lists supply stock joined to supplies with `type`, `unit`, `image_url`, `quantity` (negatives flagged client-side), filterable by `type`; passes `can.restock`, `can.adjust`.

**Validation:**
- `RestockSupplyRequest`: `authorize` = `can('restock', SupplyInventoryItem::class)`; `branch_id` exists+active (forced to Vendedor's branch in `prepareForValidation`, mirroring `RestockInventoryRequest`); `supply_id` exists+active; `quantity` → `['required','numeric','gt:0','max:9999999999.999','decimal:0,3']`.
- `AdjustSupplyInventoryRequest`: `authorize` = `can('adjust', SupplyInventoryItem::class)`; same `branch_id`/`supply_id` (branch forced for Vendedor — though adjust is manager-only, keep the guard); `quantity` → `['required','numeric','gte:0','max:9999999999.999','decimal:0,3']`; `reason` → `['required','string','max:255']`.
- `AdjustInventoryRequest`: `authorize` = `can('adjust', InventoryItem::class)`; `branch_id`/`perfume_id` exist+active; `quantity` → `['required','numeric','gte:0','max:99999.99','decimal:0,2']`; `reason` → `['required','string','max:255']`.

- [ ] **Step 1: Write the failing test**

```php
<?php // tests/Feature/SupplyInventoryControllerTest.php
use App\Enums\Role;
use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\Perfume;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
use App\Models\User;

it('restocks a supply, forcing a vendedor to their branch', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => $branch->id]);
    $supply = Supply::factory()->alcohol()->create();

    $this->actingAs($user)->post(route('supply-inventory.restock'), [
        'branch_id' => Branch::factory()->create()->id, // should be overwritten
        'supply_id' => $supply->id,
        'quantity' => 3.5,
    ])->assertRedirect();

    expect((float) SupplyInventoryItem::where('branch_id', $branch->id)->where('supply_id', $supply->id)->first()->quantity)->toBe(3.5);
});

it('lets a manager adjust a supply to an absolute quantity with a reason', function () {
    $branch = Branch::factory()->create();
    $supply = Supply::factory()->container()->create();
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $supply->id, 'quantity' => 50]);

    $this->actingAs(User::factory()->create(['role' => Role::Admin]))->post(route('supply-inventory.adjust'), [
        'branch_id' => $branch->id, 'supply_id' => $supply->id, 'quantity' => 42, 'reason' => 'Conteo',
    ])->assertRedirect();

    expect((float) SupplyInventoryItem::first()->quantity)->toBe(42.0);
});

it('forbids a vendedor from adjusting supply stock', function () {
    $branch = Branch::factory()->create();
    $supply = Supply::factory()->container()->create();
    $this->actingAs(User::factory()->create(['role' => Role::Vendedor, 'branch_id' => $branch->id]))
        ->post(route('supply-inventory.adjust'), ['branch_id' => $branch->id, 'supply_id' => $supply->id, 'quantity' => 1, 'reason' => 'x'])
        ->assertForbidden();
});

it('lets a manager adjust extract stock down with a reason', function () {
    $branch = Branch::factory()->create();
    $perfume = Perfume::factory()->create();
    InventoryItem::factory()->create(['branch_id' => $branch->id, 'perfume_id' => $perfume->id, 'quantity_oz' => 10]);
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))->post(route('inventory.adjust'), [
        'branch_id' => $branch->id, 'perfume_id' => $perfume->id, 'quantity' => 8, 'reason' => 'Merma',
    ])->assertRedirect();
    expect((float) InventoryItem::first()->quantity_oz)->toBe(8.00);
});
```

- [ ] **Step 2: Run to verify it fails** → FAIL.

- [ ] **Step 3: Write requests, controllers, routes**

`RestockSupplyRequest` — mirror `RestockInventoryRequest` exactly, swapping `perfume_id`→`supply_id` (exists on `supplies`), `ounces`→`quantity` (`decimal:0,3`), and `authorize` to `restock`/`SupplyInventoryItem`. Keep the `prepareForValidation` branch-forcing for Vendedor.

```php
<?php // app/Http/Requests/RestockSupplyRequest.php
namespace App\Http\Requests;

use App\Enums\Role;
use App\Models\SupplyInventoryItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RestockSupplyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('restock', SupplyInventoryItem::class);
    }

    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'supply_id' => ['required', 'integer', Rule::exists('supplies', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:9999999999.999', 'decimal:0,3'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->user()->role === Role::Vendedor) {
            $this->merge(['branch_id' => $this->user()->branch_id]);
        }
    }

    public function messages(): array
    {
        return ['quantity.gt' => 'Ingresá una cantidad mayor a cero.'];
    }
}
```

```php
<?php // app/Http/Requests/AdjustSupplyInventoryRequest.php
namespace App\Http\Requests;

use App\Models\SupplyInventoryItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdjustSupplyInventoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('adjust', SupplyInventoryItem::class);
    }

    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'supply_id' => ['required', 'integer', Rule::exists('supplies', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'quantity' => ['required', 'numeric', 'gte:0', 'max:9999999999.999', 'decimal:0,3'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
```

```php
<?php // app/Http/Requests/AdjustInventoryRequest.php
namespace App\Http\Requests;

use App\Models\InventoryItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdjustInventoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('adjust', InventoryItem::class);
    }

    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'perfume_id' => ['required', 'integer', Rule::exists('perfumes', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'quantity' => ['required', 'numeric', 'gte:0', 'max:99999.99', 'decimal:0,2'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
```

```php
<?php // app/Http/Controllers/SupplyRestockController.php
namespace App\Http\Controllers;

use App\Actions\RestockSupply;
use App\Http\Requests\RestockSupplyRequest;
use Illuminate\Http\RedirectResponse;

class SupplyRestockController extends Controller
{
    public function store(RestockSupplyRequest $request, RestockSupply $restocker): RedirectResponse
    {
        $data = $request->validated();
        $restocker->add((int) $data['branch_id'], (int) $data['supply_id'], (float) $data['quantity'], $request->user()->id);

        return back()->with('success', 'Reabastecimiento registrado.');
    }
}
```

```php
<?php // app/Http/Controllers/SupplyInventoryAdjustmentController.php
namespace App\Http\Controllers;

use App\Actions\AdjustSupplyInventory;
use App\Http\Requests\AdjustSupplyInventoryRequest;
use Illuminate\Http\RedirectResponse;

class SupplyInventoryAdjustmentController extends Controller
{
    public function store(AdjustSupplyInventoryRequest $request, AdjustSupplyInventory $adjuster): RedirectResponse
    {
        $data = $request->validated();
        $adjuster->handle((int) $data['branch_id'], (int) $data['supply_id'], (float) $data['quantity'], $data['reason'], $request->user()->id);

        return back()->with('success', 'Stock ajustado.');
    }
}
```

```php
<?php // app/Http/Controllers/InventoryAdjustmentController.php
namespace App\Http\Controllers;

use App\Actions\AdjustInventory;
use App\Http\Requests\AdjustInventoryRequest;
use Illuminate\Http\RedirectResponse;

class InventoryAdjustmentController extends Controller
{
    public function store(AdjustInventoryRequest $request, AdjustInventory $adjuster): RedirectResponse
    {
        $data = $request->validated();
        $adjuster->handle((int) $data['branch_id'], (int) $data['perfume_id'], (float) $data['quantity'], $data['reason'], $request->user()->id);

        return back()->with('success', 'Stock ajustado.');
    }
}
```

`SupplyInventoryController@index` — model on `InventoryController@index` (read that file first). Branch resolution: a Vendedor is pinned to `$user->branch_id`; a manager reads `?branch=` and the screen offers a branch `Select`. Build stats + a `through` list from `SupplyInventoryItem::where('branch_id', $branchId)->with('supply')`, presenting `id, supply_id, name, type, type_label, unit, unit_abbr, image_url, quantity, is_negative`. Pass `branches` (managers), `selectedBranchId`, `filters.type`, `typeOptions`, and `can` = `['restock' => …, 'adjust' => …]`.

`SupplyInventoryLogController@index` — model on `InventoryLogController@index` (Superadmin-only via policy) over `supply_inventory_logs` with `item.supply` + `user`, paginated, presenting before/after/note/date.

Edit `routes/web.php` — add imports and, grouped near the existing `/stock` routes:

```php
    Route::post('/stock/ajustar', [InventoryAdjustmentController::class, 'store'])->name('inventory.adjust');
    Route::get('/stock/insumos', [SupplyInventoryController::class, 'index'])->name('supply-inventory.index');
    Route::post('/stock/insumos/reabastecer', [SupplyRestockController::class, 'store'])->name('supply-inventory.restock');
    Route::post('/stock/insumos/ajustar', [SupplyInventoryAdjustmentController::class, 'store'])->name('supply-inventory.adjust');
    Route::get('/stock/insumos/movimientos', [SupplyInventoryLogController::class, 'index'])->name('supply-inventory-logs.index');
```

> Register `/stock/insumos/movimientos` after `/stock/insumos` — both are GET on distinct paths so order is not strictly required, but keep the group readable.

- [ ] **Step 2b (before writing index bodies): Read the models to mirror**

Run: open `app/Http/Controllers/InventoryController.php` and `app/Http/Controllers/InventoryLogController.php` and copy their branch-resolution and pagination shape.

- [ ] **Step 4: Run to verify it passes** → `php artisan test --filter=SupplyInventoryControllerTest` → PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/SupplyInventoryController.php app/Http/Controllers/SupplyRestockController.php app/Http/Controllers/SupplyInventoryAdjustmentController.php app/Http/Controllers/SupplyInventoryLogController.php app/Http/Controllers/InventoryAdjustmentController.php app/Http/Requests/RestockSupplyRequest.php app/Http/Requests/AdjustSupplyInventoryRequest.php app/Http/Requests/AdjustInventoryRequest.php routes/web.php tests/Feature/SupplyInventoryControllerTest.php
git commit -m "feat: add supply stock screens and stock adjustment endpoints"
```

---

> **Frontend verification note:** the repo has no JS test runner; Inertia responses are already covered by the backend feature tests above. Each frontend task verifies with `npm run build` (compiles clean) plus the listed manual smoke check. Follow existing conventions: `AppLayout` + `PageHeader`, shadcn `ui/*`, `useForm`, the `Field` helper pattern, `formatCurrency`/`formatOunces`, `[text](link)` never bare paths.

## Task 18: Format helpers (ml ↔ oz, quantity by unit)

**Files:**
- Modify: `resources/js/lib/format.js`

**Interfaces:**
- Produces: `OZ_IN_ML = 29.5735`; `ozToMl(oz)`, `mlToOz(ml)` (numbers); `formatMl(ml)` → `"60 ml (≈ 2.03 oz)"`; `formatQuantity(value, unitAbbr)` → e.g. `"2.505 L"`, `"9 u"`, `"97 gotas"` (trims trailing zeros for whole numbers, keeps up to 3 decimals).

- [ ] **Step 1: Append the helpers**

```js
// resources/js/lib/format.js  (append to the existing file)
export const OZ_IN_ML = 29.5735;

export function ozToMl(oz) {
    return Number(oz ?? 0) * OZ_IN_ML;
}

export function mlToOz(ml) {
    return Number(ml ?? 0) / OZ_IN_ML;
}

const OZ2 = new Intl.NumberFormat('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export function formatMl(ml) {
    const value = Number(ml ?? 0);
    return `${value} ml (≈ ${OZ2.format(value / OZ_IN_ML)} oz)`;
}

const QTY = new Intl.NumberFormat('es-AR', { maximumFractionDigits: 3 });

export function formatQuantity(value, unitAbbr) {
    return `${QTY.format(Number(value ?? 0))}${unitAbbr ? ` ${unitAbbr}` : ''}`;
}
```

- [ ] **Step 2: Verify** — `npm run build`. Expected: compiles. Quick check in a scratch node REPL is optional; the values are exercised by the POS.

- [ ] **Step 3: Commit**

```bash
git add resources/js/lib/format.js
git commit -m "feat: add ml/oz conversion and quantity format helpers"
```

---

## Task 19: Sidebar — Ventas group, gated catalog links, Ajustes

**Files:**
- Modify: `resources/js/Components/AppSidebar.jsx`

**Interfaces:**
- Consumes: `can.operatePos`, `can.viewShifts`, `can.manageCategories`, `can.manageSupplies`, `can.viewSettings` (added in Task 11).

- [ ] **Step 1: Edit the sidebar**

Changes to `AppSidebar.jsx`:
1. Imports: add `ClipboardList`, `Layers`, `PackagePlus`, `Settings`, `ShoppingCart` from `lucide-react` (drop `ReceiptText` only if it becomes unused — `COMING_SOON` no longer needs it).
2. `COMING_SOON` becomes just `[{ label: 'Clientes', icon: Contact }]`.
3. **New "Ventas" group** placed right after "Principal":

```jsx
{(can.operatePos || can.viewShifts) && (
    <SidebarGroup>
        <SidebarGroupLabel>Ventas</SidebarGroupLabel>
        <SidebarMenu>
            {can.operatePos && (
                <NavLink href={route('pos.index')} icon={ShoppingCart} label="Ventas" active={isActive('/ventas')} />
            )}
            {can.viewShifts && (
                <NavLink href={route('shifts.index')} icon={ClipboardList} label="Turnos" active={isActive('/turnos')} />
            )}
        </SidebarMenu>
    </SidebarGroup>
)}
```

4. **Inventario group** — widen the guard to include the new gates and add two links (Categorías after Perfumes, Insumos after Categorías). Update the group condition to `(can.viewPerfumes || can.manageCategories || can.manageSupplies || can.viewStock || can.viewInventoryLogs)` and insert:

```jsx
{can.manageCategories && (
    <NavLink href={route('categories.index')} icon={Layers} label="Categorías" active={isActive('/categorias')} />
)}
{can.manageSupplies && (
    <NavLink href={route('supplies.index')} icon={PackagePlus} label="Insumos" active={isActive('/insumos')} />
)}
```

Also make the Stock link active for both stock tabs: change its `active={current === '/stock'}` to `active={current === '/stock' || current.startsWith('/stock/insumos')}` (leave Movimientos as is; it matches `/stock/movimientos`).

5. **Administración group** — add Ajustes (after Sucursales) and widen its guard to include `can.viewSettings`:

```jsx
{can.viewSettings && (
    <NavLink href={route('settings.edit')} icon={Settings} label="Ajustes" active={isActive('/ajustes')} />
)}
```

Group condition becomes `(can.viewUsers || can.viewBranches || can.viewSettings)`.

- [ ] **Step 2: Verify** — `npm run build`; log in as each role and confirm: Vendedor sees Ventas + Turnos + Stock only; Admin sees Categorías, Insumos, Ajustes; "Ventas" no longer under Próximamente (Clientes remains).

- [ ] **Step 3: Commit**

```bash
git add resources/js/Components/AppSidebar.jsx
git commit -m "feat: add Ventas, catalog and Ajustes links to the sidebar"
```

---

## Task 20: Categorías pages + CategoryForm

**Files:**
- Create: `resources/js/Components/CategoryForm.jsx`, `resources/js/Pages/Categories/Index.jsx`, `resources/js/Pages/Categories/Create.jsx`, `resources/js/Pages/Categories/Edit.jsx`

**Interfaces:**
- Consumes: props from `CategoryController` (Task 12) — Index: `categories` (paginated), `filters`, `can`; Create: none; Edit: `category`.

- [ ] **Step 1: Write CategoryForm** (mirrors the `Field` pattern in `PerfumeForm`)

```jsx
// resources/js/Components/CategoryForm.jsx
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

export default function CategoryForm({ form, onSubmit, submitLabel, footer = null }) {
    const { data, setData, processing, errors } = form;

    return (
        <form onSubmit={onSubmit} className="space-y-6">
            <Field id="name" label="Nombre de la categoría" error={errors.name}>
                <Input id="name" value={data.name} required autoFocus aria-invalid={Boolean(errors.name)} onChange={(e) => setData('name', e.target.value)} />
            </Field>

            <Field id="price_per_oz" label="Precio por onza" error={errors.price_per_oz}>
                <Input id="price_per_oz" type="number" step="0.01" min="0" inputMode="decimal" value={data.price_per_oz} required aria-invalid={Boolean(errors.price_per_oz)} onChange={(e) => setData('price_per_oz', e.target.value)} />
                <span className="text-xs text-muted-foreground">Se cobra multiplicado por las onzas servidas.</span>
            </Field>

            <div className="flex items-center gap-3">
                <Switch id="is_active" checked={data.is_active} onCheckedChange={(v) => setData('is_active', v)} />
                <Label htmlFor="is_active" className="font-normal">Categoría activa</Label>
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

- [ ] **Step 2: Write Create + Edit** (mirror `Expenses/Create.jsx`)

`Categories/Create.jsx`: `useForm({ name: '', price_per_oz: '', is_active: true })`, submit `form.post(route('categories.store'))`, wrap in `AppLayout` title "Nueva categoría" breadcrumbs `[{label:'Inventario'},{label:'Categorías', href: route('categories.index')}]`, render `<CategoryForm … submitLabel="Crear categoría" footer={<Button asChild variant="ghost"><Link href={route('categories.index')}>Cancelar</Link></Button>} />`.

`Categories/Edit.jsx`: `useForm({ name: category.name, price_per_oz: category.price_per_oz, is_active: category.is_active })`, submit `form.put(route('categories.update', category.id))`, submitLabel "Guardar cambios".

- [ ] **Step 3: Write Index** (mirror `Expenses/Index.jsx`, simpler)

`Categories/Index.jsx`: `PageHeader` title "Categorías" with action `Nueva categoría` (only when `can.create`) linking `categories.create`; `ListSearch routeName="categories.index"`; a `Table` with columns Nombre, Precio/oz (`formatCurrency(c.price_per_oz)`), Perfumes (`c.perfumes_count`), Estado (Badge activo/inactivo), and a dropdown with Editar (`categories.edit`) + Eliminar (`ConfirmDialog` → `router.delete(route('categories.destroy', id))`); `Pagination meta={categories}`; `EmptyState` icon `Layers` when empty.

- [ ] **Step 4: Verify** — `npm run build`; create/edit/delete a category as Admin; confirm duplicate-name error renders under the field.

- [ ] **Step 5: Commit**

```bash
git add resources/js/Components/CategoryForm.jsx resources/js/Pages/Categories
git commit -m "feat: add categorias catalog screens"
```

---

## Task 21: Insumos catálogo — SupplyImage, SupplyForm, pages

**Files:**
- Create: `resources/js/Components/SupplyImage.jsx`, `resources/js/Components/SupplyForm.jsx`, `resources/js/Pages/Supplies/Index.jsx`, `resources/js/Pages/Supplies/Create.jsx`, `resources/js/Pages/Supplies/Edit.jsx`

**Interfaces:**
- Consumes: props from `SupplyController` (Task 13) — Index: `supplies`, `filters`, `typeOptions`, `can`; Create: `typeOptions`, `unitOptions`; Edit: `supply`, `typeOptions`, `unitOptions`.

- [ ] **Step 1: Write SupplyImage** (thumbnail with a package fallback)

```jsx
// resources/js/Components/SupplyImage.jsx
import { Package } from 'lucide-react';

export default function SupplyImage({ url, alt, className = 'size-10' }) {
    if (!url) {
        return (
            <span className={`grid ${className} shrink-0 place-items-center rounded-md bg-muted text-muted-foreground`} aria-hidden="true">
                <Package className="size-5" />
            </span>
        );
    }

    return <img src={url} alt={alt ?? ''} className={`${className} shrink-0 rounded-md object-cover`} />;
}
```

- [ ] **Step 2: Write SupplyForm** (type/unit selects; container-only capacity/price/image with live preview via `URL.createObjectURL`)

```jsx
// resources/js/Components/SupplyForm.jsx
import { Loader2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import SupplyImage from '@/Components/SupplyImage';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Switch } from '@/Components/ui/switch';

const CONTAINER = 'envase';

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

export default function SupplyForm({ form, onSubmit, submitLabel, typeOptions, unitOptions, currentImageUrl = null, footer = null }) {
    const { data, setData, processing, errors } = form;
    const [preview, setPreview] = useState(null);
    const isContainer = data.type === CONTAINER;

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
            <div className="grid gap-6 sm:grid-cols-2">
                <Field id="type" label="Tipo" error={errors.type}>
                    <Select value={data.type} onValueChange={(v) => setData('type', v)}>
                        <SelectTrigger id="type" aria-invalid={Boolean(errors.type)}><SelectValue placeholder="Elegí un tipo" /></SelectTrigger>
                        <SelectContent>
                            {typeOptions.map((o) => <SelectItem key={o.value} value={o.value}>{o.label}</SelectItem>)}
                        </SelectContent>
                    </Select>
                </Field>

                <Field id="unit" label="Unidad" error={errors.unit}>
                    <Select value={data.unit} onValueChange={(v) => setData('unit', v)}>
                        <SelectTrigger id="unit" aria-invalid={Boolean(errors.unit)}><SelectValue placeholder="Elegí una unidad" /></SelectTrigger>
                        <SelectContent>
                            {unitOptions.map((o) => <SelectItem key={o.value} value={o.value}>{o.label}</SelectItem>)}
                        </SelectContent>
                    </Select>
                </Field>
            </div>

            <Field id="name" label="Nombre" error={errors.name}>
                <Input id="name" value={data.name} required aria-invalid={Boolean(errors.name)} onChange={(e) => setData('name', e.target.value)} />
            </Field>

            {isContainer && (
                <div className="space-y-6 rounded-lg border border-border/60 bg-muted/40 p-4">
                    <p className="text-sm font-medium">Datos del envase</p>
                    <div className="grid gap-6 sm:grid-cols-2">
                        <Field id="capacity_ml" label="Capacidad (ml)" error={errors.capacity_ml} hint="Se usa para calcular el relleno de alcohol.">
                            <Input id="capacity_ml" type="number" min="1" step="1" inputMode="numeric" value={data.capacity_ml} aria-invalid={Boolean(errors.capacity_ml)} onChange={(e) => setData('capacity_ml', e.target.value)} />
                        </Field>
                        <Field id="price" label="Precio" error={errors.price} hint="0 = sin cargo (se cobra solo la loción).">
                            <Input id="price" type="number" min="0" step="0.01" inputMode="decimal" value={data.price} aria-invalid={Boolean(errors.price)} onChange={(e) => setData('price', e.target.value)} />
                        </Field>
                    </div>
                    <Field id="image" label="Imagen" error={errors.image} hint="JPG, PNG o WEBP hasta 2 MB.">
                        <div className="flex items-center gap-3">
                            <SupplyImage url={preview ?? currentImageUrl} alt={data.name} className="size-16" />
                            <Input id="image" type="file" accept="image/jpeg,image/png,image/webp" onChange={(e) => setData('image', e.target.files?.[0] ?? null)} />
                        </div>
                    </Field>
                </div>
            )}

            <div className="flex items-center gap-3">
                <Switch id="is_active" checked={data.is_active} onCheckedChange={(v) => setData('is_active', v)} />
                <Label htmlFor="is_active" className="font-normal">Insumo activo</Label>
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

- [ ] **Step 3: Write Create + Edit** (image upload needs `forceFormData`)

`Supplies/Create.jsx`: `useForm({ type: typeOptions[0]?.value ?? 'envase', unit: unitOptions[0]?.value ?? 'unidad', name: '', price: '', capacity_ml: '', image: null, is_active: true })`. Submit:
```jsx
const submit = (e) => {
    e.preventDefault();
    form.post(route('supplies.store'), { forceFormData: true });
};
```
Render `<SupplyForm form={form} typeOptions={typeOptions} unitOptions={unitOptions} onSubmit={submit} submitLabel="Crear insumo" footer={…cancel link…} />` inside `AppLayout` (title "Nuevo insumo", breadcrumbs Inventario / Insumos).

`Supplies/Edit.jsx`: prime `useForm({ type: supply.type, unit: supply.unit, name: supply.name, price: supply.price ?? '', capacity_ml: supply.capacity_ml ?? '', image: null, is_active: supply.is_active })`. Because Inertia's `put` can't stream a file, submit via POST + method spoofing:
```jsx
const submit = (e) => {
    e.preventDefault();
    // transform() returns undefined in @inertiajs/react — it is a setter, not chainable like Vue's.
    form.transform((d) => ({ ...d, _method: 'put' }));
    form.post(route('supplies.update', supply.id), { forceFormData: true });
};
```
Pass `currentImageUrl={supply.image_url}` to `SupplyForm`.

- [ ] **Step 4: Write Index** (mirror `Expenses/Index.jsx`)

`Supplies/Index.jsx`: `PageHeader` title "Insumos" action `Nuevo insumo` (gated `can.create`) → `supplies.create`; `ListSearch routeName="supplies.index"`; a type `Select` filter driven by `typeOptions` (with an "todos" option) using the `navigate({ type })` pattern; a `Table`: thumbnail (`SupplyImage url={s.image_url}`), Nombre, Tipo (Badge via `TONE_CLASS[s.type_tone]`), Unidad (`s.unit_label`), Precio (`s.price != null ? formatCurrency(s.price) : '—'`), Capacidad (`s.capacity_ml ? formatMl(s.capacity_ml) : '—'`), Estado, actions dropdown (Editar/Eliminar). `Pagination`, `EmptyState` icon `Package`.

- [ ] **Step 5: Verify** — `npm run build`; create a container with an image (preview shows, file persists), create an alcohol (no capacity/price/image fields), edit replacing the image, delete.

- [ ] **Step 6: Commit**

```bash
git add resources/js/Components/SupplyImage.jsx resources/js/Components/SupplyForm.jsx resources/js/Pages/Supplies
git commit -m "feat: add insumos catalog screens with image upload"
```

---

## Task 22: Ajustes page

**Files:**
- Create: `resources/js/Pages/Settings/Edit.jsx`

**Interfaces:**
- Consumes: props from `SettingController@edit` — `settings` (`pheromone_price_per_drop`, `alcohol_supply_id`, `pheromone_supply_id`), `alcoholOptions`, `pheromoneOptions`.

- [ ] **Step 1: Write the page**

`Settings/Edit.jsx`: `useForm({ pheromone_price_per_drop: settings.pheromone_price_per_drop ?? '0', alcohol_supply_id: settings.alcohol_supply_id ?? '', pheromone_supply_id: settings.pheromone_supply_id ?? '' })`. Submit `form.patch(route('settings.update'), { preserveScroll: true })`. Layout in a `Card`:
- `Field` "Precio de feromonas por gota" → number input (`step=0.01 min=0`), hint "Se suma por cada gota agregada a una loción."
- `Field` "Alcohol de relleno" → `Select` over `alcoholOptions` plus a "— Ninguno —" option that maps to `''`; on change `setData('alcohol_supply_id', v === 'none' ? '' : v)`. Hint: "El sistema descuenta este insumo para completar cada envase."
- `Field` "Feromona de consumo" → same shape over `pheromoneOptions`.
- Submit button "Guardar ajustes".

Use `AppLayout` title "Ajustes", breadcrumbs `[{label:'Administración'},{label:'Ajustes'}]`. For a Select whose value can be empty, use a sentinel: `value={data.alcohol_supply_id ? String(data.alcohol_supply_id) : 'none'}` and a `<SelectItem value="none">— Ninguno —</SelectItem>`.

- [ ] **Step 2: Verify** — `npm run build`; set price 500 and designate alcohol + pheromone; reload shows the saved selections; choosing "Ninguno" clears them.

- [ ] **Step 3: Commit**

```bash
git add resources/js/Pages/Settings/Edit.jsx
git commit -m "feat: add ajustes screen for pheromone price and designated supplies"
```

---

## Task 23: Perfume form — categoría obligatoria

**Files:**
- Modify: `resources/js/Components/PerfumeForm.jsx`; `app/Http/Controllers/PerfumeController.php`; `app/Http/Requests/StorePerfumeRequest.php` + `UpdatePerfumeRequest.php` (whichever exist); the perfume create/edit entry points (`NewPerfumeDialog.jsx` and any `Perfumes/Edit`).
- Test: extend `tests/Feature/` perfume test (or add `tests/Feature/PerfumeCategoryTest.php`).

**Interfaces:**
- Consumes: `categoryOptions` (`[{value,label}]`) passed from `PerfumeController@create/edit` and the perfume-creating controllers; `category_id` added to the perfume validation (`required`, exists on active categories).

- [ ] **Step 1: Write the failing test**

```php
<?php // tests/Feature/PerfumeCategoryTest.php
use App\Enums\Role;
use App\Models\Category;
use App\Models\Perfume;
use App\Models\User;

it('requires a category when creating a perfume', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->post(route('perfumes.store'), ['name' => 'Sin categoría', 'is_active' => true])
        ->assertSessionHasErrors('category_id');
});

it('stores the chosen category', function () {
    $category = Category::create(['name' => 'Nicho', 'price_per_oz' => 30]);
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->post(route('perfumes.store'), ['name' => 'Con categoría', 'category_id' => $category->id, 'is_active' => true])
        ->assertRedirect();
    expect(Perfume::where('name', 'Con categoría')->first()->category_id)->toBe($category->id);
});
```

- [ ] **Step 2: Run to verify it fails** → FAIL (category_id not validated).

- [ ] **Step 3: Wire the category through**

Backend: in `StorePerfumeRequest`/`UpdatePerfumeRequest` add
```php
'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('is_active', true)->whereNull('deleted_at')],
```
In `PerfumeController@create` and `@edit` (and wherever the create dialog is fed — check `InventoryController`/`PerfumeController`), pass:
```php
'categoryOptions' => \App\Models\Category::active()->orderBy('name')->get(['id', 'name'])
    ->map(fn ($c) => ['value' => $c->id, 'label' => $c->name]),
```
Ensure `category_id` is in the perfume `#[Fillable]` (done in Task 2).

Frontend `PerfumeForm.jsx`: add a `categoryOptions` prop and, right after the name field, a required category `Select` bound to `data.category_id` (sentinel-free since it's required):
```jsx
{categoryOptions && (
    <Field id="category_id" label="Categoría" error={errors.category_id}>
        <Select value={data.category_id ? String(data.category_id) : ''} onValueChange={(v) => setData('category_id', v)}>
            <SelectTrigger id="category_id" aria-invalid={Boolean(errors.category_id)}><SelectValue placeholder="Elegí una categoría" /></SelectTrigger>
            <SelectContent>
                {categoryOptions.map((o) => <SelectItem key={o.value} value={String(o.value)}>{o.label}</SelectItem>)}
            </SelectContent>
        </Select>
    </Field>
)}
```
(`Field`, `Select`, and imports already exist in the file.) Add `category_id: ''` (or the existing perfume's) to every `useForm` that builds a perfume, and pass `categoryOptions` into `PerfumeForm`/`NewPerfumeDialog`.

- [ ] **Step 4: Run to verify it passes** → `php artisan test --filter=PerfumeCategoryTest` → PASS; `npm run build`.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Requests/StorePerfumeRequest.php app/Http/Requests/UpdatePerfumeRequest.php app/Http/Controllers/PerfumeController.php resources/js/Components/PerfumeForm.jsx resources/js/Components/NewPerfumeDialog.jsx tests/Feature/PerfumeCategoryTest.php
git commit -m "feat: require a category when creating or editing a perfume"
```

---

## Task 24: Stock de insumos (tab) + diálogos + Ajustar extractos

**Files:**
- Create: `resources/js/Pages/SupplyInventory/Index.jsx`, `resources/js/Components/RestockSupplyDialog.jsx`, `resources/js/Components/AdjustStockDialog.jsx`, `resources/js/Components/StockTabs.jsx`
- Modify: `resources/js/Pages/Inventory/Index.jsx` (add tabs + Ajustar action)

**Interfaces:**
- Consumes: `SupplyInventoryController@index` props — `supplies` (list of `{id, supply_id, name, type_label, type_tone, unit_abbr, image_url, quantity, is_negative}`), `branches`, `selectedBranchId`, `filters.type`, `typeOptions`, `can` (`restock`, `adjust`). Extractos Index also gets `canAdjust` from `InventoryController` (add it: `'canAdjust' => $request->user()->can('adjust', InventoryItem::class)`).
- `AdjustStockDialog` posts to either `inventory.adjust` (extractos, `perfume_id`) or `supply-inventory.adjust` (insumos, `supply_id`) based on a `kind` prop.

- [ ] **Step 1: Shared `StockTabs`** (two sibling links styled as tabs)

```jsx
// resources/js/Components/StockTabs.jsx
import { Link } from '@inertiajs/react';

const TABS = [
    { key: 'extractos', label: 'Extractos', route: 'inventory.index' },
    { key: 'insumos', label: 'Insumos', route: 'supply-inventory.index' },
];

export default function StockTabs({ active, branchId }) {
    return (
        <div className="inline-flex rounded-lg border border-border/60 bg-muted/40 p-1" role="tablist">
            {TABS.map((t) => (
                <Link
                    key={t.key}
                    href={route(t.route, branchId ? { branch: branchId } : {})}
                    role="tab"
                    aria-selected={active === t.key}
                    className={`rounded-md px-4 py-1.5 text-sm font-medium transition ${active === t.key ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground'}`}
                >
                    {t.label}
                </Link>
            ))}
        </div>
    );
}
```

- [ ] **Step 2: `RestockSupplyDialog`** (mirror `RestockDialog.jsx`, swap ounces→quantity in the supply's unit)

```jsx
// resources/js/Components/RestockSupplyDialog.jsx
import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { formatQuantity } from '@/lib/format';

export default function RestockSupplyDialog({ branchId, supply, onClose }) {
    const form = useForm({ branch_id: branchId, supply_id: supply?.supply_id, quantity: '' });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('supply-inventory.restock'), { preserveScroll: true, onSuccess: () => onClose() });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Reabastecer</DialogTitle>
                    <DialogDescription>{supply?.name} — actual {formatQuantity(supply?.quantity, supply?.unit_abbr)}.</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4" id="restock-supply-form">
                    <div className="space-y-2">
                        <Label htmlFor="quantity">Cantidad a sumar ({supply?.unit_abbr})</Label>
                        <Input id="quantity" type="number" step="0.001" min="0.001" inputMode="decimal" value={form.data.quantity} autoFocus required aria-invalid={Boolean(form.errors.quantity)} onChange={(e) => form.setData('quantity', e.target.value)} />
                        {form.errors.quantity && <p role="alert" className="text-sm text-danger">{form.errors.quantity}</p>}
                    </div>
                </form>
                <DialogFooter>
                    <Button variant="ghost" type="button" onClick={onClose} disabled={form.processing}>Cancelar</Button>
                    <Button type="submit" form="restock-supply-form" disabled={form.processing}>
                        {form.processing && <Loader2 className="size-4 animate-spin" />}Sumar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
```

- [ ] **Step 3: `AdjustStockDialog`** (absolute quantity + required reason; reusable extract/supply)

```jsx
// resources/js/Components/AdjustStockDialog.jsx
import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';

// kind: 'extract' | 'supply'
export default function AdjustStockDialog({ kind, branchId, item, onClose }) {
    const isExtract = kind === 'extract';
    const routeName = isExtract ? 'inventory.adjust' : 'supply-inventory.adjust';
    const idField = isExtract ? 'perfume_id' : 'supply_id';
    const idValue = isExtract ? item.perfume_id : item.supply_id;
    const step = isExtract ? '0.01' : '0.001';
    const unit = isExtract ? 'oz' : item.unit_abbr;

    const form = useForm({ branch_id: branchId, [idField]: idValue, quantity: '', reason: '' });

    const submit = (e) => {
        e.preventDefault();
        form.post(route(routeName), { preserveScroll: true, onSuccess: () => onClose() });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Ajustar stock</DialogTitle>
                    <DialogDescription>{item.name} — fijá la cantidad real que hay en la sucursal.</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4" id="adjust-stock-form">
                    <div className="space-y-2">
                        <Label htmlFor="quantity">Cantidad real ({unit})</Label>
                        <Input id="quantity" type="number" step={step} min="0" inputMode="decimal" value={form.data.quantity} autoFocus required aria-invalid={Boolean(form.errors.quantity)} onChange={(e) => form.setData('quantity', e.target.value)} />
                        {form.errors.quantity && <p role="alert" className="text-sm text-danger">{form.errors.quantity}</p>}
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="reason">Motivo</Label>
                        <Textarea id="reason" rows={2} value={form.data.reason} required placeholder="Merma, reconciliación de conteo físico…" aria-invalid={Boolean(form.errors.reason)} onChange={(e) => form.setData('reason', e.target.value)} />
                        {form.errors.reason && <p role="alert" className="text-sm text-danger">{form.errors.reason}</p>}
                    </div>
                </form>
                <DialogFooter>
                    <Button variant="ghost" type="button" onClick={onClose} disabled={form.processing}>Cancelar</Button>
                    <Button type="submit" form="adjust-stock-form" disabled={form.processing}>
                        {form.processing && <Loader2 className="size-4 animate-spin" />}Guardar ajuste
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
```

- [ ] **Step 4: `SupplyInventory/Index.jsx`** (mirror `Inventory/Index.jsx` + `StockTabs`)

Model closely on `Inventory/Index.jsx`: same branch `Select` for managers, `StockTabs active="insumos"`, `StatCard`s (Insumos, Sin stock, count negatives), a type filter `Select` from `typeOptions`, and a `Table`: thumbnail (`SupplyImage`), Nombre, Tipo (Badge), Cantidad (`formatQuantity(s.quantity, s.unit_abbr)`, wrapped in `<span className={s.is_negative ? 'text-danger' : ''}>`), and per-row buttons: **Reabastecer** (when `can.restock`) → opens `RestockSupplyDialog`; **Ajustar** (when `can.adjust`) → opens `AdjustStockDialog kind="supply"`. Empty state icon `Package`.

- [ ] **Step 5: Extractos Index — add tabs + Ajustar**

Edit `resources/js/Pages/Inventory/Index.jsx`:
- Import `StockTabs` and `AdjustStockDialog`; accept new prop `canAdjust`.
- Render `<StockTabs active="extractos" branchId={selectedBranchId} />` just under the `PageHeader` (inside the branch-selected branch of the JSX).
- Add an `adjusting` state and, in the actions column, an **Ajustar** button (when `canAdjust`) next to Reabastecer that sets `adjusting` to the row; render `{adjusting && <AdjustStockDialog kind="extract" branchId={selectedBranchId} item={{ name: adjusting.name, perfume_id: adjusting.perfume_id }} onClose={() => setAdjusting(null)} />}`.

- [ ] **Step 6: Verify** — `npm run build`; as Admin switch between Extractos/Insumos tabs; restock a supply; adjust an extract down with a reason; confirm a negative supply shows red.

- [ ] **Step 7: Commit**

```bash
git add resources/js/Pages/SupplyInventory resources/js/Components/RestockSupplyDialog.jsx resources/js/Components/AdjustStockDialog.jsx resources/js/Components/StockTabs.jsx resources/js/Pages/Inventory/Index.jsx app/Http/Controllers/InventoryController.php
git commit -m "feat: add insumos stock tab, restock and adjust dialogs"
```

---

## Task 25: POS screen (open-shift panel, line builder, cart, stock warning)

**Files:**
- Create: `resources/js/Pages/Pos/Index.jsx`, `resources/js/Components/OpenShiftPanel.jsx`, `resources/js/Components/PosLineBuilder.jsx`, `resources/js/Components/PosCart.jsx`, `resources/js/Components/StockWarningDialog.jsx`, `resources/js/Components/CloseShiftDialog.jsx`

**Interfaces:**
- Consumes: `PosController@index` props — `openShift | null`, `canOpen` (no-shift case), and `catalog` (`perfumes`, `containers`, `pheromonePricePerDrop`, `designated`). Posts to `shifts.open`, `sales.store`, `shifts.close`.
- Cart line shape (client-only): `{ id, container, perfume, ounces, drops, lineTotal }` where `container`/`perfume` are the chosen catalog objects.

- [ ] **Step 1: `OpenShiftPanel`** (shown when no shift is open)

```jsx
// resources/js/Components/OpenShiftPanel.jsx
import { useForm } from '@inertiajs/react';
import { Loader2, PlayCircle } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';

export default function OpenShiftPanel({ canOpen }) {
    const form = useForm({ opening_float: '' });
    const submit = (e) => {
        e.preventDefault();
        form.post(route('shifts.open'), { preserveScroll: true });
    };

    return (
        <Card className="mx-auto max-w-md rounded-lg">
            <CardContent className="space-y-6 p-8 text-center">
                <span className="mx-auto grid size-14 place-items-center rounded-2xl bg-primary-soft text-primary"><PlayCircle className="size-7" /></span>
                <div>
                    <h2 className="text-lg font-semibold">Abrí tu turno</h2>
                    <p className="text-sm text-muted-foreground">Registrá el fondo inicial de la caja para empezar a vender.</p>
                </div>
                {canOpen ? (
                    <form onSubmit={submit} className="space-y-4 text-left">
                        <div className="space-y-2">
                            <Label htmlFor="opening_float">Fondo inicial</Label>
                            <Input id="opening_float" type="number" step="0.01" min="0" inputMode="decimal" value={form.data.opening_float} autoFocus required aria-invalid={Boolean(form.errors.opening_float)} onChange={(e) => form.setData('opening_float', e.target.value)} />
                            {form.errors.opening_float && <p role="alert" className="text-sm text-danger">{form.errors.opening_float}</p>}
                        </div>
                        <Button type="submit" className="w-full" disabled={form.processing}>
                            {form.processing && <Loader2 className="size-4 animate-spin" />}Abrir turno
                        </Button>
                    </form>
                ) : (
                    <p className="text-sm text-danger">Necesitás una sucursal asignada para abrir turno. Pedísela a un administrador.</p>
                )}
            </CardContent>
        </Card>
    );
}
```

- [ ] **Step 2: `PosLineBuilder`** (container + extract + ounces + drops → live line total → onAdd)

Key behaviors: container `Select` shows name + `formatMl(capacity)` + price when >0 + available units (warn when `quantity <= 0`); extract `Select` (searchable via a filter input) shows category, `formatCurrency(price_per_oz)`/oz and available oz; ounces input **prefilled** with `mlToOz(container.capacity_ml)` rounded to 2 when a container is chosen (editable); drops input (0 = none). Live line total = `ounces*price_per_oz + container.price + drops*pheromonePricePerDrop`.

```jsx
// resources/js/Components/PosLineBuilder.jsx
import { useMemo, useState } from 'react';
import { Plus } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { formatCurrency, formatMl, formatOunces, mlToOz } from '@/lib/format';

export default function PosLineBuilder({ containers, perfumes, pheromonePricePerDrop, onAdd }) {
    const [containerId, setContainerId] = useState('');
    const [perfumeId, setPerfumeId] = useState('');
    const [ounces, setOunces] = useState('');
    const [drops, setDrops] = useState('0');
    const [search, setSearch] = useState('');

    const container = containers.find((c) => String(c.id) === containerId) ?? null;
    const perfume = perfumes.find((p) => String(p.id) === perfumeId) ?? null;

    const filteredPerfumes = useMemo(
        () => perfumes.filter((p) => p.name.toLowerCase().includes(search.trim().toLowerCase())),
        [perfumes, search],
    );

    const chooseContainer = (value) => {
        setContainerId(value);
        const c = containers.find((x) => String(x.id) === value);
        if (c && !ounces) {
            setOunces(mlToOz(c.capacity_ml).toFixed(2));
        }
    };

    const oz = Number(ounces) || 0;
    const nDrops = Number(drops) || 0;
    const lineTotal = perfume ? oz * Number(perfume.price_per_oz ?? 0) + Number(container?.price ?? 0) + nDrops * Number(pheromonePricePerDrop) : 0;
    const canAdd = container && perfume && oz > 0;

    const add = () => {
        if (!canAdd) return;
        onAdd({ id: `${Date.now()}-${Math.round(oz * 100)}`, container, perfume, ounces: oz, drops: nDrops, lineTotal });
        setPerfumeId(''); setOunces(''); setDrops('0'); setSearch('');
    };

    return (
        <div className="space-y-4">
            <div className="space-y-2">
                <Label htmlFor="pos-container">Envase</Label>
                <Select value={containerId} onValueChange={chooseContainer}>
                    <SelectTrigger id="pos-container"><SelectValue placeholder="Elegí un envase" /></SelectTrigger>
                    <SelectContent>
                        {containers.map((c) => (
                            <SelectItem key={c.id} value={String(c.id)}>
                                {c.name} · {formatMl(c.capacity_ml)}{c.price > 0 ? ` · ${formatCurrency(c.price)}` : ''}{c.quantity <= 0 ? ' · sin stock' : ` · ${c.quantity} u`}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>

            <div className="space-y-2">
                <Label htmlFor="pos-search">Extracto</Label>
                <Input id="pos-search" value={search} placeholder="Buscar extracto…" onChange={(e) => setSearch(e.target.value)} />
                <Select value={perfumeId} onValueChange={setPerfumeId}>
                    <SelectTrigger><SelectValue placeholder="Elegí un extracto" /></SelectTrigger>
                    <SelectContent>
                        {filteredPerfumes.map((p) => (
                            <SelectItem key={p.id} value={String(p.id)}>
                                {p.name} · {formatCurrency(p.price_per_oz)}/oz · {formatOunces(p.quantity_oz)}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>

            <div className="grid grid-cols-2 gap-4">
                <div className="space-y-2">
                    <Label htmlFor="pos-ounces">Onzas</Label>
                    <Input id="pos-ounces" type="number" step="0.01" min="0.01" inputMode="decimal" value={ounces} onChange={(e) => setOunces(e.target.value)} />
                </div>
                <div className="space-y-2">
                    <Label htmlFor="pos-drops">Feromonas (gotas)</Label>
                    <Input id="pos-drops" type="number" step="1" min="0" inputMode="numeric" value={drops} onChange={(e) => setDrops(e.target.value)} />
                </div>
            </div>

            <div className="flex items-center justify-between rounded-lg bg-muted/50 px-4 py-3">
                <span className="text-sm text-muted-foreground">Total de la línea</span>
                <span className="text-lg font-semibold tabular-nums">{formatCurrency(lineTotal)}</span>
            </div>

            <Button type="button" className="w-full" disabled={!canAdd} onClick={add}>
                <Plus className="size-4" />Agregar al carrito
            </Button>
        </div>
    );
}
```

- [ ] **Step 3: `PosCart`** (lines + remove + grand total + Cobrar)

```jsx
// resources/js/Components/PosCart.jsx
import { Trash2, ShoppingCart } from 'lucide-react';
import EmptyState from '@/Components/EmptyState';
import { Button } from '@/Components/ui/button';
import { formatCurrency, formatOunces } from '@/lib/format';

export default function PosCart({ lines, onRemove, onCheckout, processing }) {
    const total = lines.reduce((sum, l) => sum + l.lineTotal, 0);

    if (lines.length === 0) {
        return <EmptyState icon={ShoppingCart} title="Carrito vacío" description="Agregá líneas desde el panel de la izquierda." />;
    }

    return (
        <div className="space-y-4">
            <ul className="divide-y divide-border/60">
                {lines.map((l) => (
                    <li key={l.id} className="flex items-start justify-between gap-3 py-3">
                        <div>
                            <p className="font-medium">{l.perfume.name}</p>
                            <p className="text-xs text-muted-foreground">{l.container.name} · {formatOunces(l.ounces)}{l.drops > 0 ? ` · ${l.drops} gotas` : ''}</p>
                        </div>
                        <div className="flex items-center gap-2">
                            <span className="tabular-nums font-medium">{formatCurrency(l.lineTotal)}</span>
                            <Button variant="ghost" size="icon" aria-label="Quitar línea" onClick={() => onRemove(l.id)}><Trash2 className="size-4" /></Button>
                        </div>
                    </li>
                ))}
            </ul>
            <div className="flex items-center justify-between border-t border-border/60 pt-4">
                <span className="text-sm text-muted-foreground">Total</span>
                <span className="text-2xl font-bold tabular-nums">{formatCurrency(total)}</span>
            </div>
            <Button type="button" className="w-full" size="lg" disabled={processing} onClick={onCheckout}>Cobrar</Button>
        </div>
    );
}
```

- [ ] **Step 4: `StockWarningDialog`** (lists components short in the system; Continuar / Cancelar)

```jsx
// resources/js/Components/StockWarningDialog.jsx
import { AlertTriangle } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';

export default function StockWarningDialog({ shortages, onConfirm, onCancel, processing }) {
    return (
        <Dialog open onOpenChange={(open) => !open && onCancel()}>
            <DialogContent>
                <DialogHeader>
                    <div className="mx-auto grid size-12 place-items-center rounded-full bg-warning-soft text-warning"><AlertTriangle className="size-6" /></div>
                    <DialogTitle className="text-center">Sin existencias en el sistema</DialogTitle>
                    <DialogDescription className="text-center">
                        Estos componentes no tienen stock cargado. Puede que quede en físico; si continuás, el sistema quedará en negativo (recordá reabastecer).
                    </DialogDescription>
                </DialogHeader>
                <ul className="rounded-lg bg-muted/50 p-4 text-sm">
                    {shortages.map((name) => <li key={name} className="py-0.5">• {name}</li>)}
                </ul>
                <DialogFooter>
                    <Button variant="ghost" onClick={onCancel} disabled={processing}>Cancelar venta</Button>
                    <Button onClick={onConfirm} disabled={processing}>Continuar venta</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
```

- [ ] **Step 5: `Pos/Index.jsx`** (ties it together; client-side shortage detection then one atomic post)

Logic:
- If `openShift` is null → render `<OpenShiftPanel canOpen={canOpen} />`.
- Else two-column layout: left `PosLineBuilder`, right `PosCart`. Header shows shift info (`relativeTime(openShift.opened_at)`, `sales_count`, `formatCurrency(sales_total)`) + a "Cerrar turno" button opening `CloseShiftDialog`.
- Maintain `lines` state. `checkout()` computes shortages **client-side** by aggregating per perfume (oz vs `perfume.quantity_oz`), per container (units vs `container.quantity`), plus alcohol/pheromone if `catalog.designated.*` present (aggregate fill ml → compare to designated alcohol quantity in its unit is approximate; for the warning, compare drops to `designated.pheromone.quantity` and fill to `designated.alcohol.quantity` only when those objects exist). If any shortage → open `StockWarningDialog`; else submit.
- `submit()` uses `router.post(route('sales.store'), { items: lines.map(l => ({ container_id: l.container.id, perfume_id: l.perfume.id, ounces: l.ounces, pheromone_drops: l.drops })) }, { preserveScroll: true, onSuccess: () => setLines([]) })`. The flash toast (existing global handler) shows the ticket + shortages message from the server.

```jsx
// resources/js/Pages/Pos/Index.jsx
import { router } from '@inertiajs/react';
import { useState } from 'react';
import { DoorClosed } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import OpenShiftPanel from '@/Components/OpenShiftPanel';
import PosLineBuilder from '@/Components/PosLineBuilder';
import PosCart from '@/Components/PosCart';
import StockWarningDialog from '@/Components/StockWarningDialog';
import CloseShiftDialog from '@/Components/CloseShiftDialog';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { formatCurrency, relativeTime } from '@/lib/format';

function detectShortages(lines, designated) {
    const short = new Set();
    const ozByPerfume = {}; const unitsByContainer = {}; let drops = 0;
    for (const l of lines) {
        ozByPerfume[l.perfume.id] = (ozByPerfume[l.perfume.id] ?? 0) + l.ounces;
        unitsByContainer[l.container.id] = (unitsByContainer[l.container.id] ?? 0) + 1;
        drops += l.drops;
    }
    for (const l of lines) {
        if (ozByPerfume[l.perfume.id] > Number(l.perfume.quantity_oz)) short.add(l.perfume.name);
        if (unitsByContainer[l.container.id] > Number(l.container.quantity)) short.add(l.container.name);
    }
    if (designated?.pheromone && drops > Number(designated.pheromone.quantity)) short.add('Feromonas');
    return [...short];
}

export default function Index({ openShift, canOpen, catalog }) {
    const [lines, setLines] = useState([]);
    const [warning, setWarning] = useState(null);
    const [closing, setClosing] = useState(false);
    const [processing, setProcessing] = useState(false);

    if (!openShift) {
        return (
            <AppLayout title="Ventas" breadcrumbs={[{ label: 'Ventas' }]}>
                <PageHeader title="Ventas" description="Abrí tu turno para empezar a vender." />
                <OpenShiftPanel canOpen={canOpen} />
            </AppLayout>
        );
    }

    const submit = () => {
        setProcessing(true);
        router.post(route('sales.store'), {
            items: lines.map((l) => ({ container_id: l.container.id, perfume_id: l.perfume.id, ounces: l.ounces, pheromone_drops: l.drops })),
        }, {
            preserveScroll: true,
            onSuccess: () => { setLines([]); setWarning(null); },
            onFinish: () => setProcessing(false),
        });
    };

    const checkout = () => {
        const shortages = detectShortages(lines, catalog.designated);
        if (shortages.length > 0) { setWarning(shortages); return; }
        submit();
    };

    return (
        <AppLayout title="Ventas" breadcrumbs={[{ label: 'Ventas' }]}>
            <PageHeader
                title="Ventas"
                description={`Turno abierto ${relativeTime(openShift.opened_at)} · ${openShift.sales_count} ventas · ${formatCurrency(openShift.sales_total)}`}
                action={<Button variant="outline" onClick={() => setClosing(true)}><DoorClosed className="size-4" />Cerrar turno</Button>}
            />
            <div className="grid gap-6 lg:grid-cols-2">
                <Card className="rounded-lg"><CardHeader><CardTitle>Nueva línea</CardTitle></CardHeader>
                    <CardContent><PosLineBuilder containers={catalog.containers} perfumes={catalog.perfumes} pheromonePricePerDrop={catalog.pheromonePricePerDrop} onAdd={(line) => setLines((prev) => [...prev, line])} /></CardContent>
                </Card>
                <Card className="rounded-lg"><CardHeader><CardTitle>Carrito</CardTitle></CardHeader>
                    <CardContent><PosCart lines={lines} onRemove={(id) => setLines((prev) => prev.filter((l) => l.id !== id))} onCheckout={checkout} processing={processing} /></CardContent>
                </Card>
            </div>

            {warning && <StockWarningDialog shortages={warning} onConfirm={submit} onCancel={() => setWarning(null)} processing={processing} />}
            {closing && <CloseShiftDialog shift={openShift} onClose={() => setClosing(false)} />}
        </AppLayout>
    );
}
```

- [ ] **Step 6: Verify** — `npm run build`; open a shift; add two lines (one exceeding extract stock); Cobrar → warning lists the short extract; Continuar posts; toast shows ticket + "Revisá el stock de…"; cart clears; stock refreshes on the next visit.

- [ ] **Step 7: Commit**

```bash
git add resources/js/Pages/Pos resources/js/Components/OpenShiftPanel.jsx resources/js/Components/PosLineBuilder.jsx resources/js/Components/PosCart.jsx resources/js/Components/StockWarningDialog.jsx
git commit -m "feat: add POS screen with cart, live pricing and stock warning"
```

---

## Task 26: Turnos pages + CloseShiftDialog

**Files:**
- Create: `resources/js/Components/CloseShiftDialog.jsx`, `resources/js/Pages/Shifts/Index.jsx`, `resources/js/Pages/Shifts/Show.jsx`

**Interfaces:**
- Consumes: `ShiftController` props — Index: `shifts` (paginated), `filters`, `branches`, `canFilterBranch`; Show: `shift` (with `sales[].items[]`). `CloseShiftDialog` posts `shifts.close` with `counted_amount` + `note`, showing expected = `opening_float + sales_total` and live difference.

- [ ] **Step 1: `CloseShiftDialog`** (expected vs counted → live difference)

```jsx
// resources/js/Components/CloseShiftDialog.jsx
import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { formatCurrency } from '@/lib/format';

export default function CloseShiftDialog({ shift, onClose }) {
    // shift may be the POS `openShift` (no floats) — fall back to 0 when absent.
    const expected = Number(shift.opening_float ?? 0) + Number(shift.sales_total ?? 0);
    const form = useForm({ counted_amount: '', note: '' });
    const counted = Number(form.data.counted_amount) || 0;
    const difference = counted - expected;

    const submit = (e) => {
        e.preventDefault();
        form.patch(route('shifts.close', shift.id), { preserveScroll: true, onSuccess: () => onClose() });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Cerrar turno</DialogTitle>
                    <DialogDescription>Contá la caja y registrá el arqueo.</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4" id="close-shift-form">
                    <div className="flex items-center justify-between rounded-lg bg-muted/50 px-4 py-3 text-sm">
                        <span className="text-muted-foreground">Esperado (fondo + ventas)</span>
                        <span className="font-semibold tabular-nums">{formatCurrency(expected)}</span>
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="counted_amount">Conteo físico</Label>
                        <Input id="counted_amount" type="number" step="0.01" min="0" inputMode="decimal" value={form.data.counted_amount} autoFocus required aria-invalid={Boolean(form.errors.counted_amount)} onChange={(e) => form.setData('counted_amount', e.target.value)} />
                        {form.errors.counted_amount && <p role="alert" className="text-sm text-danger">{form.errors.counted_amount}</p>}
                    </div>
                    <div className="flex items-center justify-between px-1 text-sm">
                        <span className="text-muted-foreground">Diferencia</span>
                        <span className={`font-semibold tabular-nums ${difference < 0 ? 'text-danger' : difference > 0 ? 'text-info' : ''}`}>
                            {difference > 0 ? 'Sobrante ' : difference < 0 ? 'Faltante ' : ''}{formatCurrency(difference)}
                        </span>
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="note">Nota (opcional)</Label>
                        <Textarea id="note" rows={2} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                    </div>
                </form>
                <DialogFooter>
                    <Button variant="ghost" type="button" onClick={onClose} disabled={form.processing}>Cancelar</Button>
                    <Button type="submit" form="close-shift-form" disabled={form.processing}>
                        {form.processing && <Loader2 className="size-4 animate-spin" />}Cerrar turno
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
```

> The POS passes its `openShift` to this dialog, so it relies on `openShift.opening_float` and `openShift.sales_total` for "Esperado". Both are already included in the Task 16 `openShift` payload — no extra work here, just don't drop them.

- [ ] **Step 2: `Shifts/Index.jsx`** (mirror `Expenses/Index.jsx`)

Table columns: Fecha (`formatDate(opened_at)`), Usuario, Sucursal, Estado (Badge "Abierto"/"Cerrado"), Ventas (`sales_count ?? '—'`), Facturado (`sales_total != null ? formatCurrency : '—'`), Diferencia (`difference != null` → colored like the dialog). Row links to `shifts.show`. When `canFilterBranch`, show the branch `Select` filter (like Expenses). `EmptyState` icon `ClipboardList`.

- [ ] **Step 3: `Shifts/Show.jsx`** (the arqueo report)

Header `StatCard`s: Fondo inicial, Ventas (`sales_count`), Facturado (`sales_total`), Contado (`counted_amount`), Diferencia (colored). If `shift.is_open`, show a "Cerrar turno" button (opens `CloseShiftDialog`) — only for the owner/manager (button always rendered on this page since the server authorized `view`; closing is re-checked server-side). List each sale (ticket `uuid.slice(0,8)`, `formatDate(created_at)`, `formatCurrency(total)`) with its items (perfume · container · `formatOunces(ounces)` · drops · `formatCurrency(line_total)`), inside cards or a table. `note` shown if present.

- [ ] **Step 4: Verify** — `npm run build`; close a turno from the POS (difference computes live); open `Turnos`, filter by branch as Admin; open a shift detail and see its sales + line breakdown.

- [ ] **Step 5: Commit**

```bash
git add resources/js/Components/CloseShiftDialog.jsx resources/js/Pages/Shifts
git commit -m "feat: add turnos list, arqueo detail and close-shift dialog"
```

---

## Task 27: Demo seeder + storage link

**Files:**
- Modify: `database/seeders/DemoSeeder.php`
- Docs/setup: run `php artisan storage:link` (note in README/setup if one exists)

**Interfaces:**
- Consumes: every model + `Setting`, `OpenShift`, `RegisterSale`.

- [ ] **Step 1: Extend `DemoSeeder`**

After the existing branch/user/perfume/inventory seeding, add (keep `DatabaseSeeder`/production seeding of only the Superadmin unchanged):

```php
use App\Actions\OpenShift;
use App\Actions\RegisterSale;
use App\Enums\SupplyType;
use App\Enums\SupplyUnit;
use App\Models\Category;
use App\Models\Setting;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;

// ...inside run(), after the current body:

$disenador = Category::create(['name' => 'Diseñador', 'price_per_oz' => 20]);
$nicho = Category::create(['name' => 'Nicho', 'price_per_oz' => 35]);

// Give each demo perfume a category (alternating).
$perfumes->each(fn ($p, $i) => $p->update(['category_id' => $i % 2 === 0 ? $disenador->id : $nicho->id]));

$env60 = Supply::factory()->container(60, 0)->create(['name' => 'Envase 60ml']);
$env100 = Supply::factory()->container(100, 0)->create(['name' => 'Envase 100ml']);
$envLujo = Supply::factory()->container(100, 1800)->create(['name' => 'Envase Lujo 100ml']);
$alcohol = Supply::factory()->alcohol()->create(['name' => 'Alcohol etílico', 'unit' => SupplyUnit::Liter]);
$feromona = Supply::factory()->pheromone()->create(['name' => 'Feromona Attract', 'unit' => SupplyUnit::Drop]);

Setting::set('pheromone_price_per_drop', '500');
Setting::set('alcohol_supply_id', (string) $alcohol->id);
Setting::set('pheromone_supply_id', (string) $feromona->id);

$branch = $branches->first();
foreach ([[$env60, 40], [$env100, 30], [$envLujo, 8], [$alcohol, 20], [$feromona, 500]] as [$supply, $qty]) {
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $supply->id, 'quantity' => $qty]);
}

// A demo vendor with an open shift and a couple of sample sales.
$vendedor = User::where('email', 'vendedor@aroma.test')->first();
if ($vendedor !== null) {
    app(OpenShift::class)->handle($vendedor, 5000);
    app(RegisterSale::class)->handle($vendedor, [
        ['container_id' => $env100->id, 'perfume_id' => $perfumes->first()->id, 'ounces' => 2, 'pheromone_drops' => 0],
    ]);
    app(RegisterSale::class)->handle($vendedor, [
        ['container_id' => $envLujo->id, 'perfume_id' => $perfumes->get(1)->id, 'ounces' => 1.5, 'pheromone_drops' => 3],
    ]);
}
```

> `Supply::factory()->container($ml, $price)->create(['name' => …])` — the state sets a default name; the explicit `name` override wins. `$perfumes->each(fn ($p, $i) => …)` relies on the collection created earlier in `run()`.

- [ ] **Step 2: Run the seeder**

Run: `php artisan migrate:fresh --seed` (local). Expected: no errors; `Setting`, supplies, supply stock, an open shift and two sales exist. Then `php artisan storage:link` so `/storage/...` serves supply images.

- [ ] **Step 3: Verify** — Log in as `vendedor@aroma.test`: `/ventas` shows the open shift with 2 sales; the catalog lists envases with stock; `/stock/insumos` shows alcohol/feromona/envases; `/turnos` lists the open shift with its sales.

- [ ] **Step 4: Commit**

```bash
git add database/seeders/DemoSeeder.php
git commit -m "chore: seed categories, supplies, stock and demo sales for local dev"
```

---

## Task 28: Movimientos de insumos (Superadmin)

**Files:**
- Create: `resources/js/Pages/SupplyInventoryLogs/Index.jsx`, `resources/js/Components/MovementTabs.jsx`
- Modify: `resources/js/Components/AppSidebar.jsx` (the existing "Movimientos" link becomes tabbed extractos/insumos, or add a second gated link)

**Interfaces:**
- Consumes: `SupplyInventoryLogController@index` props (Task 17) — `logs` (paginated: `id, supply_name, branch, user, quantity_before, quantity_after, note, created_at`), `filters`, `branches`, `canFilterBranch`. Superadmin-only, in parity with the extractos movements page (`InventoryLogController`). Gate reuses `can.viewInventoryLogs` (Superadmin).

- [ ] **Step 1: `MovementTabs`** (two sibling links, same shape as `StockTabs`)

```jsx
// resources/js/Components/MovementTabs.jsx
import { Link } from '@inertiajs/react';

const TABS = [
    { key: 'extractos', label: 'Extractos', route: 'inventory-logs.index' },
    { key: 'insumos', label: 'Insumos', route: 'supply-inventory-logs.index' },
];

export default function MovementTabs({ active }) {
    return (
        <div className="inline-flex rounded-lg border border-border/60 bg-muted/40 p-1" role="tablist">
            {TABS.map((t) => (
                <Link key={t.key} href={route(t.route)} role="tab" aria-selected={active === t.key}
                    className={`rounded-md px-4 py-1.5 text-sm font-medium transition ${active === t.key ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground'}`}>
                    {t.label}
                </Link>
            ))}
        </div>
    );
}
```

- [ ] **Step 2: `SupplyInventoryLogs/Index.jsx`** — mirror the existing extractos movements page (`resources/js/Pages/InventoryLogs/Index.jsx`; read it first). Render `<MovementTabs active="insumos" />` under the `PageHeader`; table columns: Fecha (`formatDate(created_at)`), Insumo (`log.supply_name`), Sucursal, Usuario, Antes (`formatQuantity(log.quantity_before)`), Después (`formatQuantity(log.quantity_after)` — red when negative), Nota. `Pagination`, `EmptyState` icon `ScrollText`.

- [ ] **Step 3:** Also add `<MovementTabs active="extractos" />` to the existing `InventoryLogs/Index.jsx` so both pages share the tab switch.

- [ ] **Step 4:** Sidebar — the existing "Movimientos" link (Superadmin, `viewInventoryLogs`) still points to `inventory-logs.index`; the tabs handle the switch. No new sidebar link required. (Verify the "Movimientos" NavLink stays active for `/stock/insumos/movimientos` too — extend its `active` to `isActive('/stock/movimientos') || isActive('/stock/insumos/movimientos')`.)

- [ ] **Step 5: Verify** — `npm run build`; as Superadmin, open Movimientos, switch to the Insumos tab, confirm supply movements (from restocks, adjusts and sales) are listed with before/after and note.

- [ ] **Step 6: Commit**

```bash
git add resources/js/Pages/SupplyInventoryLogs resources/js/Components/MovementTabs.jsx resources/js/Pages/InventoryLogs/Index.jsx resources/js/Components/AppSidebar.jsx
git commit -m "feat: add insumos movements page in parity with extractos"
```

---

## Final integration pass

- [ ] Run the whole suite: `php artisan test`. Expected: all green.
- [ ] `npm run build` clean; `npm run lint` if the script exists.
- [ ] Manual smoke as each role against the access matrix in the spec (§ Matriz de acceso): Vendedor cannot reach `/categorias`, `/insumos`, `/ajustes`, cannot adjust stock, sees only own turnos; Admin/Super can.
- [ ] Confirm a sale with everything designated deducts extract + envase + alcohol + feromona in one movement each; and that leaving stock negative shows red on `/stock` and `/stock/insumos`.
- [ ] Commit any final fixes.

```bash
git commit -am "test: Fase 3 full suite green"
```
