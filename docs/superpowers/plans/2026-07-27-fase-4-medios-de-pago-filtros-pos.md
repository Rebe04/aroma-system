# Fase 4 — Medios de Pago, Filtros de Movimientos y Refinamientos del POS

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Registrar cómo se paga cada venta —con medios administrables, pago dividido y recargos congelados—, separar el efectivo del cajón del total facturado en el arqueo, y agregar filtros de fecha/usuario a los movimientos de stock más tres refinamientos del POS.

**Architecture:** Una venta pasa a tener N filas en `sale_payments`. `RegisterSale` sigue siendo la única autoridad sobre el precio: calcula el subtotal desde los precios del servidor, exige que la suma de los pagos coincida exactamente con él, computa el recargo de cada medio con la configuración vigente y lo congela en la fila del pago (mismo patrón con el que `sale_items` ya congela `price_per_oz`). `CloseShift` deja de esperar el total de las ventas en el cajón y espera solo `cash_total`, la suma de los pagos cuyos medios cuentan como efectivo, persistida en el turno. Los filtros de fecha convierten los límites del día de Bogotá a UTC en un helper (`App\Support\BusinessDay`) en vez de cambiar el huso de la aplicación.

**Tech Stack:** Laravel 13 · Inertia.js v2 · React 18 · Tailwind v4 · shadcn/ui sobre `radix-ui` · Pest v4 · Ziggy · Laravel Pint · Vite 8.

**Spec:** `docs/superpowers/specs/2026-07-27-fase-4-medios-de-pago-filtros-pos-design.md`

## Global Constraints

- **Idioma:** todo el copy visible al usuario en **español colombiano con tuteo** ("ingresa", "puedes", "elige", "tienes"). **Nunca voseo** ("ingresá", "podés", "elegí"). Aplica a validaciones, flash, placeholders, labels y `EmptyState`.
- **Moneda:** COP. Formateo desde `resources/js/lib/format.js` (`formatCurrency`). No introduzcas otro formateador.
- **Sin dependencias nuevas de npm.** El combobox se construye sobre `radix-ui`, que ya está en `package.json`. No instales `cmdk` ni ninguna otra librería.
- **Sin dependencias nuevas de Composer.**
- **Estilo PHP:** ejecuta `./vendor/bin/pint --dirty` antes de cada commit. Tipos declarados en firmas y retornos.
- **Precios y montos:** `decimal(12,2)` en base, `round(..., 2)` en PHP, `decimal:0,2` en validación.
- **El servidor es la autoridad del precio.** El cliente nunca envía subtotales, totales ni recargos: solo envía qué medio, cuánto y el número de recibo.
- **Migraciones:** timestamps `2026_07_27_1201xx` en adelante, posteriores a `2026_07_25_120900`. Las migraciones **no importan clases de `App\`** (enums, modelos): usan literales, para que un refactor futuro del código no reescriba la historia.
- **Tests:** Pest. Toda tarea termina con la suite completa en verde (`php artisan test`). No marques una tarea como hecha con tests rojos.
- **Comentarios:** solo donde expliquen un *porqué* que el código no dice. Sigue la densidad del código existente.

---

## Estructura de archivos

**Crear:**

| Archivo | Responsabilidad |
|---|---|
| `config/aroma.php` | Huso horario de negocio |
| `app/Enums/SurchargeType.php` | Porcentual/fijo + el cálculo del recargo |
| `app/Support/BusinessDay.php` | Límites de día Bogotá → UTC |
| `app/Models/PaymentMethod.php` | Catálogo de medios |
| `app/Models/SalePayment.php` | Línea de pago de una venta |
| `app/Policies/PaymentMethodPolicy.php` | Solo Admin/Superadmin |
| `app/Http/Controllers/PaymentMethodController.php` | CRUD |
| `app/Http/Requests/StorePaymentMethodRequest.php` | Validación de creación |
| `app/Http/Requests/UpdatePaymentMethodRequest.php` | Validación de edición |
| `database/factories/PaymentMethodFactory.php` | Fixtures de medios |
| `database/factories/SalePaymentFactory.php` | Fixtures de pagos |
| 4 migraciones (`2026_07_27_1201..1204`) | Esquema + siembra + respaldo |
| `resources/js/Components/PaymentMethodForm.jsx` | Formulario compartido del CRUD |
| `resources/js/Pages/PaymentMethods/{Index,Create,Edit}.jsx` | Pantallas del CRUD |
| `resources/js/Components/PosPaymentDialog.jsx` | Diálogo de cobro |
| `resources/js/Components/PerfumeCombobox.jsx` | Select con búsqueda de extractos |
| `resources/js/Components/LogFilters.jsx` | Barra de filtros compartida por ambos movimientos |
| `resources/js/Components/ui/popover.jsx` | Primitiva Radix del combobox |
| `resources/js/lib/search.js` | Normalización sin tildes ni puntuación |

**Modificar:** `app/Actions/RegisterSale.php`, `app/Actions/CloseShift.php`, `app/Models/{Sale,Shift}.php`, `app/Http/Controllers/{Pos,Sale,Shift,InventoryLog,SupplyInventoryLog}Controller.php`, `app/Http/Requests/StoreSaleRequest.php`, `app/Http/Middleware/HandleInertiaRequests.php`, `routes/web.php`, `database/seeders/DemoSeeder.php`, `database/factories/SaleFactory.php`, `resources/js/Components/{AppSidebar,PosLineBuilder,CloseShiftDialog}.jsx`, `resources/js/Pages/{Pos/Index,Shifts/Show,Inventory/Logs,SupplyInventory/Logs}.jsx`, `resources/js/lib/format.js`, `tests/Pest.php`.

---

### Task 1: Fundamentos — enum de recargo y helper de día hábil

Tres piezas puras, sin dependencias, que el resto del plan consume. `SurchargeType` lleva el cálculo del recargo consigo para que exista en un solo lugar; `BusinessDay` resuelve el sesgo de 5 horas entre UTC y Bogotá.

**Files:**
- Create: `config/aroma.php`
- Create: `app/Enums/SurchargeType.php`
- Create: `app/Support/BusinessDay.php`
- Test: `tests/Unit/SurchargeTypeTest.php`
- Test: `tests/Unit/BusinessDayTest.php`

**Interfaces:**
- Produces: `SurchargeType::Percent` (`'porcentual'`), `SurchargeType::Fixed` (`'fijo'`); `->label(): string`; `->on(float $amount, float $value): float`; `SurchargeType::options(): array<int, array{value: string, label: string}>`.
- Produces: `BusinessDay::range(?string $from, ?string $to): array{0: ?CarbonImmutable, 1: ?CarbonImmutable}`; `BusinessDay::today(): string` (formato `Y-m-d`).
- Produces: clave de config `aroma.timezone`.

- [ ] **Step 1: Escribe las pruebas que fallan**

`tests/Unit/SurchargeTypeTest.php`:

```php
<?php

use App\Enums\SurchargeType;

it('charges a percentage of the amount paid with the method', function () {
    expect(SurchargeType::Percent->on(25000, 3))->toBe(750.0);
});

it('rounds a percentage to two decimals', function () {
    // 3% de 1.005 = 0.03015 -> 0.03
    expect(SurchargeType::Percent->on(1.005, 3))->toBe(0.03);
});

it('charges a fixed surcharge regardless of the amount', function () {
    expect(SurchargeType::Fixed->on(25000, 2000))->toBe(2000.0)
        ->and(SurchargeType::Fixed->on(1, 2000))->toBe(2000.0);
});

it('exposes labels and options for the form', function () {
    expect(SurchargeType::Percent->label())->toBe('Porcentual')
        ->and(SurchargeType::options())->toBe([
            ['value' => 'porcentual', 'label' => 'Porcentual'],
            ['value' => 'fijo', 'label' => 'Fijo'],
        ]);
});
```

`tests/Unit/BusinessDayTest.php`:

```php
<?php

use App\Support\BusinessDay;

it('converts a Bogota day into the UTC instants that bound it', function () {
    [$from, $to] = BusinessDay::range('2026-07-27', '2026-07-27');

    // Bogota es UTC-5: el dia arranca a las 05:00 UTC y termina 5 horas
    // despues de la medianoche local.
    expect($from->toDateTimeString())->toBe('2026-07-27 05:00:00')
        ->and($to->toDateTimeString())->toBe('2026-07-28 04:59:59');
});

it('returns null for a missing or blank bound', function () {
    expect(BusinessDay::range(null, null))->toBe([null, null])
        ->and(BusinessDay::range('', '  '))->toBe([null, null]);
});

it('leaves the open end open when only one bound is given', function () {
    [$from, $to] = BusinessDay::range('2026-07-27', null);

    expect($from->toDateTimeString())->toBe('2026-07-27 05:00:00')
        ->and($to)->toBeNull();
});

it('reports today in the business timezone, not UTC', function () {
    // 2026-07-28 02:00 UTC sigue siendo 27 de julio en Bogota.
    $this->travelTo('2026-07-28 02:00:00');

    expect(BusinessDay::today())->toBe('2026-07-27');
});
```

- [ ] **Step 2: Corre las pruebas y confirma que fallan**

Run: `php artisan test tests/Unit/SurchargeTypeTest.php tests/Unit/BusinessDayTest.php`
Expected: FAIL con `Class "App\Enums\SurchargeType" not found` y `Class "App\Support\BusinessDay" not found`.

- [ ] **Step 3: Escribe `config/aroma.php`**

```php
<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Huso horario del negocio
    |--------------------------------------------------------------------------
    |
    | Las marcas de tiempo se guardan en UTC (config/app.php). Este valor solo
    | decide donde empieza y termina un "dia" para el usuario: Colombia es
    | UTC-5, asi que una venta de las 8 p.m. queda guardada con la fecha del
    | dia siguiente. Filtrar por fecha sin esta conversion mostraria el dia
    | equivocado durante 5 de cada 24 horas.
    |
    */

    'timezone' => env('APP_BUSINESS_TIMEZONE', 'America/Bogota'),
];
```

- [ ] **Step 4: Escribe `app/Enums/SurchargeType.php`**

```php
<?php

namespace App\Enums;

enum SurchargeType: string
{
    case Percent = 'porcentual';
    case Fixed = 'fijo';

    public function label(): string
    {
        return match ($this) {
            self::Percent => 'Porcentual',
            self::Fixed => 'Fijo',
        };
    }

    /**
     * Recargo en pesos sobre el monto pagado con este medio.
     *
     * El calculo vive aqui y no en el modelo para que exista en un solo lugar:
     * lo usan RegisterSale al congelar el pago y el dialogo de cobro al
     * previsualizarlo, y los dos tienen que dar exactamente el mismo numero.
     */
    public function on(float $amount, float $value): float
    {
        return round(match ($this) {
            self::Percent => $amount * $value / 100,
            self::Fixed => $value,
        }, 2);
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $t): array => ['value' => $t->value, 'label' => $t->label()],
            self::cases(),
        );
    }
}
```

- [ ] **Step 5: Escribe `app/Support/BusinessDay.php`**

```php
<?php

namespace App\Support;

use Carbon\CarbonImmutable;

class BusinessDay
{
    /**
     * Convierte un par de fechas Y-m-d de un formulario de filtros en los
     * instantes UTC que delimitan esos dias en el huso del negocio.
     *
     * No cambiamos el huso de la aplicacion: hacerlo reinterpretaria el
     * significado de todas las filas ya guardadas sin tocarlas.
     *
     * @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable}
     */
    public static function range(?string $from, ?string $to): array
    {
        $tz = config('aroma.timezone');

        return [
            self::parse($from, $tz)?->startOfDay()->utc(),
            self::parse($to, $tz)?->endOfDay()->utc(),
        ];
    }

    /**
     * La fecha de hoy en el huso del negocio, en formato Y-m-d.
     *
     * La envia el servidor en vez de dejar que el navegador la calcule: el
     * boton "Hoy" tiene que marcar el mismo dia que consulta el backend,
     * aunque el equipo este configurado en otro huso.
     */
    public static function today(): string
    {
        return CarbonImmutable::now(config('aroma.timezone'))->toDateString();
    }

    private static function parse(?string $date, string $tz): ?CarbonImmutable
    {
        if ($date === null || trim($date) === '') {
            return null;
        }

        return CarbonImmutable::parse(trim($date), $tz);
    }
}
```

- [ ] **Step 6: Corre las pruebas y confirma que pasan**

Run: `php artisan test tests/Unit/SurchargeTypeTest.php tests/Unit/BusinessDayTest.php`
Expected: PASS.

- [ ] **Step 7: Corre la suite completa**

Run: `php artisan test`
Expected: todo verde. Ninguna prueba existente toca estos archivos.

- [ ] **Step 8: Commit**

```bash
./vendor/bin/pint --dirty
git add config/aroma.php app/Enums/SurchargeType.php app/Support/BusinessDay.php tests/Unit/SurchargeTypeTest.php tests/Unit/BusinessDayTest.php
git commit -m "feat: add SurchargeType enum and BusinessDay timezone helper"
```

---

### Task 2: Esquema — tablas, columnas, siembra y respaldo histórico

Cuatro migraciones en orden, los dos modelos nuevos, las relaciones sobre `Sale` y `Shift`, y las factories. El respaldo va en su propia migración, solo de datos e **idempotente**, para poder ejecutarlo desde una prueba sin tocar el esquema.

**Files:**
- Create: `database/migrations/2026_07_27_120100_create_payment_methods_table.php`
- Create: `database/migrations/2026_07_27_120200_create_sale_payments_table.php`
- Create: `database/migrations/2026_07_27_120300_add_payment_columns_to_sales_and_shifts_tables.php`
- Create: `database/migrations/2026_07_27_120400_backfill_sales_to_cash_payments.php`
- Create: `app/Models/PaymentMethod.php`
- Create: `app/Models/SalePayment.php`
- Create: `database/factories/PaymentMethodFactory.php`
- Create: `database/factories/SalePaymentFactory.php`
- Modify: `app/Models/Sale.php`
- Modify: `app/Models/Shift.php`
- Modify: `database/factories/SaleFactory.php`
- Test: `tests/Feature/PaymentMethodModelTest.php`
- Test: `tests/Feature/PaymentBackfillTest.php`

**Interfaces:**
- Consumes: `App\Enums\SurchargeType` (Task 1), para los casts.
- Produces: `PaymentMethod` con `scopeActive()`, `scopeInPosOrder()`, `payments(): HasMany`, `surchargeOn(float $amount): float`.
- Produces: `SalePayment` con `sale()`, `paymentMethod()`.
- Produces: `Sale::payments(): HasMany`, columnas `subtotal` y `surcharge_total`.
- Produces: `Shift` columna `cash_total`.
- Produces: los tres medios sembrados — `Efectivo` (`sort_order` 1, `counts_as_cash`), `Transferencia` (2), `Datáfono` (3, `collects_reference` + `reference_required`, porcentual 3.00).

- [ ] **Step 1: Escribe la prueba de modelo que falla**

`tests/Feature/PaymentMethodModelTest.php`:

```php
<?php

use App\Enums\SurchargeType;
use App\Models\PaymentMethod;

it('seeds the three base payment methods with their flags', function () {
    $methods = PaymentMethod::query()->inPosOrder()->get();

    expect($methods->pluck('name')->all())->toBe(['Efectivo', 'Transferencia', 'Datáfono']);

    $cash = $methods->firstWhere('name', 'Efectivo');
    expect($cash->counts_as_cash)->toBeTrue()
        ->and($cash->collects_reference)->toBeFalse()
        ->and($cash->surcharge_type)->toBeNull();

    $card = $methods->firstWhere('name', 'Datáfono');
    expect($card->counts_as_cash)->toBeFalse()
        ->and($card->collects_reference)->toBeTrue()
        ->and($card->reference_required)->toBeTrue()
        ->and($card->surcharge_type)->toBe(SurchargeType::Percent)
        ->and((float) $card->surcharge_value)->toBe(3.00);
});

it('computes no surcharge when the method has no type', function () {
    expect(PaymentMethod::factory()->create()->surchargeOn(50000))->toBe(0.0);
});

it('computes a percentage surcharge on the amount paid with the method', function () {
    expect(PaymentMethod::factory()->percent(3)->create()->surchargeOn(25000))->toBe(750.0);
});

it('computes a fixed surcharge on the amount paid with the method', function () {
    expect(PaymentMethod::factory()->fixed(2000)->create()->surchargeOn(25000))->toBe(2000.0);
});

it('lists only active methods in POS order, breaking ties by name', function () {
    PaymentMethod::factory()->create(['name' => 'Zelle', 'sort_order' => 9]);
    PaymentMethod::factory()->create(['name' => 'Bono', 'sort_order' => 9]);
    PaymentMethod::factory()->create(['name' => 'Cheque', 'sort_order' => 9, 'is_active' => false]);

    expect(PaymentMethod::query()->active()->inPosOrder()->pluck('name')->all())
        ->toBe(['Efectivo', 'Transferencia', 'Datáfono', 'Bono', 'Zelle']);
});
```

- [ ] **Step 2: Escribe la prueba de respaldo que falla**

El respaldo se prueba invocando la migración directamente: `require` de un archivo de migración devuelve la instancia de la clase anónima, así que `up()` se puede llamar a mano. Por eso la migración de datos vive separada de las de esquema y es idempotente — correrla dos veces no puede duplicar pagos.

`tests/Feature/PaymentBackfillTest.php`:

```php
<?php

use App\Models\Branch;
use App\Models\PaymentMethod;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** La migracion de datos, invocable a mano para probar el respaldo. */
function backfillMigration(): object
{
    return require database_path('migrations/2026_07_27_120400_backfill_sales_to_cash_payments.php');
}

/**
 * Una venta como las que existian antes de Fase 4. SaleFactory no crea pagos,
 * asi que basta con devolver subtotal a cero para reproducir el estado que
 * dejo la migracion de columnas sobre las filas viejas.
 */
function legacySale(Shift $shift, float $total): Sale
{
    $sale = Sale::factory()->create([
        'shift_id' => $shift->id,
        'user_id' => $shift->user_id,
        'branch_id' => $shift->branch_id,
        'total' => $total,
    ]);
    DB::table('sales')->where('id', $sale->id)->update(['subtotal' => 0, 'surcharge_total' => 0]);

    return $sale->fresh();
}

it('gives every legacy sale a single cash payment and copies total into subtotal', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['branch_id' => $branch->id]);
    $shift = Shift::factory()->create(['user_id' => $user->id, 'branch_id' => $branch->id]);
    $sale = legacySale($shift, 3070);

    backfillMigration()->up();

    $payments = SalePayment::where('sale_id', $sale->id)->get();

    expect($payments)->toHaveCount(1)
        ->and($payments[0]->payment_method_id)->toBe(PaymentMethod::where('name', 'Efectivo')->value('id'))
        ->and((float) $payments[0]->amount)->toBe(3070.00)
        ->and((float) $payments[0]->surcharge_amount)->toBe(0.00)
        ->and((float) $sale->fresh()->subtotal)->toBe(3070.00);
});

it('does not duplicate payments when run twice', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['branch_id' => $branch->id]);
    $shift = Shift::factory()->create(['user_id' => $user->id, 'branch_id' => $branch->id]);
    $sale = legacySale($shift, 1000);

    backfillMigration()->up();
    backfillMigration()->up();

    expect(SalePayment::where('sale_id', $sale->id)->count())->toBe(1);
});

it('sets cash_total on closed shifts and leaves open ones alone', function () {
    $branch = Branch::factory()->create();

    $closed = Shift::factory()->create([
        'user_id' => User::factory()->create(['branch_id' => $branch->id])->id,
        'branch_id' => $branch->id,
        'closed_at' => now(), 'sales_total' => 4500, 'sales_count' => 2,
    ]);
    $open = Shift::factory()->create([
        'user_id' => User::factory()->create(['branch_id' => $branch->id])->id,
        'branch_id' => $branch->id, 'closed_at' => null,
    ]);
    DB::table('shifts')->whereIn('id', [$closed->id, $open->id])->update(['cash_total' => null]);

    backfillMigration()->up();

    expect((float) $closed->fresh()->cash_total)->toBe(4500.00)
        ->and($open->fresh()->cash_total)->toBeNull();
});
```

- [ ] **Step 3: Corre las pruebas y confirma que fallan**

Run: `php artisan test tests/Feature/PaymentMethodModelTest.php tests/Feature/PaymentBackfillTest.php`
Expected: FAIL con `Class "App\Models\PaymentMethod" not found`.

- [ ] **Step 4: Migración del catálogo con su siembra**

`database/migrations/2026_07_27_120100_create_payment_methods_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Esta tabla no lleva deleted_at a proposito. Un soft delete junto al
        // indice unico de `name` haria imposible volver a crear un medio con
        // el nombre de uno borrado: la validacion pasaria y el insert chocaria
        // contra una fila invisible. Como PaymentMethodController bloquea el
        // borrado en cuanto el medio tiene pagos, un borrado fisico solo puede
        // alcanzar una fila que nunca se uso, y ahi no hay historia que
        // preservar.
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->boolean('counts_as_cash')->default(false);
            $table->boolean('collects_reference')->default(false);
            $table->boolean('reference_required')->default(false);
            $table->string('surcharge_type')->nullable();
            $table->decimal('surcharge_value', 12, 2)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Los tres medios base. Valores literales y no App\Enums\SurchargeType:
        // una migracion describe la historia de la base y no puede cambiar de
        // significado porque el codigo se refactorice manana.
        $now = now();
        $method = fn (array $attributes): array => array_merge([
            'is_active' => true,
            'counts_as_cash' => false,
            'collects_reference' => false,
            'reference_required' => false,
            'surcharge_type' => null,
            'surcharge_value' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ], $attributes);

        DB::table('payment_methods')->insert([
            $method(['name' => 'Efectivo', 'sort_order' => 1, 'counts_as_cash' => true]),
            $method(['name' => 'Transferencia', 'sort_order' => 2]),
            $method([
                'name' => 'Datáfono',
                'sort_order' => 3,
                'collects_reference' => true,
                'reference_required' => true,
                'surcharge_type' => 'porcentual',
                'surcharge_value' => 3.00,
            ]),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_methods');
    }
};
```

- [ ] **Step 5: Migración de las líneas de pago**

`database/migrations/2026_07_27_120200_create_sale_payments_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();

            // restrictOnDelete y no cascade: perder como se pago una venta
            // porque alguien borro un medio seria destruir historia. El
            // controlador ademas bloquea el borrado antes de llegar aqui;
            // esto es la red de seguridad de la base.
            $table->foreignId('payment_method_id')->constrained()->restrictOnDelete();

            $table->decimal('amount', 12, 2);

            // Recargo congelado: tipo, valor vigente al vender y el resultado
            // en pesos. Mismo patron con el que sale_items congela
            // price_per_oz — subir la tasa manana no puede reescribir lo que
            // un cliente pago hoy.
            $table->string('surcharge_type')->nullable();
            $table->decimal('surcharge_value', 12, 2)->nullable();
            $table->decimal('surcharge_amount', 12, 2)->default(0);

            $table->string('reference', 50)->nullable();
            $table->timestamps();

            // Sin unique(sale_id, payment_method_id): dos tarjetas distintas en
            // una misma venta son dos filas del mismo medio con recibos
            // distintos.
            $table->index('sale_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_payments');
    }
};
```

- [ ] **Step 6: Migración de columnas**

`database/migrations/2026_07_27_120300_add_payment_columns_to_sales_and_shifts_tables.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            // default(0) porque la tabla ya tiene filas y la columna no admite
            // nulos: las ventas existentes quedan en cero y la migracion de
            // respaldo (120400) les copia el total. RegisterSale siempre
            // escribe subtotal explicitamente.
            $table->decimal('subtotal', 12, 2)->default(0)->after('branch_id');
            $table->decimal('surcharge_total', 12, 2)->default(0)->after('subtotal');
        });

        Schema::table('shifts', function (Blueprint $table) {
            // Nullable: un turno abierto todavia no tiene efectivo esperado.
            $table->decimal('cash_total', 12, 2)->nullable()->after('sales_total');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn(['subtotal', 'surcharge_total']);
        });

        Schema::table('shifts', function (Blueprint $table) {
            $table->dropColumn('cash_total');
        });
    }
};
```

- [ ] **Step 7: Migración de respaldo, idempotente**

`database/migrations/2026_07_27_120400_backfill_sales_to_cash_payments.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Todo lo vendido hasta Fase 4 se cobro en efectivo, asi que la conversion
     * es exacta y no una aproximacion.
     *
     * Es idempotente a proposito: solo toca ventas sin pagos y turnos sin
     * cash_total. Eso permite invocarla desde una prueba y la deja segura si
     * llega a correrse dos veces.
     */
    public function up(): void
    {
        $cashId = DB::table('payment_methods')->where('name', 'Efectivo')->value('id');

        if ($cashId === null) {
            return;
        }

        DB::table('sales')->where('subtotal', 0)->update(['subtotal' => DB::raw('total')]);

        $now = now();
        DB::table('sales')
            ->whereNotExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('sale_payments')
                ->whereColumn('sale_payments.sale_id', 'sales.id'))
            // chunkById y no chunk: el insert de cada tanda cambia la condicion
            // del where, y paginar por offset se saltaria filas.
            ->chunkById(500, function ($sales) use ($cashId, $now): void {
                DB::table('sale_payments')->insert($sales->map(fn ($sale): array => [
                    'sale_id' => $sale->id,
                    'payment_method_id' => $cashId,
                    'amount' => $sale->total,
                    'surcharge_type' => null,
                    'surcharge_value' => null,
                    'surcharge_amount' => 0,
                    'reference' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all());
            });

        DB::table('shifts')
            ->whereNotNull('closed_at')
            ->whereNull('cash_total')
            ->update(['cash_total' => DB::raw('COALESCE(sales_total, 0)')]);
    }

    /**
     * Sin reverso: deshacer esto borraria pagos reales. Las migraciones de
     * esquema que la preceden ya eliminan las tablas al revertirse.
     */
    public function down(): void {}
};
```

- [ ] **Step 8: Modelo `PaymentMethod`**

`app/Models/PaymentMethod.php`:

```php
<?php

namespace App\Models;

use App\Enums\SurchargeType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'is_active', 'counts_as_cash', 'collects_reference', 'reference_required', 'surcharge_type', 'surcharge_value', 'sort_order'])]
class PaymentMethod extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'counts_as_cash' => 'boolean',
            'collects_reference' => 'boolean',
            'reference_required' => 'boolean',
            'surcharge_type' => SurchargeType::class,
            'surcharge_value' => 'decimal:2',
            'sort_order' => 'integer',
        ];
    }

    /** @param  Builder<PaymentMethod>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * El orden en que el POS los lista y con el que decide cual precargar.
     * El desempate por nombre existe para que dos medios con el mismo
     * sort_order no dejen la precarga a merced del orden que devuelva la base.
     *
     * @param  Builder<PaymentMethod>  $query
     */
    public function scopeInPosOrder(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('name');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class);
    }

    /** Recargo en pesos que este medio agrega al monto pagado con el. */
    public function surchargeOn(float $amount): float
    {
        return $this->surcharge_type?->on($amount, (float) $this->surcharge_value) ?? 0.0;
    }
}
```

- [ ] **Step 9: Modelo `SalePayment`**

`app/Models/SalePayment.php`:

```php
<?php

namespace App\Models;

use App\Enums\SurchargeType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// sale_id queda fuera: los pagos se crean siempre via $sale->payments(),
// igual que sale_items, para que no se pueda colgar un pago de otra venta
// desde un formulario.
#[Fillable(['payment_method_id', 'amount', 'surcharge_type', 'surcharge_value', 'surcharge_amount', 'reference'])]
class SalePayment extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'surcharge_type' => SurchargeType::class,
            'surcharge_value' => 'decimal:2',
            'surcharge_amount' => 'decimal:2',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }
}
```

- [ ] **Step 10: Actualiza `Sale` y `Shift`**

En `app/Models/Sale.php`: cambia el atributo `#[Fillable]`, los casts, y agrega la relación (`HasMany` ya está importado).

```php
#[Fillable(['shift_id', 'user_id', 'branch_id', 'subtotal', 'surcharge_total', 'total'])]
```

```php
    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'surcharge_total' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }
```

```php
    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class);
    }
```

En `app/Models/Shift.php`: agrega `'cash_total'` al `#[Fillable]` (después de `'sales_count'`) y `'cash_total' => 'decimal:2'` a los casts.

- [ ] **Step 11: Factories**

`database/factories/PaymentMethodFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Enums\SurchargeType;
use App\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PaymentMethod> */
class PaymentMethodFactory extends Factory
{
    protected $model = PaymentMethod::class;

    public function definition(): array
    {
        return [
            'name' => ucfirst(fake()->unique()->words(2, true)),
            'is_active' => true,
            'counts_as_cash' => false,
            'collects_reference' => false,
            'reference_required' => false,
            'surcharge_type' => null,
            'surcharge_value' => null,
            'sort_order' => 0,
        ];
    }

    public function cash(): static
    {
        return $this->state(fn (): array => ['counts_as_cash' => true]);
    }

    public function percent(float $value): static
    {
        return $this->state(fn (): array => [
            'surcharge_type' => SurchargeType::Percent,
            'surcharge_value' => $value,
        ]);
    }

    public function fixed(float $value): static
    {
        return $this->state(fn (): array => [
            'surcharge_type' => SurchargeType::Fixed,
            'surcharge_value' => $value,
        ]);
    }

    public function withReference(bool $required = true): static
    {
        return $this->state(fn (): array => [
            'collects_reference' => true,
            'reference_required' => $required,
        ]);
    }
}
```

`database/factories/SalePaymentFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\PaymentMethod;
use App\Models\Sale;
use App\Models\SalePayment;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SalePayment> */
class SalePaymentFactory extends Factory
{
    protected $model = SalePayment::class;

    public function definition(): array
    {
        return [
            'sale_id' => Sale::factory(),
            'payment_method_id' => PaymentMethod::factory(),
            'amount' => fake()->randomFloat(2, 1000, 20000),
            'surcharge_type' => null,
            'surcharge_value' => null,
            'surcharge_amount' => 0,
            'reference' => null,
        ];
    }
}
```

En `database/factories/SaleFactory.php`, reemplaza `definition()` para que una venta de fixture sea internamente coherente:

```php
    public function definition(): array
    {
        $subtotal = fake()->randomFloat(2, 1000, 20000);

        return [
            'shift_id' => Shift::factory(),
            'user_id' => User::factory(),
            'branch_id' => Branch::factory(),
            'subtotal' => $subtotal,
            'surcharge_total' => 0,
            'total' => $subtotal,
        ];
    }
```

- [ ] **Step 12: Corre las pruebas de esta tarea**

Run: `php artisan test tests/Feature/PaymentMethodModelTest.php tests/Feature/PaymentBackfillTest.php`
Expected: PASS.

- [ ] **Step 13: Corre la suite completa**

Run: `php artisan test`
Expected: verde. Si `SaleModelTest` falla por el nuevo `definition()`, revisa qué afirma antes de tocarlo: el factory ahora garantiza `total = subtotal`, y esa es la invariante correcta.

- [ ] **Step 14: Commit**

```bash
./vendor/bin/pint --dirty
git add database/migrations app/Models database/factories tests/Feature/PaymentMethodModelTest.php tests/Feature/PaymentBackfillTest.php
git commit -m "feat: add payment_methods and sale_payments schema with historical backfill"
```

---

### Task 3: CRUD de medios de pago — política, validación, controlador y rutas

Espejo de Categorías, con dos reglas propias: `reference_required` no puede quedar marcado sin `collects_reference`, y un medio con pagos no se puede eliminar.

**Files:**
- Create: `app/Policies/PaymentMethodPolicy.php`
- Create: `app/Http/Requests/StorePaymentMethodRequest.php`
- Create: `app/Http/Requests/UpdatePaymentMethodRequest.php`
- Create: `app/Http/Controllers/PaymentMethodController.php`
- Modify: `routes/web.php`
- Modify: `app/Http/Middleware/HandleInertiaRequests.php`
- Modify: `resources/js/Components/AppSidebar.jsx`
- Test: `tests/Feature/PaymentMethodControllerTest.php`

**Interfaces:**
- Consumes: `PaymentMethod`, `SalePayment` (Task 2); `SurchargeType` (Task 1).
- Produces: rutas nombradas `payment-methods.{index,create,store,edit,update,destroy}` sobre `/medios-de-pago`, parámetro `{paymentMethod}`.
- Produces: prop compartida `auth.user.can.managePaymentMethods`.
- Produces: las páginas Inertia `PaymentMethods/Index`, `PaymentMethods/Create`, `PaymentMethods/Edit` (las escribe Task 4).

- [ ] **Step 1: Escribe la prueba que falla**

`tests/Feature/PaymentMethodControllerTest.php`:

```php
<?php

use App\Enums\Role;
use App\Models\PaymentMethod;
use App\Models\SalePayment;
use App\Models\User;

// Pest expone las funciones de todos los archivos de prueba en el mismo
// espacio global, asi que el nombre lleva prefijo: `manager()` a secas se
// choca con el primer archivo futuro que quiera el mismo helper.
function paymentManager(): User
{
    return User::factory()->create(['role' => Role::Admin]);
}

it('lists payment methods for a manager', function () {
    $this->actingAs(paymentManager())->get(route('payment-methods.index'))->assertOk();
});

it('forbids a vendedor', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Vendedor]))
        ->get(route('payment-methods.index'))->assertForbidden();
});

it('creates a payment method', function () {
    $this->actingAs(paymentManager())->post(route('payment-methods.store'), [
        'name' => 'Nequi', 'sort_order' => 4, 'is_active' => true,
        'counts_as_cash' => false, 'collects_reference' => true, 'reference_required' => false,
        'surcharge_type' => null, 'surcharge_value' => null,
    ])->assertRedirect(route('payment-methods.index'));

    $method = PaymentMethod::where('name', 'Nequi')->first();
    expect($method->collects_reference)->toBeTrue()
        ->and($method->reference_required)->toBeFalse();
});

it('rejects a duplicate name', function () {
    $this->actingAs(paymentManager())->post(route('payment-methods.store'), [
        'name' => 'Efectivo', 'sort_order' => 5, 'is_active' => true,
        'counts_as_cash' => false, 'collects_reference' => false, 'reference_required' => false,
    ])->assertSessionHasErrors('name');
});

it('rejects requiring a reference the method never collects', function () {
    $this->actingAs(paymentManager())->post(route('payment-methods.store'), [
        'name' => 'Bono', 'sort_order' => 5, 'is_active' => true,
        'counts_as_cash' => false, 'collects_reference' => false, 'reference_required' => true,
    ])->assertSessionHasErrors('reference_required');

    expect(PaymentMethod::where('name', 'Bono')->exists())->toBeFalse();
});

it('requires a value when a surcharge type is chosen', function () {
    $this->actingAs(paymentManager())->post(route('payment-methods.store'), [
        'name' => 'Bono', 'sort_order' => 5, 'is_active' => true,
        'counts_as_cash' => false, 'collects_reference' => false, 'reference_required' => false,
        'surcharge_type' => 'porcentual', 'surcharge_value' => null,
    ])->assertSessionHasErrors('surcharge_value');
});

it('caps a percentage surcharge at 100', function () {
    $this->actingAs(paymentManager())->post(route('payment-methods.store'), [
        'name' => 'Bono', 'sort_order' => 5, 'is_active' => true,
        'counts_as_cash' => false, 'collects_reference' => false, 'reference_required' => false,
        'surcharge_type' => 'porcentual', 'surcharge_value' => 101,
    ])->assertSessionHasErrors('surcharge_value');
});

it('accepts a fixed surcharge above 100', function () {
    $this->actingAs(paymentManager())->post(route('payment-methods.store'), [
        'name' => 'Bono', 'sort_order' => 5, 'is_active' => true,
        'counts_as_cash' => false, 'collects_reference' => false, 'reference_required' => false,
        'surcharge_type' => 'fijo', 'surcharge_value' => 2000,
    ])->assertRedirect(route('payment-methods.index'));

    expect((float) PaymentMethod::where('name', 'Bono')->value('surcharge_value'))->toBe(2000.00);
});

it('updates a payment method and lets it keep its own name', function () {
    $method = PaymentMethod::factory()->create(['name' => 'Nequi']);

    $this->actingAs(paymentManager())->put(route('payment-methods.update', $method), [
        'name' => 'Nequi', 'sort_order' => 7, 'is_active' => false,
        'counts_as_cash' => false, 'collects_reference' => false, 'reference_required' => false,
    ])->assertRedirect(route('payment-methods.index'));

    expect($method->fresh()->is_active)->toBeFalse()
        ->and($method->fresh()->sort_order)->toBe(7);
});

it('deletes an unused payment method', function () {
    $method = PaymentMethod::factory()->create();

    $this->actingAs(paymentManager())->delete(route('payment-methods.destroy', $method))
        ->assertRedirect(route('payment-methods.index'));

    expect(PaymentMethod::find($method->id))->toBeNull();
});

it('refuses to delete a payment method that already has sales', function () {
    $method = PaymentMethod::factory()->create();
    SalePayment::factory()->create(['payment_method_id' => $method->id]);

    $this->actingAs(paymentManager())->delete(route('payment-methods.destroy', $method));

    expect(PaymentMethod::find($method->id))->not->toBeNull()
        ->and(session('error'))->toContain('Desactívalo');
});
```

- [ ] **Step 2: Corre la prueba y confirma que falla**

Run: `php artisan test tests/Feature/PaymentMethodControllerTest.php`
Expected: FAIL con `Route [payment-methods.index] not defined`.

- [ ] **Step 3: Escribe la política**

`app/Policies/PaymentMethodPolicy.php` — copia exacta de `CategoryPolicy` con el nombre cambiado:

```php
<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

class PaymentMethodPolicy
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

- [ ] **Step 4: Escribe las FormRequests**

`app/Http/Requests/StorePaymentMethodRequest.php`:

```php
<?php

namespace App\Http\Requests;

use App\Enums\SurchargeType;
use App\Models\PaymentMethod;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePaymentMethodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', PaymentMethod::class);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('payment_methods', 'name')],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['boolean'],
            'counts_as_cash' => ['boolean'],
            'collects_reference' => ['boolean'],
            'reference_required' => ['boolean'],
            'surcharge_type' => ['nullable', Rule::enum(SurchargeType::class)],
            'surcharge_value' => [
                Rule::requiredIf(fn (): bool => $this->input('surcharge_type') !== null),
                'nullable', 'numeric', 'decimal:0,2',
                // Un porcentaje mayor a 100 casi siempre es un fijo mal
                // clasificado; un fijo de 2.000 es perfectamente normal.
                $this->input('surcharge_type') === SurchargeType::Percent->value
                    ? 'between:0,100'
                    : 'gte:0',
                'max:9999999999.99',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'name.unique' => 'Ya existe un medio de pago con ese nombre.',
            'surcharge_value.required' => 'Ingresa el valor del recargo.',
            'surcharge_value.between' => 'El porcentaje debe estar entre 0 y 100.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            // Exigir un recibo que el medio nunca pide dejaria una venta
            // imposible de cerrar: el POS no mostraria el campo y el servidor
            // lo rechazaria. Los dos formularios comparten esta regla.
            if ($this->boolean('reference_required') && ! $this->boolean('collects_reference')) {
                $validator->errors()->add(
                    'reference_required',
                    'Para exigir el número de recibo, primero marca que este medio lo pide.',
                );
            }
        });
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_active' => $this->boolean('is_active'),
            'counts_as_cash' => $this->boolean('counts_as_cash'),
            'collects_reference' => $this->boolean('collects_reference'),
            'reference_required' => $this->boolean('reference_required'),
            'surcharge_type' => $this->input('surcharge_type') ?: null,
            'surcharge_value' => $this->input('surcharge_type') ? $this->input('surcharge_value') : null,
        ]);
    }
}
```

`app/Http/Requests/UpdatePaymentMethodRequest.php` — extiende la de creación y solo cambia lo que difiere. Esto evita repetir treinta líneas de reglas idénticas y garantiza que las dos pantallas validen igual:

```php
<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class UpdatePaymentMethodRequest extends StorePaymentMethodRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('paymentMethod'));
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'name' => [
                'required', 'string', 'max:255',
                Rule::unique('payment_methods', 'name')->ignore($this->route('paymentMethod')),
            ],
        ];
    }
}
```

- [ ] **Step 5: Escribe el controlador**

`app/Http/Controllers/PaymentMethodController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Enums\SurchargeType;
use App\Http\Requests\StorePaymentMethodRequest;
use App\Http\Requests\UpdatePaymentMethodRequest;
use App\Models\PaymentMethod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PaymentMethodController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', PaymentMethod::class);

        $methods = PaymentMethod::query()
            ->withCount('payments')
            ->inPosOrder()
            ->get()
            ->map(fn (PaymentMethod $m): array => [
                ...self::toArray($m),
                'payments_count' => $m->payments_count,
            ]);

        return Inertia::render('PaymentMethods/Index', [
            'methods' => $methods,
            'can' => ['create' => $request->user()->can('create', PaymentMethod::class)],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', PaymentMethod::class);

        return Inertia::render('PaymentMethods/Create', [
            'surchargeTypes' => SurchargeType::options(),
        ]);
    }

    public function store(StorePaymentMethodRequest $request): RedirectResponse
    {
        PaymentMethod::create($request->validated());

        return to_route('payment-methods.index')->with('success', 'Medio de pago creado.');
    }

    public function edit(PaymentMethod $paymentMethod): Response
    {
        $this->authorize('update', $paymentMethod);

        return Inertia::render('PaymentMethods/Edit', [
            'method' => self::toArray($paymentMethod),
            'surchargeTypes' => SurchargeType::options(),
        ]);
    }

    public function update(UpdatePaymentMethodRequest $request, PaymentMethod $paymentMethod): RedirectResponse
    {
        $paymentMethod->update($request->validated());

        return to_route('payment-methods.index')->with('success', 'Medio de pago actualizado.');
    }

    public function destroy(PaymentMethod $paymentMethod): RedirectResponse
    {
        $this->authorize('delete', $paymentMethod);

        // Sin soft deletes en esta tabla, borrar un medio con pagos romperia
        // la clave foranea de sale_payments. Se bloquea aqui para dar un
        // mensaje util en vez de una QueryException.
        if ($paymentMethod->payments()->exists()) {
            return back()->with('error', 'No puedes eliminar un medio de pago que ya tiene ventas registradas. Desactívalo para dejar de usarlo.');
        }

        $paymentMethod->delete();

        return to_route('payment-methods.index')->with('success', 'Medio de pago eliminado.');
    }

    /** @return array<string, mixed> */
    private static function toArray(PaymentMethod $method): array
    {
        return [
            'id' => $method->id,
            'name' => $method->name,
            'is_active' => $method->is_active,
            'counts_as_cash' => $method->counts_as_cash,
            'collects_reference' => $method->collects_reference,
            'reference_required' => $method->reference_required,
            'surcharge_type' => $method->surcharge_type?->value,
            'surcharge_value' => $method->surcharge_value === null ? null : (float) $method->surcharge_value,
            'sort_order' => $method->sort_order,
        ];
    }
}
```

- [ ] **Step 6: Ruta, prop compartida y enlace del menú**

En `routes/web.php`, agrega el `use App\Http\Controllers\PaymentMethodController;` en orden alfabético y la ruta justo después del `Route::resource` de categorías:

```php
    Route::resource('medios-de-pago', PaymentMethodController::class)
        ->parameters(['medios-de-pago' => 'paymentMethod'])
        ->names('payment-methods')
        ->except(['show']);
```

En `app/Http/Middleware/HandleInertiaRequests.php`, agrega `use App\Models\PaymentMethod;` y la capacidad dentro de `'can' => [...]`, junto a `manageCategories`:

```php
                        'managePaymentMethods' => $user->can('viewAny', PaymentMethod::class),
```

En `resources/js/Components/AppSidebar.jsx`, agrega `CreditCard` al import de `lucide-react` (orden alfabético) y el enlace en el grupo **Administración**, después de Sucursales:

```jsx
                            {can.managePaymentMethods && (
                                <NavLink href={route('payment-methods.index')} icon={CreditCard} label="Medios de pago" active={isActive('/medios-de-pago')} />
                            )}
```

Y agrega `can.managePaymentMethods` a la condición que muestra el grupo:

```jsx
                {(can.viewUsers || can.viewBranches || can.managePaymentMethods || can.viewSettings) && (
```

- [ ] **Step 7: Corre la prueba y confirma que pasa**

Run: `php artisan test tests/Feature/PaymentMethodControllerTest.php`
Expected: PASS. Las páginas Inertia todavía no existen, pero `withoutVite()` en `tests/Pest.php` permite renderizar sin build; el componente se resuelve por nombre en el cliente, no en el servidor.

- [ ] **Step 8: Corre la suite completa**

Run: `php artisan test`
Expected: verde. `SharedPropsTest` puede necesitar la clave nueva en su aserción — agrégala.

- [ ] **Step 9: Commit**

```bash
./vendor/bin/pint --dirty
git add app/Policies app/Http/Requests app/Http/Controllers/PaymentMethodController.php app/Http/Middleware routes/web.php resources/js/Components/AppSidebar.jsx tests/Feature/PaymentMethodControllerTest.php tests/Feature/SharedPropsTest.php
git commit -m "feat: add payment method CRUD with delete guard and reference rules"
```

---

### Task 4: CRUD de medios de pago — pantallas

Tres páginas y un formulario compartido, calcados de Categorías. Lo único nuevo son las dependencias entre casillas: "obligatorio" se apaga solo cuando se apaga "pide recibo", y el bloque de recargo aparece al marcar la casilla.

**Files:**
- Create: `resources/js/Components/PaymentMethodForm.jsx`
- Create: `resources/js/Pages/PaymentMethods/Index.jsx`
- Create: `resources/js/Pages/PaymentMethods/Create.jsx`
- Create: `resources/js/Pages/PaymentMethods/Edit.jsx`

**Interfaces:**
- Consumes: props `methods`, `can` (Index); `surchargeTypes` (Create/Edit); `method` (Edit) — ver `PaymentMethodController::toArray()` en Task 3.
- Produces: `PaymentMethodForm({ form, surchargeTypes, onSubmit, submitLabel, footer })`.

- [ ] **Step 1: Escribe `PaymentMethodForm.jsx`**

`resources/js/Components/PaymentMethodForm.jsx`:

```jsx
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Switch } from '@/Components/ui/switch';

function Field({ id, label, error, hint, children }) {
    return (
        <div className="space-y-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && <span className="block text-xs text-muted-foreground">{hint}</span>}
            {error && <p role="alert" className="text-sm text-danger">{error}</p>}
        </div>
    );
}

function Toggle({ id, label, checked, disabled = false, hint, onChange }) {
    return (
        <div className="space-y-1">
            <div className="flex items-center gap-3">
                <Switch id={id} checked={checked} disabled={disabled} onCheckedChange={onChange} />
                <Label htmlFor={id} className={`font-normal ${disabled ? 'text-muted-foreground' : ''}`}>{label}</Label>
            </div>
            {hint && <p className="pl-11 text-xs text-muted-foreground">{hint}</p>}
        </div>
    );
}

export default function PaymentMethodForm({ form, surchargeTypes, onSubmit, submitLabel, footer = null }) {
    const { data, setData, processing, errors } = form;

    // "Genera recargo" no es un campo propio: se deriva del tipo. Un booleano
    // aparte podria quedar en desacuerdo con el tipo guardado, y asi es
    // imposible que pase.
    const hasSurcharge = Boolean(data.surcharge_type);
    const isPercent = data.surcharge_type === 'porcentual';

    const setCollectsReference = (checked) => {
        // Apagar "pide recibo" tiene que apagar tambien "es obligatorio": si no,
        // queda marcada una exigencia sin control visible en pantalla, y el
        // servidor la rechaza sin que el usuario sepa por que.
        setData((current) => ({
            ...current,
            collects_reference: checked,
            reference_required: checked ? current.reference_required : false,
        }));
    };

    const setHasSurcharge = (checked) => {
        setData((current) => ({
            ...current,
            surcharge_type: checked ? (current.surcharge_type || 'porcentual') : null,
            surcharge_value: checked ? current.surcharge_value : '',
        }));
    };

    return (
        <form onSubmit={onSubmit} className="space-y-6">
            <Field id="name" label="Nombre del medio de pago" error={errors.name}>
                <Input id="name" value={data.name} required autoFocus aria-invalid={Boolean(errors.name)} onChange={(e) => setData('name', e.target.value)} />
            </Field>

            <Field id="sort_order" label="Orden" error={errors.sort_order} hint="Define el orden en que aparecen en el cobro. El primero se precarga.">
                <Input id="sort_order" type="number" step="1" min="0" inputMode="numeric" value={data.sort_order} required aria-invalid={Boolean(errors.sort_order)} onChange={(e) => setData('sort_order', e.target.value)} />
            </Field>

            <div className="space-y-4">
                <Toggle id="is_active" label="Medio activo" checked={data.is_active} onChange={(v) => setData('is_active', v)} hint="Solo los medios activos aparecen al cobrar una venta." />
                <Toggle id="counts_as_cash" label="Cuenta como efectivo en caja" checked={data.counts_as_cash} onChange={(v) => setData('counts_as_cash', v)} hint="Su dinero entra al efectivo que se espera contar al cerrar el turno." />
                <Toggle id="collects_reference" label="Pide número de recibo" checked={data.collects_reference} onChange={setCollectsReference} />
                <Toggle id="reference_required" label="El número de recibo es obligatorio" checked={data.reference_required} disabled={!data.collects_reference} onChange={(v) => setData('reference_required', v)} />
                {errors.reference_required && <p role="alert" className="text-sm text-danger">{errors.reference_required}</p>}
            </div>

            <div className="space-y-4 rounded-lg border p-4">
                <Toggle id="has_surcharge" label="Genera recargo" checked={hasSurcharge} onChange={setHasSurcharge} hint="El recargo se cobra sobre lo que se pague con este medio, no sobre el total de la venta." />

                {hasSurcharge && (
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field id="surcharge_type" label="Tipo de recargo" error={errors.surcharge_type}>
                            <Select value={data.surcharge_type} onValueChange={(v) => setData('surcharge_type', v)}>
                                <SelectTrigger id="surcharge_type"><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    {surchargeTypes.map((t) => <SelectItem key={t.value} value={t.value}>{t.label}</SelectItem>)}
                                </SelectContent>
                            </Select>
                        </Field>
                        <Field id="surcharge_value" label={isPercent ? 'Porcentaje (%)' : 'Valor fijo'} error={errors.surcharge_value}>
                            <Input
                                id="surcharge_value" type="number" step="0.01" min="0" max={isPercent ? '100' : undefined}
                                inputMode="decimal" value={data.surcharge_value} required
                                aria-invalid={Boolean(errors.surcharge_value)}
                                onChange={(e) => setData('surcharge_value', e.target.value)}
                            />
                        </Field>
                    </div>
                )}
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

- [ ] **Step 2: Escribe `PaymentMethods/Create.jsx`**

```jsx
import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import PaymentMethodForm from '@/Components/PaymentMethodForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Create({ surchargeTypes }) {
    const form = useForm({
        name: '', sort_order: 0, is_active: true, counts_as_cash: false,
        collects_reference: false, reference_required: false,
        surcharge_type: null, surcharge_value: '',
    });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('payment-methods.store'));
    };

    return (
        <AppLayout title="Nuevo medio de pago" breadcrumbs={[{ label: 'Administración' }, { label: 'Medios de pago', href: route('payment-methods.index') }]}>
            <PageHeader title="Nuevo medio de pago" />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <PaymentMethodForm form={form} surchargeTypes={surchargeTypes} onSubmit={submit} submitLabel="Crear medio de pago" footer={<Button asChild variant="ghost"><Link href={route('payment-methods.index')}>Cancelar</Link></Button>} />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
```

- [ ] **Step 3: Escribe `PaymentMethods/Edit.jsx`**

```jsx
import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import PaymentMethodForm from '@/Components/PaymentMethodForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Edit({ method, surchargeTypes }) {
    const form = useForm({
        name: method.name,
        sort_order: method.sort_order,
        is_active: method.is_active,
        counts_as_cash: method.counts_as_cash,
        collects_reference: method.collects_reference,
        reference_required: method.reference_required,
        surcharge_type: method.surcharge_type,
        surcharge_value: method.surcharge_value ?? '',
    });

    const submit = (e) => {
        e.preventDefault();
        form.put(route('payment-methods.update', method.id));
    };

    return (
        <AppLayout title="Editar medio de pago" breadcrumbs={[{ label: 'Administración' }, { label: 'Medios de pago', href: route('payment-methods.index') }]}>
            <PageHeader title="Editar medio de pago" description={method.name} />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <PaymentMethodForm form={form} surchargeTypes={surchargeTypes} onSubmit={submit} submitLabel="Guardar cambios" footer={<Button asChild variant="ghost"><Link href={route('payment-methods.index')}>Cancelar</Link></Button>} />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
```

> **Ojo:** usa `form.put(...)` directamente. No encadenes `form.transform(...).put(...)` — en `@inertiajs/react` `transform()` devuelve `undefined` (fija una ref), a diferencia del adaptador de Vue. Ese encadenamiento fue exactamente el bug de `Supplies/Edit.jsx`.

- [ ] **Step 4: Escribe `PaymentMethods/Index.jsx`**

```jsx
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { CreditCard, MoreHorizontal, Pencil, Plus, Trash2 } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import StatusBadge from '@/Components/StatusBadge';
import ConfirmDialog from '@/Components/ConfirmDialog';
import { Button } from '@/Components/ui/button';
import { Card } from '@/Components/ui/card';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/Components/ui/dropdown-menu';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { formatCurrency } from '@/lib/format';

function surchargeLabel(method) {
    if (!method.surcharge_type) return '—';
    return method.surcharge_type === 'porcentual' ? `${method.surcharge_value} %` : formatCurrency(method.surcharge_value);
}

function referenceLabel(method) {
    if (!method.collects_reference) return '—';
    return method.reference_required ? 'Obligatorio' : 'Opcional';
}

export default function Index({ methods, can }) {
    const [confirming, setConfirming] = useState(null);

    const del = () => {
        router.delete(route('payment-methods.destroy', confirming.id), { preserveScroll: true });
        setConfirming(null);
    };

    return (
        <AppLayout title="Medios de pago" breadcrumbs={[{ label: 'Administración' }]}>
            <PageHeader
                title="Medios de pago"
                description="Cómo puede pagar un cliente. El orden define cuál se precarga al cobrar."
                action={can.create ? <Button asChild><Link href={route('payment-methods.create')}><Plus className="size-4" />Nuevo medio</Link></Button> : null}
            />

            <Card className="rounded-lg">
                {methods.length === 0 ? (
                    <EmptyState icon={CreditCard} title="No hay medios de pago" description="Crea al menos uno para poder cobrar una venta." />
                ) : (
                    <div className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead className="text-right">Orden</TableHead>
                                    <TableHead>Nombre</TableHead>
                                    <TableHead>Estado</TableHead>
                                    <TableHead>Efectivo en caja</TableHead>
                                    <TableHead>Nº de recibo</TableHead>
                                    <TableHead className="text-right">Recargo</TableHead>
                                    <TableHead className="w-12"><span className="sr-only">Acciones</span></TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {methods.map((method) => (
                                    <TableRow key={method.id}>
                                        <TableCell className="text-right tabular-nums text-muted-foreground">{method.sort_order}</TableCell>
                                        <TableCell className="font-medium">{method.name}</TableCell>
                                        <TableCell><StatusBadge isActive={method.is_active} deletedAt={null} /></TableCell>
                                        <TableCell className="text-muted-foreground">{method.counts_as_cash ? 'Sí' : 'No'}</TableCell>
                                        <TableCell className="text-muted-foreground">{referenceLabel(method)}</TableCell>
                                        <TableCell className="text-right tabular-nums">{surchargeLabel(method)}</TableCell>
                                        <TableCell>
                                            <DropdownMenu>
                                                <DropdownMenuTrigger asChild>
                                                    <Button variant="ghost" size="icon" aria-label={`Acciones para ${method.name}`}><MoreHorizontal className="size-4" /></Button>
                                                </DropdownMenuTrigger>
                                                <DropdownMenuContent align="end" className="w-48">
                                                    <DropdownMenuItem asChild>
                                                        <Link href={route('payment-methods.edit', method.id)}><Pencil className="size-4" />Editar</Link>
                                                    </DropdownMenuItem>
                                                    <DropdownMenuSeparator />
                                                    <DropdownMenuItem className="text-danger focus:text-danger" onSelect={() => setConfirming(method)}>
                                                        <Trash2 className="size-4" />Eliminar
                                                    </DropdownMenuItem>
                                                </DropdownMenuContent>
                                            </DropdownMenu>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </Card>

            {confirming && (
                <ConfirmDialog
                    open
                    onOpenChange={() => setConfirming(null)}
                    title="¿Eliminar medio de pago?"
                    description={confirming.payments_count > 0
                        ? `"${confirming.name}" ya tiene ${confirming.payments_count} pagos registrados y no se puede eliminar. Desactívalo para dejar de usarlo.`
                        : `Se borra "${confirming.name}" del registro.`}
                    confirmLabel="Eliminar"
                    variant="danger"
                    onConfirm={del}
                />
            )}
        </AppLayout>
    );
}
```

- [ ] **Step 5: Compila y revisa a mano**

Run: `npm run build`
Expected: build limpio, sin advertencias de import.

Levanta el entorno (`php artisan serve` + `npm run dev`), entra como Admin y verifica:
1. **Administración → Medios de pago** lista Efectivo, Transferencia y Datáfono con el recargo `3 %`.
2. Crear "Nequi" con *pide recibo* marcado: *el número es obligatorio* solo se puede tocar con el anterior encendido, y al apagarlo se apaga solo.
3. Marcar *genera recargo* revela tipo y valor; cambiar a **Fijo** cambia la etiqueta a "Valor fijo" y quita el tope de 100.
4. Editar Datáfono y guardar: **no** debe lanzar `Cannot read properties of undefined`.
5. Intentar eliminar Efectivo después de que exista una venta (o crear un medio nuevo y eliminarlo, que sí debe funcionar).

- [ ] **Step 6: Commit**

```bash
git add resources/js/Components/PaymentMethodForm.jsx resources/js/Pages/PaymentMethods
git commit -m "feat: add payment method CRUD screens"
```

---

### Task 5: `RegisterSale` — pagos, recargos congelados y validación cruzada

El corazón de la fase. `RegisterSale` recibe las líneas de pago, exige que sumen exactamente el subtotal que el servidor calculó, computa el recargo de cada medio con la configuración vigente y lo congela en la fila.

**El reparto de responsabilidades es deliberado:** la *forma* (que el medio exista y esté activo, que el monto sea numérico y positivo) se valida en `StoreSaleRequest`; las *reglas de negocio* (la suma cuadra, el recibo obligatorio está) viven en la acción, que es la única que tiene los precios reales y corre dentro de la transacción.

**Files:**
- Modify: `app/Actions/RegisterSale.php`
- Modify: `app/Http/Requests/StoreSaleRequest.php`
- Modify: `app/Http/Controllers/SaleController.php`
- Modify: `database/seeders/DemoSeeder.php`
- Modify: `tests/Pest.php`
- Modify: `tests/Feature/RegisterSaleTest.php`
- Modify: `tests/Feature/PosSaleTest.php`
- Modify: `tests/Feature/ShiftControllerTest.php`
- Test: `tests/Feature/SalePaymentTest.php`

**Interfaces:**
- Consumes: `PaymentMethod`, `SalePayment`, `Sale::payments()` (Task 2).
- Produces: **firma nueva** `RegisterSale::handle(User $actor, array $lines, array $payments, OunceSource $source = OunceSource::Manual): array{sale: Sale, shortages: array<int, string>}`. Cada elemento de `$payments` es `array{payment_method_id: int, amount: float, reference?: ?string}`.
- Produces: helper global de pruebas `cashPayment(float $amount): array`.
- Produces: `sales.subtotal`, `sales.surcharge_total`, `sales.total = subtotal + surcharge_total`.

> **Cambio incompatible a propósito.** `$payments` es obligatorio y va antes de `$source`. Un valor por defecto dejaría pasar en silencio una venta sin pagos; así, cualquier llamador que no se actualice falla con un `ArgumentCountError` ruidoso. Los llamadores existentes son: `SaleController`, `DemoSeeder` (2 llamadas), `RegisterSaleTest` (7), `ShiftControllerTest` (1). Todos se actualizan en esta tarea.

- [ ] **Step 1: Agrega el helper de pruebas**

En `tests/Pest.php`, dentro de la sección `Functions`, reemplaza la función `something()` de plantilla por:

```php
/**
 * Una unica linea de pago en efectivo, usando el medio que siembra la
 * migracion. La mayoria de las pruebas solo necesita "se pago todo en
 * efectivo"; esto evita repetir la consulta en cada llamada a RegisterSale.
 *
 * @return array<int, array{payment_method_id: int, amount: float}>
 */
function cashPayment(float $amount): array
{
    return [[
        'payment_method_id' => \App\Models\PaymentMethod::where('name', 'Efectivo')->value('id'),
        'amount' => $amount,
    ]];
}
```

- [ ] **Step 2: Escribe la prueba nueva que falla**

`tests/Feature/SalePaymentTest.php`. Reutiliza `saleFixture()` de `RegisterSaleTest.php` — Pest carga las funciones de todos los archivos de prueba, así que está disponible sin importarla.

```php
<?php

use App\Actions\RegisterSale;
use App\Models\PaymentMethod;
use App\Models\Sale;
use App\Models\Setting;
use Illuminate\Validation\ValidationException;

afterEach(function (): void {
    (new ReflectionProperty(Setting::class, 'memo'))->setValue(null, null);
});

/** Una linea de 2 oz del extracto de $20/oz en el envase gratis: subtotal 40. */
function fortyPesoLine(array $f): array
{
    return [['container_id' => $f['free']->id, 'perfume_id' => $f['perfumeD']->id, 'ounces' => 2, 'pheromone_drops' => 0]];
}

it('records a single cash payment and leaves the total equal to the subtotal', function () {
    $f = saleFixture();

    $sale = app(RegisterSale::class)->handle($f['user'], fortyPesoLine($f), cashPayment(40))['sale'];

    expect((float) $sale->subtotal)->toBe(40.00)
        ->and((float) $sale->surcharge_total)->toBe(0.00)
        ->and((float) $sale->total)->toBe(40.00)
        ->and($sale->payments)->toHaveCount(1)
        ->and((float) $sale->payments[0]->amount)->toBe(40.00)
        ->and($sale->payments[0]->surcharge_type)->toBeNull();
});

it('charges a percentage surcharge only on the portion paid with that method', function () {
    $f = saleFixture();
    $cash = PaymentMethod::where('name', 'Efectivo')->value('id');
    $card = PaymentMethod::factory()->percent(3)->create(['name' => 'Datáfono Bancolombia']);

    // 40 de subtotal, dividido 25 en efectivo y 15 con tarjeta al 3%.
    // Recargo = 3% de 15 = 0.45. Total = 40.45.
    $sale = app(RegisterSale::class)->handle($f['user'], fortyPesoLine($f), [
        ['payment_method_id' => $cash, 'amount' => 25],
        ['payment_method_id' => $card->id, 'amount' => 15],
    ])['sale'];

    expect((float) $sale->subtotal)->toBe(40.00)
        ->and((float) $sale->surcharge_total)->toBe(0.45)
        ->and((float) $sale->total)->toBe(40.45);

    $cardPayment = $sale->payments->firstWhere('payment_method_id', $card->id);
    expect((float) $cardPayment->surcharge_amount)->toBe(0.45)
        ->and($cardPayment->surcharge_type->value)->toBe('porcentual')
        ->and((float) $cardPayment->surcharge_value)->toBe(3.00);
});

it('charges a fixed surcharge once per payment line, not once per sale', function () {
    $f = saleFixture();
    $card = PaymentMethod::factory()->fixed(2)->create(['name' => 'Tarjeta']);

    // Dos tarjetas distintas: dos transacciones, dos recargos fijos.
    $sale = app(RegisterSale::class)->handle($f['user'], fortyPesoLine($f), [
        ['payment_method_id' => $card->id, 'amount' => 20],
        ['payment_method_id' => $card->id, 'amount' => 20],
    ])['sale'];

    expect($sale->payments)->toHaveCount(2)
        ->and((float) $sale->surcharge_total)->toBe(4.00)
        ->and((float) $sale->total)->toBe(44.00);
});

it('rejects the whole sale, leaving no trace, when the payments do not add up to the subtotal', function () {
    $f = saleFixture();
    $before = (float) $f['perfumeD']->inventoryItems()->first()?->quantity_oz;

    expect(fn () => app(RegisterSale::class)->handle($f['user'], fortyPesoLine($f), cashPayment(39)))
        ->toThrow(ValidationException::class);

    expect(Sale::count())->toBe(0);
    // La transaccion revierte tambien el descuento de stock.
    expect((float) $f['perfumeD']->inventoryItems()->first()->quantity_oz)->toBe($before);
});

it('rejects a payment missing a reference the method requires', function () {
    $f = saleFixture();
    $card = PaymentMethod::factory()->withReference()->create(['name' => 'Datáfono Davivienda']);

    expect(fn () => app(RegisterSale::class)->handle($f['user'], fortyPesoLine($f), [
        ['payment_method_id' => $card->id, 'amount' => 40],
    ]))->toThrow(ValidationException::class);

    expect(Sale::count())->toBe(0);
});

it('stores the reference for a method that collects one and discards it for a method that does not', function () {
    $f = saleFixture();
    $cash = PaymentMethod::where('name', 'Efectivo')->value('id');
    $card = PaymentMethod::factory()->withReference()->create(['name' => 'Datáfono BBVA']);

    $sale = app(RegisterSale::class)->handle($f['user'], fortyPesoLine($f), [
        ['payment_method_id' => $cash, 'amount' => 20, 'reference' => '  0099  '],
        ['payment_method_id' => $card->id, 'amount' => 20, 'reference' => ' 004512 '],
    ])['sale'];

    expect($sale->payments->firstWhere('payment_method_id', $cash)->reference)->toBeNull()
        ->and($sale->payments->firstWhere('payment_method_id', $card->id)->reference)->toBe('004512');
});

it('does not restate an old sale when the surcharge rate changes afterwards', function () {
    $f = saleFixture();
    $card = PaymentMethod::factory()->percent(3)->create(['name' => 'Datáfono Falabella']);

    $sale = app(RegisterSale::class)->handle($f['user'], fortyPesoLine($f), [
        ['payment_method_id' => $card->id, 'amount' => 40],
    ])['sale'];

    $card->update(['surcharge_value' => 10]);

    $sale->refresh()->load('payments');
    expect((float) $sale->total)->toBe(41.20)
        ->and((float) $sale->payments[0]->surcharge_value)->toBe(3.00)
        ->and((float) $sale->payments[0]->surcharge_amount)->toBe(1.20);
});
```

> `saleFixture()` no expone la relación `inventoryItems` sobre `Perfume`. Si el modelo no la tiene, reemplaza esas dos líneas por `InventoryItem::where('perfume_id', $f['perfumeD']->id)->first()->quantity_oz` con el `use App\Models\InventoryItem;` correspondiente, igual que hace `RegisterSaleTest`.

- [ ] **Step 3: Corre la prueba y confirma que falla**

Run: `php artisan test tests/Feature/SalePaymentTest.php`
Expected: FAIL con `ArgumentCountError` o `Too few arguments` — la firma todavía no acepta pagos.

- [ ] **Step 4: Reescribe `RegisterSale::handle()`**

Agrega los imports `use App\Models\PaymentMethod;` y `use Illuminate\Validation\ValidationException;`. Cambia la firma y el docblock:

```php
    /**
     * Register a sale and deduct every stock it consumes in one atomic
     * transaction. Nothing blocks on shortage: stock may go negative and the
     * offending components are returned so the POS can nudge a restock.
     *
     * @param  array<int, array{container_id:int, perfume_id:int, ounces:float, pheromone_drops:int}>  $lines
     * @param  array<int, array{payment_method_id:int, amount:float, reference?:?string}>  $payments
     * @return array{sale: Sale, shortages: array<int, string>}
     *
     * @throws ValidationException si los pagos no suman el subtotal o falta un
     *                             numero de recibo obligatorio.
     */
    public function handle(User $actor, array $lines, array $payments, OunceSource $source = OunceSource::Manual): array
    {
        return DB::transaction(function () use ($actor, $lines, $payments, $source) {
```

Dentro del closure, después del `foreach ($lines as $line) { ... }` que arma `$itemsData` y antes de `Sale::create(...)`, inserta el bloque de pagos y reemplaza la creación de la venta:

```php
            $subtotal = round($total, 2);
            [$paymentsData, $surchargeTotal] = $this->resolvePayments($payments, $subtotal);

            $sale = Sale::create([
                'shift_id' => $shift->id,
                'user_id' => $actor->id,
                'branch_id' => $branchId,
                'subtotal' => $subtotal,
                'surcharge_total' => $surchargeTotal,
                'total' => round($subtotal + $surchargeTotal, 2),
            ]);
            $sale->items()->createMany($itemsData);
            $sale->payments()->createMany($paymentsData);
```

Y al final, cambia el retorno para que cargue también los pagos:

```php
            return ['sale' => $sale->load('items', 'payments'), 'shortages' => array_values(array_unique($shortages))];
```

- [ ] **Step 5: Agrega el método privado `resolvePayments()`**

En `RegisterSale`, junto a `deductSupply()`:

```php
    /**
     * Valida las lineas de pago contra el subtotal que calculo el servidor y
     * congela el recargo de cada una.
     *
     * @param  array<int, array{payment_method_id:int, amount:float, reference?:?string}>  $payments
     * @return array{0: array<int, array<string, mixed>>, 1: float}
     *
     * @throws ValidationException
     */
    private function resolvePayments(array $payments, float $subtotal): array
    {
        $methods = PaymentMethod::query()
            ->whereIn('id', array_unique(array_map(fn (array $p): int => (int) $p['payment_method_id'], $payments)))
            ->get()->keyBy('id');

        $paid = 0.0;
        $surchargeTotal = 0.0;
        $data = [];

        foreach ($payments as $payment) {
            $method = $methods[(int) $payment['payment_method_id']];
            $amount = round((float) $payment['amount'], 2);
            $reference = trim((string) ($payment['reference'] ?? ''));

            if ($method->reference_required && $reference === '') {
                throw ValidationException::withMessages([
                    'payments' => "El medio de pago {$method->name} exige el número de recibo.",
                ]);
            }

            $surcharge = $method->surchargeOn($amount);
            $paid = round($paid + $amount, 2);
            $surchargeTotal = round($surchargeTotal + $surcharge, 2);

            $data[] = [
                'payment_method_id' => $method->id,
                'amount' => $amount,
                // El tipo y el valor se guardan junto al resultado: reimprimir
                // la tirilla de una venta vieja tiene que poder explicar de
                // donde salio el recargo, aunque la tasa ya haya cambiado.
                'surcharge_type' => $method->surcharge_type?->value,
                'surcharge_value' => $method->surcharge_type === null ? null : $method->surcharge_value,
                'surcharge_amount' => $surcharge,
                // Un recibo en un medio que no los pide es basura: se descarta
                // en vez de guardarse donde nadie lo va a mirar.
                'reference' => $method->collects_reference && $reference !== '' ? $reference : null,
            ];
        }

        // El cliente dice cuanto cobro; el servidor decide cuanto vale la
        // venta. Si un precio se movio mientras el POS estaba abierto los dos
        // numeros dejan de coincidir, y un pago mal registrado que nadie nota
        // hasta el arqueo es peor que un error visible.
        if (abs($paid - $subtotal) >= 0.005) {
            throw ValidationException::withMessages([
                'payments' => 'El total de los pagos no coincide con el de la venta. Vuelve a abrir el cobro.',
            ]);
        }

        return [$data, $surchargeTotal];
    }
```

- [ ] **Step 6: Amplía `StoreSaleRequest`**

Agrega al array de `rules()`:

```php
            'payments' => ['required', 'array', 'min:1', 'max:10'],
            'payments.*.payment_method_id' => ['required', 'integer', Rule::exists('payment_methods', 'id')->where('is_active', true)],
            'payments.*.amount' => ['required', 'numeric', 'gt:0', 'max:9999999999.99', 'decimal:0,2'],
            'payments.*.reference' => ['nullable', 'string', 'max:50'],
```

Y a `messages()`:

```php
            'payments.required' => 'Elige al menos un medio de pago.',
            'payments.min' => 'Elige al menos un medio de pago.',
            'payments.*.payment_method_id.exists' => 'El medio de pago seleccionado no está disponible.',
            'payments.*.amount.gt' => 'Cada pago debe ser mayor a cero.',
```

- [ ] **Step 7: Actualiza `SaleController::store()`**

```php
        $payments = array_map(fn (array $p): array => [
            'payment_method_id' => (int) $p['payment_method_id'],
            'amount' => (float) $p['amount'],
            'reference' => $p['reference'] ?? null,
        ], $request->validated('payments'));

        $result = $register->handle($request->user(), $lines, $payments, OunceSource::Manual);
```

- [ ] **Step 8: Actualiza `DemoSeeder`**

Reemplaza el bloque de las dos ventas de ejemplo. La segunda usa pago dividido para que los datos de demo ejerciten la funcionalidad nueva:

```php
        // A demo vendor with an open shift and a couple of sample sales.
        $vendedor = User::where('email', 'vendedor@aroma.test')->first();
        if ($vendedor !== null) {
            $efectivo = PaymentMethod::where('name', 'Efectivo')->value('id');
            $datafono = PaymentMethod::where('name', 'Datáfono')->value('id');

            app(OpenShift::class)->handle($vendedor, 5000);

            // 2 oz * $20/oz (Diseñador) + envase gratis = 40
            app(RegisterSale::class)->handle($vendedor, [
                ['container_id' => $env100->id, 'perfume_id' => $perfumes->first()->id, 'ounces' => 2, 'pheromone_drops' => 0],
            ], [
                ['payment_method_id' => $efectivo, 'amount' => 40],
            ]);

            // 1.5 oz * $35/oz (Nicho) + $1.800 envase + 3 gotas * $500 = 3.352,50
            app(RegisterSale::class)->handle($vendedor, [
                ['container_id' => $envLujo->id, 'perfume_id' => $perfumes->get(1)->id, 'ounces' => 1.5, 'pheromone_drops' => 3],
            ], [
                ['payment_method_id' => $efectivo, 'amount' => 1352.50],
                ['payment_method_id' => $datafono, 'amount' => 2000, 'reference' => '004512'],
            ]);
        }
```

Agrega `use App\Models\PaymentMethod;` a los imports.

- [ ] **Step 9: Actualiza los llamadores de las pruebas existentes**

Cada llamada recibe un tercer argumento con el subtotal exacto que ya calcula la prueba. En `tests/Feature/RegisterSaleTest.php`:

| Línea (aprox.) | Prueba | Subtotal | Tercer argumento |
|---|---|---|---|
| 59 | `prices a line as ounces*perOz…` | 40 + 3030 | `cashPayment(3070)` |
| 74 | `deducts extract ounces…` | 2·20 + 3·500 | `cashPayment(1540)` |
| 93 | `never blocks and leaves stock negative…` | 9·20 | `cashPayment(180)` |
| 102 | `aggregates a repeated perfume…` | 1·20 + 1·20 | `cashPayment(40)` |
| 115 | `omits alcohol and pheromone deduction…` | 2·20 + 5·500 | `cashPayment(2540)` |
| 133 | `skips and logs a warning…` | 2·20 + 3·500 | `cashPayment(1540)` |
| 151 | `logs a warning and still records the sale…` | 2·20 + 3·500 | `cashPayment(1540)` |

En `tests/Feature/ShiftControllerTest.php` línea 133: `cashPayment(40)`.

En `tests/Feature/PosSaleTest.php`, cada `post(route('sales.store'), [...])` necesita la clave `payments`. Para los tres casos que esperan éxito (líneas ~108, ~126) agrega el pago con el subtotal correspondiente:

```php
    $cash = PaymentMethod::where('name', 'Efectivo')->value('id');

    $this->actingAs($user)->post(route('sales.store'), [
        'items' => [['container_id' => $container->id, 'perfume_id' => $perfume->id, 'ounces' => 2, 'pheromone_drops' => 0]],
        'payments' => [['payment_method_id' => $cash, 'amount' => 40]],
    ])->assertRedirect();
```

Para los casos que ya fallan antes de llegar a los pagos (carrito vacío, onzas en cero, más de 100 ítems, sin turno abierto), agrega igualmente una clave `payments` válida en forma; su contenido es irrelevante porque la validación de `items` corta primero, pero sin ella la prueba fallaría por el error equivocado y dejaría de afirmar lo que dice su nombre.

- [ ] **Step 10: Agrega dos pruebas de validación de forma a `PosSaleTest`**

```php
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
```

- [ ] **Step 11: Corre las pruebas**

Run: `php artisan test tests/Feature/SalePaymentTest.php tests/Feature/RegisterSaleTest.php tests/Feature/PosSaleTest.php`
Expected: PASS.

- [ ] **Step 12: Corre la suite completa**

Run: `php artisan test`
Expected: verde, incluido `DemoSeederTest`. Si `DemoSeederTest` afirma un total de ventas, ahora es 40 + 3412,50 (los 3.352,50 de subtotal más 60 de recargo del datáfono sobre 2.000).

- [ ] **Step 13: Commit**

```bash
./vendor/bin/pint --dirty
git add app/Actions/RegisterSale.php app/Http/Requests/StoreSaleRequest.php app/Http/Controllers/SaleController.php database/seeders/DemoSeeder.php tests
git commit -m "feat: record how each sale was paid, with frozen surcharges"
```

---

### Task 6: Arqueo — el cajón espera efectivo, no facturación

`CloseShift` deja de restar el total de todas las ventas. El defecto que arregla ya existe hoy en la rama: en cuanto una venta se paga por transferencia, el arqueo reporta un faltante que nadie robó.

**Files:**
- Modify: `app/Actions/CloseShift.php`
- Modify: `app/Models/Shift.php`
- Test: `tests/Feature/ShiftCashTotalTest.php`
- Modify: `tests/Feature/ShiftActionsTest.php`

**Interfaces:**
- Consumes: `SalePayment`, `PaymentMethod.counts_as_cash`, `shifts.cash_total` (Task 2); `RegisterSale` con pagos (Task 5).
- Produces: `Shift::paymentBreakdown(): array<int, array{name: string, counts_as_cash: bool, amount: float, surcharge: float, total: float}>`.
- Produces: `shifts.cash_total` persistido al cerrar; `difference = counted_amount − (opening_float + cash_total)`.

- [ ] **Step 1: Escribe la prueba que falla**

`tests/Feature/ShiftCashTotalTest.php`:

```php
<?php

use App\Actions\CloseShift;
use App\Actions\RegisterSale;
use App\Models\PaymentMethod;
use App\Models\Setting;
use App\Models\Shift;

afterEach(function (): void {
    (new ReflectionProperty(Setting::class, 'memo'))->setValue(null, null);
});

it('expects only the cash portion in the drawer', function () {
    $f = saleFixture();
    $cash = PaymentMethod::where('name', 'Efectivo')->value('id');
    $transfer = PaymentMethod::where('name', 'Transferencia')->value('id');

    // Subtotal 40: 25 en efectivo, 15 por transferencia.
    app(RegisterSale::class)->handle($f['user'], [
        ['container_id' => $f['free']->id, 'perfume_id' => $f['perfumeD']->id, 'ounces' => 2, 'pheromone_drops' => 0],
    ], [
        ['payment_method_id' => $cash, 'amount' => 25],
        ['payment_method_id' => $transfer, 'amount' => 15],
    ]);

    $shift = Shift::where('user_id', $f['user']->id)->firstOrFail();
    // Fondo 1000 + 25 en efectivo = 1025 esperado. Contar 1025 cuadra.
    $closed = app(CloseShift::class)->handle($f['user'], $shift, 1025, null);

    expect((float) $closed->sales_total)->toBe(40.00)
        ->and((float) $closed->cash_total)->toBe(25.00)
        ->and((float) $closed->difference)->toBe(0.00);
});

it('counts a cash surcharge as money in the drawer', function () {
    $f = saleFixture();
    $cashWithFee = PaymentMethod::factory()->cash()->fixed(5)->create(['name' => 'Efectivo con recargo']);

    app(RegisterSale::class)->handle($f['user'], [
        ['container_id' => $f['free']->id, 'perfume_id' => $f['perfumeD']->id, 'ounces' => 2, 'pheromone_drops' => 0],
    ], [
        ['payment_method_id' => $cashWithFee->id, 'amount' => 40],
    ]);

    $shift = Shift::where('user_id', $f['user']->id)->firstOrFail();
    $closed = app(CloseShift::class)->handle($f['user'], $shift, 1045, null);

    expect((float) $closed->cash_total)->toBe(45.00)
        ->and((float) $closed->difference)->toBe(0.00);
});

it('does not change an old arqueo when a method stops counting as cash', function () {
    $f = saleFixture();
    $cash = PaymentMethod::where('name', 'Efectivo')->first();

    app(RegisterSale::class)->handle($f['user'], [
        ['container_id' => $f['free']->id, 'perfume_id' => $f['perfumeD']->id, 'ounces' => 2, 'pheromone_drops' => 0],
    ], cashPayment(40));

    $shift = Shift::where('user_id', $f['user']->id)->firstOrFail();
    $closed = app(CloseShift::class)->handle($f['user'], $shift, 1040, null);

    $cash->update(['counts_as_cash' => false]);

    expect((float) $closed->fresh()->cash_total)->toBe(40.00);
});

it('breaks the shift down by payment method in POS order', function () {
    $f = saleFixture();
    $cash = PaymentMethod::where('name', 'Efectivo')->value('id');
    $card = PaymentMethod::where('name', 'Datáfono')->value('id');

    app(RegisterSale::class)->handle($f['user'], [
        ['container_id' => $f['free']->id, 'perfume_id' => $f['perfumeD']->id, 'ounces' => 2, 'pheromone_drops' => 0],
    ], [
        ['payment_method_id' => $cash, 'amount' => 20],
        ['payment_method_id' => $card, 'amount' => 20, 'reference' => '001'],
    ]);

    $breakdown = Shift::where('user_id', $f['user']->id)->firstOrFail()->paymentBreakdown();

    expect($breakdown)->toBe([
        ['name' => 'Efectivo', 'counts_as_cash' => true, 'amount' => 20.0, 'surcharge' => 0.0, 'total' => 20.0],
        ['name' => 'Datáfono', 'counts_as_cash' => false, 'amount' => 20.0, 'surcharge' => 0.6, 'total' => 20.6],
    ]);
});

it('returns an empty breakdown for a shift with no sales', function () {
    $f = saleFixture();

    expect(Shift::where('user_id', $f['user']->id)->firstOrFail()->paymentBreakdown())->toBe([]);
});
```

- [ ] **Step 2: Corre la prueba y confirma que falla**

Run: `php artisan test tests/Feature/ShiftCashTotalTest.php`
Expected: FAIL — `cash_total` sale null y `paymentBreakdown()` no existe.

- [ ] **Step 3: Agrega `paymentBreakdown()` a `Shift`**

En `app/Models/Shift.php`, agrega `use Illuminate\Support\Facades\DB;` y el método:

```php
    /**
     * Lo que este turno recaudo, agrupado por medio y en el orden en que el
     * POS los lista.
     *
     * Se calcula en vivo: los montos de cada pago son inmutables, asi que no
     * hay nada que congelar. Lo unico que podia cambiar de significado con el
     * tiempo era la clasificacion efectivo/no-efectivo, y eso ya queda
     * congelado en cash_total al cerrar.
     *
     * @return array<int, array{name: string, counts_as_cash: bool, amount: float, surcharge: float, total: float}>
     */
    public function paymentBreakdown(): array
    {
        return SalePayment::query()
            ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
            ->join('payment_methods', 'payment_methods.id', '=', 'sale_payments.payment_method_id')
            ->where('sales.shift_id', $this->id)
            ->groupBy('payment_methods.id', 'payment_methods.name', 'payment_methods.counts_as_cash', 'payment_methods.sort_order')
            ->orderBy('payment_methods.sort_order')
            ->orderBy('payment_methods.name')
            ->get([
                'payment_methods.name',
                'payment_methods.counts_as_cash',
                DB::raw('SUM(sale_payments.amount) as amount'),
                DB::raw('SUM(sale_payments.surcharge_amount) as surcharge'),
            ])
            ->map(fn ($row): array => [
                'name' => $row->name,
                'counts_as_cash' => (bool) $row->counts_as_cash,
                'amount' => (float) $row->amount,
                'surcharge' => (float) $row->surcharge,
                'total' => round((float) $row->amount + (float) $row->surcharge, 2),
            ])
            ->all();
    }
```

- [ ] **Step 4: Cambia el cálculo de `CloseShift`**

En `app/Actions/CloseShift.php`, agrega `use App\Models\SalePayment;`. Reemplaza el bloque que va desde `$aggregate = ...` hasta el `$shift->update([...])`:

```php
            $aggregate = Sale::query()
                ->where('shift_id', $shift->id)
                ->selectRaw('COUNT(*) as sales_count, COALESCE(SUM(total), 0) as sales_total')
                ->first();

            $salesCount = (int) $aggregate->sales_count;
            $salesTotal = (float) $aggregate->sales_total;

            // Solo el dinero que fisicamente llega al cajon. Una transferencia
            // o un pago con tarjeta son parte de sales_total pero nunca de lo
            // que el cajero cuenta. Se suma amount + surcharge_amount porque
            // un medio en efectivo que cobrara recargo tambien se lo lleva en
            // efectivo.
            $cashTotal = (float) SalePayment::query()
                ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
                ->join('payment_methods', 'payment_methods.id', '=', 'sale_payments.payment_method_id')
                ->where('sales.shift_id', $shift->id)
                ->where('payment_methods.counts_as_cash', true)
                ->sum(DB::raw('sale_payments.amount + sale_payments.surcharge_amount'));

            $difference = round($countedAmount - ((float) $shift->opening_float + $cashTotal), 2);

            $shift->update([
                'closed_at' => now(),
                'counted_amount' => $countedAmount,
                'sales_total' => $salesTotal,
                'sales_count' => $salesCount,
                'cash_total' => $cashTotal,
                'difference' => $difference,
                'note' => $note,
            ]);
```

`sales_total` se conserva: sigue siendo lo que el turno facturó, y es lo que `Shifts/Index` muestra. Lo que cambia es que ya no es lo que se espera en el cajón.

- [ ] **Step 5: Actualiza `ShiftActionsTest`**

Este archivo **no** llama a `RegisterSale`: crea las ventas con `Sale::factory()`, así que quedan sin líneas de pago. Con el cálculo nuevo eso da `cash_total = 0` y la diferencia pasaría de 200 a 3200. La corrección es darles su pago en efectivo, no relajar la aserción.

Reemplaza el cuerpo de `it('closes a shift and computes the difference against float plus sales', ...)` (líneas ~31-42):

```php
it('closes a shift and computes the difference against float plus cash sales', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['branch_id' => $branch->id]);
    $shift = app(OpenShift::class)->handle($user, 1000);

    $cash = PaymentMethod::where('name', 'Efectivo')->value('id');
    foreach ([2500, 500] as $amount) {
        $sale = Sale::factory()->for($shift)->create(['subtotal' => $amount, 'total' => $amount]);
        SalePayment::factory()->create(['sale_id' => $sale->id, 'payment_method_id' => $cash, 'amount' => $amount]);
    }

    $closed = app(CloseShift::class)->handle($user, $shift, 4200, 'ok');

    expect($closed->isOpen())->toBeFalse()
        ->and((float) $closed->sales_total)->toBe(3000.00)
        ->and((float) $closed->cash_total)->toBe(3000.00)
        ->and((float) $closed->difference)->toBe(200.00); // 4200 - (1000 + 3000)
});
```

Conserva las tres primeras líneas tal como están hoy en el archivo si difieren de estas —lo único que cambia es la creación de las ventas, la aserción de `cash_total` y el nombre. Agrega los `use` de `App\Models\PaymentMethod` y `App\Models\SalePayment`.

Y agrega el caso que fija la razón de ser del cambio:

```php
it('leaves a non-cash sale out of the drawer', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['branch_id' => $branch->id]);
    $shift = app(OpenShift::class)->handle($user, 1000);

    $sale = Sale::factory()->for($shift)->create(['subtotal' => 3000, 'total' => 3000]);
    SalePayment::factory()->create([
        'sale_id' => $sale->id,
        'payment_method_id' => PaymentMethod::where('name', 'Transferencia')->value('id'),
        'amount' => 3000,
    ]);

    // Facturo 3000, pero en la caja solo esta el fondo. Contar 1000 cuadra.
    $closed = app(CloseShift::class)->handle($user, $shift, 1000, null);

    expect((float) $closed->sales_total)->toBe(3000.00)
        ->and((float) $closed->cash_total)->toBe(0.00)
        ->and((float) $closed->difference)->toBe(0.00);
});
```

- [ ] **Step 6: Corre las pruebas**

Run: `php artisan test tests/Feature/ShiftCashTotalTest.php tests/Feature/ShiftActionsTest.php`
Expected: PASS.

- [ ] **Step 7: Corre la suite completa**

Run: `php artisan test`
Expected: verde.

- [ ] **Step 8: Commit**

```bash
./vendor/bin/pint --dirty
git add app/Actions/CloseShift.php app/Models/Shift.php tests/Feature/ShiftCashTotalTest.php tests/Feature/ShiftActionsTest.php
git commit -m "feat: expect only cash in the drawer when closing a shift"
```

---

### Task 7: Arqueo — pantallas de cierre y detalle del turno

El diálogo de cierre deja de decir "Esperado = fondo + ventas" y pasa a mostrar el desglose por medio, con el efectivo destacado. `Shifts/Show` gana la misma tabla y el dato `cash_total`.

**Files:**
- Modify: `app/Http/Controllers/ShiftController.php`
- Modify: `resources/js/Components/CloseShiftDialog.jsx`
- Modify: `resources/js/Pages/Shifts/Show.jsx`
- Test: `tests/Feature/ShiftControllerTest.php`

**Interfaces:**
- Consumes: `Shift::paymentBreakdown()`, `shifts.cash_total` (Task 6).
- Produces: prop `shift.breakdown` (array de `{name, counts_as_cash, amount, surcharge, total}`) y `shift.cash_total` en `Shifts/Show`.
- Produces: `CloseShiftDialog` pasa a exigir `shift.breakdown`; el POS se lo suministra en Task 8.

- [ ] **Step 1: Escribe la prueba que falla**

Agrega a `tests/Feature/ShiftControllerTest.php`:

```php
it('sends the payment breakdown and cash total to the shift detail', function () {
    $f = saleFixture();
    $cash = PaymentMethod::where('name', 'Efectivo')->value('id');
    $transfer = PaymentMethod::where('name', 'Transferencia')->value('id');

    app(RegisterSale::class)->handle($f['user'], [
        ['container_id' => $f['free']->id, 'perfume_id' => $f['perfumeD']->id, 'ounces' => 2, 'pheromone_drops' => 0],
    ], [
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
```

Agrega los `use` que falten (`App\Models\PaymentMethod`).

- [ ] **Step 2: Corre la prueba y confirma que falla**

Run: `php artisan test tests/Feature/ShiftControllerTest.php`
Expected: FAIL — la prop `shift.breakdown` no existe.

- [ ] **Step 3: Amplía `ShiftController::show()`**

Dentro del array `'shift' => [...]`, después de `'sales_total' => $salesTotal,`:

```php
                'cash_total' => $shift->cash_total === null ? null : (float) $shift->cash_total,
                'breakdown' => $shift->paymentBreakdown(),
```

Y en el `load()` de las ventas, agrega los pagos para poder mostrar el recargo por venta:

```php
        $shift->load(['user:id,name', 'branch:id,name', 'sales' => fn ($q) => $q->latest('id'), 'sales.items.perfume:id,name', 'sales.items.container:id,name', 'sales.payments.paymentMethod:id,name']);
```

Dentro del `map` de cada venta, después de `'total' => $sale->total,`:

```php
                    'surcharge_total' => (float) $sale->surcharge_total,
                    'payments' => $sale->payments->map(fn ($p): array => [
                        'method' => $p->paymentMethod?->name ?? 'Medio eliminado',
                        'amount' => (float) $p->amount,
                        'surcharge_amount' => (float) $p->surcharge_amount,
                        'reference' => $p->reference,
                    ]),
```

- [ ] **Step 4: Reescribe `CloseShiftDialog.jsx`**

El componente pasa a recibir `shift.breakdown` y calcular el esperado desde el efectivo. Reemplaza el cálculo y el bloque de resumen:

```jsx
    // El cajon solo tiene lo que entro en efectivo. Sumar aqui la parte del
    // desglose que cuenta como efectivo mantiene esta previsualizacion en el
    // mismo criterio que CloseShift usa al guardar.
    const breakdown = shift.breakdown ?? [];
    const cashTotal = breakdown.filter((row) => row.counts_as_cash).reduce((sum, row) => sum + row.total, 0);
    const expected = Number(shift.opening_float ?? 0) + cashTotal;
    const difference = form.data.counted_amount === '' ? null : Number(form.data.counted_amount) - expected;
```

Y el bloque de resumen:

```jsx
                <div className="space-y-1 rounded-lg bg-muted/50 px-4 py-3 text-sm">
                    <div className="flex items-center justify-between">
                        <span className="text-muted-foreground">Fondo inicial</span>
                        <span className="tabular-nums">{formatCurrency(shift.opening_float)}</span>
                    </div>

                    {breakdown.length === 0 ? (
                        <div className="flex items-center justify-between">
                            <span className="text-muted-foreground">Ventas ({shift.sales_count})</span>
                            <span className="tabular-nums">{formatCurrency(shift.sales_total)}</span>
                        </div>
                    ) : (
                        breakdown.map((row) => (
                            <div key={row.name} className="flex items-center justify-between">
                                <span className={row.counts_as_cash ? '' : 'text-muted-foreground'}>
                                    {row.name}
                                    {!row.counts_as_cash && <span className="ml-1 text-xs">(no entra a la caja)</span>}
                                </span>
                                <span className={`tabular-nums ${row.counts_as_cash ? '' : 'text-muted-foreground'}`}>{formatCurrency(row.total)}</span>
                            </div>
                        ))
                    )}

                    <div className="flex items-center justify-between border-t pt-1 font-medium">
                        <span>Efectivo esperado</span>
                        <span className="tabular-nums">{formatCurrency(expected)}</span>
                    </div>
                </div>
```

Y en `DialogDescription`, cambia el texto a: `Cuenta solo el efectivo de la caja. Los demás medios no entran en el conteo.`

- [ ] **Step 5: Amplía `Shifts/Show.jsx`**

Agrega la tarjeta de efectivo esperado junto a las demás, después de "Facturado":

```jsx
                {shift.cash_total != null && <StatCard label="Efectivo esperado" value={formatCurrency(shift.cash_total)} icon={Banknote} tone="secondary" />}
```

Importa `Banknote` de `lucide-react`.

Agrega la tarjeta del desglose, entre las estadísticas y la nota:

```jsx
            {shift.breakdown.length > 0 && (
                <Card className="rounded-lg">
                    <CardHeader>
                        <CardTitle className="text-base">Recaudo por medio de pago</CardTitle>
                        <CardDescription>Solo los medios marcados como efectivo entran al conteo de caja.</CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-2">
                        {shift.breakdown.map((row) => (
                            <div key={row.name} className="flex items-center justify-between text-sm">
                                <span className={row.counts_as_cash ? 'font-medium' : 'text-muted-foreground'}>
                                    {row.name}
                                    {row.surcharge > 0 && <span className="ml-2 text-xs text-muted-foreground">incluye {formatCurrency(row.surcharge)} de recargo</span>}
                                </span>
                                <span className="tabular-nums">{formatCurrency(row.total)}</span>
                            </div>
                        ))}
                    </CardContent>
                </Card>
            )}
```

Y en cada comprobante, muestra los medios usados y el recargo cuando exista, justo después del bloque de ítems:

```jsx
                                    <div className="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 border-t pt-3 text-xs text-muted-foreground">
                                        {sale.payments.map((p, idx) => (
                                            <span key={idx}>
                                                {p.method} {formatCurrency(p.amount)}
                                                {p.reference && ` · recibo ${p.reference}`}
                                            </span>
                                        ))}
                                        {sale.surcharge_total > 0 && <span className="text-danger">recargo {formatCurrency(sale.surcharge_total)}</span>}
                                    </div>
```

- [ ] **Step 6: Corre las pruebas y compila**

Run: `php artisan test tests/Feature/ShiftControllerTest.php`
Expected: PASS.

Run: `npm run build`
Expected: build limpio.

- [ ] **Step 7: Corre la suite completa**

Run: `php artisan test`
Expected: verde.

- [ ] **Step 8: Commit**

```bash
./vendor/bin/pint --dirty
git add app/Http/Controllers/ShiftController.php resources/js/Components/CloseShiftDialog.jsx resources/js/Pages/Shifts/Show.jsx tests/Feature/ShiftControllerTest.php
git commit -m "feat: show the payment breakdown when closing and reviewing a shift"
```

---

### Task 8: POS — lo que el servidor le manda a la pantalla de ventas

Tres props nuevas: el catálogo de medios activos, el desglose del turno abierto (que `CloseShiftDialog` ya espera desde Task 7) y el `uuid` de cada perfume, que el combobox necesita para buscar por código.

**Files:**
- Modify: `app/Http/Controllers/PosController.php`
- Modify: `tests/Feature/PosSaleTest.php`

**Interfaces:**
- Consumes: `PaymentMethod::active()->inPosOrder()` (Task 2), `Shift::paymentBreakdown()` (Task 6).
- Produces: `catalog.paymentMethods` — array de `{id, name, counts_as_cash, collects_reference, reference_required, surcharge_type, surcharge_value}`, ya ordenado; el primero es el que precarga el diálogo.
- Produces: `openShift.breakdown`.
- Produces: `catalog.perfumes[].uuid`.

- [ ] **Step 1: Escribe la prueba que falla**

Agrega a `tests/Feature/PosSaleTest.php`:

```php
it('sends the active payment methods in POS order, with the surcharge the dialog previews', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['role' => Role::Vendedor, 'branch_id' => $branch->id]);
    app(OpenShift::class)->handle($user, 1000);
    PaymentMethod::where('name', 'Transferencia')->update(['is_active' => false]);

    $this->actingAs($user)->get(route('pos.index'))->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Pos/Index', false)
            ->where('catalog.paymentMethods.0.name', 'Efectivo')
            ->where('catalog.paymentMethods.0.counts_as_cash', true)
            ->where('catalog.paymentMethods.1.name', 'Datáfono')
            ->where('catalog.paymentMethods.1.collects_reference', true)
            ->where('catalog.paymentMethods.1.reference_required', true)
            ->where('catalog.paymentMethods.1.surcharge_type', 'porcentual')
            ->where('catalog.paymentMethods.1.surcharge_value', 3.0)
            ->count('catalog.paymentMethods', 2));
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
```

- [ ] **Step 2: Corre la prueba y confirma que falla**

Run: `php artisan test tests/Feature/PosSaleTest.php`
Expected: FAIL — `catalog.paymentMethods` no existe.

- [ ] **Step 3: Amplía `PosController::index()`**

Agrega `use App\Models\PaymentMethod;`. Añade el `uuid` al mapeo de perfumes:

```php
            ->map(fn (Perfume $p) => [
                'id' => $p->id,
                'uuid' => $p->uuid,
                'name' => $p->name,
                'category' => $p->category?->name,
                'price_per_oz' => (float) ($p->category?->price_per_oz ?? 0),
                'quantity_oz' => (float) ($perfumeStock[$p->id] ?? 0),
            ]);
```

Antes del `return`, arma el catálogo de medios:

```php
        // Ya vienen ordenados: el diálogo de cobro precarga el primero, asi
        // que el orden es parte del contrato y no un detalle de presentacion.
        $paymentMethods = PaymentMethod::query()->active()->inPosOrder()->get()
            ->map(fn (PaymentMethod $m): array => [
                'id' => $m->id,
                'name' => $m->name,
                'counts_as_cash' => $m->counts_as_cash,
                'collects_reference' => $m->collects_reference,
                'reference_required' => $m->reference_required,
                'surcharge_type' => $m->surcharge_type?->value,
                'surcharge_value' => $m->surcharge_value === null ? null : (float) $m->surcharge_value,
            ]);
```

Agrega `'breakdown' => $shift->paymentBreakdown(),` dentro de `'openShift' => [...]`, después de `'sales_total'`, y `'paymentMethods' => $paymentMethods,` dentro de `'catalog' => [...]`, después de `'containers'`.

- [ ] **Step 4: Corre las pruebas**

Run: `php artisan test tests/Feature/PosSaleTest.php`
Expected: PASS.

- [ ] **Step 5: Corre la suite completa y commitea**

Run: `php artisan test`
Expected: verde.

```bash
./vendor/bin/pint --dirty
git add app/Http/Controllers/PosController.php tests/Feature/PosSaleTest.php
git commit -m "feat: send payment methods, shift breakdown and perfume uuids to the POS"
```

---

### Task 9: POS — diálogo de cobro

Entre "Cobrar" y el registro de la venta aparece el diálogo. Abre con una línea precargada (primer medio, monto igual al subtotal completo): el caso común son dos clics.

**Files:**
- Create: `resources/js/Components/PosPaymentDialog.jsx`
- Modify: `resources/js/Pages/Pos/Index.jsx`
- Modify: `resources/js/lib/format.js` — nuevo export `round2`, compartido por el diálogo de cobro y por `PosLineBuilder.jsx` (Task 10 lo sigue usando y añade más funciones ahí, no lo reemplaza).
- Modify: `resources/js/Components/PosLineBuilder.jsx` — redondea `total` en `add()` a 2 decimales (ver nota debajo); el resto de la reescritura de este archivo es Task 10.

**Interfaces:**
- Consumes: `catalog.paymentMethods`, `openShift.breakdown` (Task 8); contrato de `sales.store` con `payments` (Task 5); `round2` de `@/lib/format` (compartido, no una copia local).
- Produces: `PosPaymentDialog({ subtotal, methods, processing, onConfirm, onCancel })`; `onConfirm` recibe `[{ payment_method_id, amount, reference }]`.

> **El cálculo del recargo se acerca al del servidor, no lo iguala bit a bit.** `SurchargeType::on()` hace `round(amount * value / 100, 2)`; el `round2` de `@/lib/format` se acerca lo suficiente para una previsualización. JS y PHP redondean distinto justo en el borde binario exacto (medio hacia arriba en PHP, medio al par en JS de punto flotante), así que en el peor caso la previsualización del recargo puede diferir del servidor por un centavo — el chequeo de "sin asignar" corre sobre `amount`, no sobre el recargo, así que esa diferencia nunca bloquea ni rechaza la venta. El servidor siempre recalcula y es quien guarda la cifra autoritativa.
>
> **Lo que sí tiene que cuadrar exacto es `amount`.** El servidor recibe `round2(r.amount)`, así que todo lo que el diálogo compare contra el subtotal — el monto asignado, el "sin asignar", el gate de `Confirmar` — tiene que sumar esa misma cifra redondeada, no el string crudo del input. Sumar sin redondear deja pasar reparticiones que en crudo cuadran pero que, una vez cada fila se redondea para el envío, no cuadran ya (p. ej. `33333.334 + 33333.333 + 33333.333 = 100000` en crudo, pero `33333.33 × 3 = 99999.99` al enviar) — el servidor rechaza toda la venta con un error que el diálogo nunca advirtió.

- [ ] **Step 1: Añade `round2` a `resources/js/lib/format.js`**

Al final del archivo:

```js
// Se acerca a round(x, 2) de PHP para redondear plata en el cliente (POS:
// líneas del carrito, montos y recargos del diálogo de cobro). JS y PHP
// redondean distinto justo en el borde binario exacto, así que en el peor
// caso una previsualización puede diferir del servidor por un centavo — el
// servidor siempre recalcula y es quien guarda la cifra autoritativa; esto
// es solo una aproximación para mostrarle algo consistente al cajero.
export function round2(n) {
    return Math.round((Number(n) || 0) * 100) / 100;
}
```

Una sola copia: si el diálogo de cobro y `PosLineBuilder.jsx` cada uno llevan la suya, terminan divirgiendo la primera vez que alguien corrija una en un archivo y se le olvide el otro.

- [ ] **Step 2: Escribe `PosPaymentDialog.jsx`**

```jsx
import { useState } from 'react';
import { Loader2, Plus, X } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { formatCurrency, round2 } from '@/lib/format';

function surchargeOn(method, amount) {
    if (!method?.surcharge_type) return 0;
    return method.surcharge_type === 'porcentual'
        ? round2((amount * Number(method.surcharge_value)) / 100)
        : round2(method.surcharge_value);
}

export default function PosPaymentDialog({ subtotal, methods, processing, onConfirm, onCancel }) {
    const noMethods = methods.length === 0;

    const [rows, setRows] = useState(() => [
        { key: 'row-0', methodId: String(methods[0]?.id ?? ''), amount: String(round2(subtotal)), reference: '' },
    ]);

    const methodOf = (row) => methods.find((m) => String(m.id) === row.methodId) ?? null;
    // Redondeado, no el string crudo: esta es la cifra que confirm() manda al
    // servidor, asi que todo lo que compare o sume montos de fila (el total
    // asignado, el recargo, el "sin asignar") tiene que partir de aqui. Si en
    // cambio se suma Number(row.amount) sin redondear, tres filas que en crudo
    // cuadran con el subtotal (33333.334 + 33333.333 + 33333.333 = 100000)
    // pueden mandarse ya redondeadas (33333.33 x3 = 99999.99) y el servidor
    // rechaza la venta completa aunque el dialogo la haya dado por buena.
    const amountOf = (row) => round2(row.amount);

    const patch = (key, changes) => setRows((prev) => prev.map((r) => (r.key === key ? { ...r, ...changes } : r)));
    const removeRow = (key) => setRows((prev) => prev.filter((r) => r.key !== key));
    const addRow = () => setRows((prev) => {
        const assigned = prev.reduce((sum, r) => sum + amountOf(r), 0);
        const remaining = round2(subtotal - assigned);
        return [...prev, {
            // El indice no sirve como key: borrar una fila del medio reusaria
            // la key de la siguiente y React conservaria su estado de input.
            key: `row-${prev.length}-${prev[prev.length - 1]?.key ?? 'x'}`,
            methodId: String(methods[0]?.id ?? ''),
            amount: remaining > 0 ? String(remaining) : '',
            reference: '',
        }];
    });

    const assigned = round2(rows.reduce((sum, r) => sum + amountOf(r), 0));
    const unassigned = round2(subtotal - assigned);
    const isBalanced = Math.abs(unassigned) < 0.005;
    const isExcess = !isBalanced && unassigned < 0;
    const surchargeTotal = round2(rows.reduce((sum, r) => sum + surchargeOn(methodOf(r), amountOf(r)), 0));
    const total = round2(subtotal + surchargeTotal);

    const missingReference = rows.some((r) => methodOf(r)?.reference_required && r.reference.trim() === '');
    const canConfirm = !noMethods
        && rows.length > 0
        && isBalanced
        && rows.every((r) => methodOf(r) !== null && amountOf(r) > 0)
        && !missingReference
        && !processing;

    const confirm = () => {
        if (!canConfirm) return;
        // Se redondea aqui, no al escribir: el input permite "12.345" y la
        // regla decimal:0,2 del servidor lo rechazaria sin recurso para el
        // cajero. Mismo criterio que PosLineBuilder aplica a las onzas.
        onConfirm(rows.map((r) => ({
            payment_method_id: Number(r.methodId),
            amount: amountOf(r),
            reference: r.reference.trim() || null,
        })));
    };

    return (
        <Dialog open onOpenChange={(open) => !open && !processing && onCancel()}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Cobrar venta</DialogTitle>
                    <DialogDescription>Reparte el subtotal entre los medios de pago que use el cliente.</DialogDescription>
                </DialogHeader>

                {noMethods && (
                    <p role="alert" className="rounded-lg bg-warning-soft px-4 py-3 text-sm text-warning">
                        No hay medios de pago activos. Pide a un administrador que habilite al menos uno antes de cobrar.
                    </p>
                )}

                {!noMethods && (
                    <>
                        <div className="flex items-center justify-between rounded-lg bg-muted/50 px-4 py-3 text-sm">
                            <span className="text-muted-foreground">Subtotal</span>
                            <span className="text-lg font-semibold tabular-nums">{formatCurrency(subtotal)}</span>
                        </div>

                        <div className="space-y-4">
                            {rows.map((row, index) => {
                                const method = methodOf(row);
                                const amount = amountOf(row);
                                const surcharge = surchargeOn(method, amount);

                                return (
                                    <div key={row.key} className="space-y-2 rounded-lg border p-3">
                                        <div className="flex items-center gap-2">
                                            <Select value={row.methodId} onValueChange={(v) => patch(row.key, { methodId: v, reference: '' })}>
                                                <SelectTrigger className="flex-1" aria-label={`Medio de pago ${index + 1}`}><SelectValue /></SelectTrigger>
                                                <SelectContent>
                                                    {methods.map((m) => <SelectItem key={m.id} value={String(m.id)}>{m.name}</SelectItem>)}
                                                </SelectContent>
                                            </Select>
                                            <Input
                                                type="number" step="0.01" min="0" inputMode="decimal" className="w-32 text-right"
                                                aria-label={`Monto ${index + 1}`} value={row.amount}
                                                onChange={(e) => patch(row.key, { amount: e.target.value })}
                                            />
                                            {rows.length > 1 && (
                                                <Button type="button" variant="ghost" size="icon" aria-label={`Quitar el pago ${index + 1}`} onClick={() => removeRow(row.key)}>
                                                    <X className="size-4" />
                                                </Button>
                                            )}
                                        </div>

                                        {surcharge > 0 && (
                                            <p className="text-xs text-muted-foreground">
                                                Recargo {method.surcharge_type === 'porcentual' ? `${method.surcharge_value} %` : 'fijo'} · +{formatCurrency(surcharge)} ·
                                                <span className="ml-1 font-medium text-foreground">se cobran {formatCurrency(round2(amount + surcharge))}</span>
                                            </p>
                                        )}

                                        {method?.collects_reference && (
                                            <div className="space-y-1">
                                                <Label htmlFor={`reference-${row.key}`} className="text-xs">
                                                    Nº de recibo {method.reference_required ? '' : '(opcional)'}
                                                </Label>
                                                <Input
                                                    id={`reference-${row.key}`} maxLength={50} value={row.reference}
                                                    aria-invalid={method.reference_required && row.reference.trim() === ''}
                                                    onChange={(e) => patch(row.key, { reference: e.target.value })}
                                                />
                                            </div>
                                        )}
                                    </div>
                                );
                            })}

                            <Button type="button" variant="outline" className="w-full" onClick={addRow}>
                                <Plus className="size-4" />Agregar medio
                            </Button>
                        </div>

                        <div className="space-y-1 rounded-lg bg-muted/50 px-4 py-3 text-sm">
                            <div className="flex items-center justify-between">
                                <span className={isBalanced ? 'text-muted-foreground' : 'font-medium text-danger'}>{isExcess ? 'Sobran' : 'Sin asignar'}</span>
                                <span className={`tabular-nums ${isBalanced ? 'text-muted-foreground' : 'font-medium text-danger'}`}>{formatCurrency(isExcess ? Math.abs(unassigned) : unassigned)}</span>
                            </div>
                            {surchargeTotal > 0 && (
                                <div className="flex items-center justify-between">
                                    <span className="text-muted-foreground">Recargos</span>
                                    <span className="tabular-nums">+{formatCurrency(surchargeTotal)}</span>
                                </div>
                            )}
                            <div className="flex items-center justify-between border-t pt-1 text-base font-semibold">
                                <span>Total a cobrar</span>
                                <span className="tabular-nums">{formatCurrency(total)}</span>
                            </div>
                        </div>

                        {missingReference && <p role="alert" className="text-sm text-danger">Ingresa el número de recibo para continuar.</p>}
                    </>
                )}

                <DialogFooter>
                    <Button variant="ghost" type="button" onClick={onCancel} disabled={processing}>Cancelar</Button>
                    <Button type="button" disabled={!canConfirm} onClick={confirm}>
                        {processing && <Loader2 className="size-4 animate-spin" />}Confirmar venta
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
```

Notas sobre este componente que no son obvias leyendo el diff:
- **`amountOf`, no `Number(row.amount)` crudo.** Todo lo que se compara contra el subtotal o se envía al servidor pasa por `round2` primero — sumar valores sin redondear deja pasar reparticiones que el servidor rechaza (ver el callout de arriba).
- **`noMethods`.** Si `methods` llega vacío (todos los medios de pago inactivos), el diálogo no ofrece filas ni un `Confirmar` habilitado: muestra un aviso y pide activar un medio. Sin este guard, la fila precargada usa `methodId: ''` → `Number('') === 0`, `methodOf` da `null`, y el diálogo dejaría pasar un `payment_method_id: 0` que el servidor rechaza con un toast genérico en vez de bloquear en el diálogo mismo.
- **"Sobran" cuando se pasa de asignar.** Si el cajero asigna más que el subtotal, `unassigned` es negativo; la etiqueta cambia de "Sin asignar" a "Sobran" y muestra el valor absoluto — un número negativo junto a "Sin asignar" lee como un error de signo, no como un exceso.
- **`onOpenChange` respeta `processing`.** El botón `Cancelar` ya estaba `disabled={processing}`, pero Esc y el clic en el overlay disparaban `onOpenChange` igual, así que la venta se podía cancelar a mitad de la petición por una vía que el propio diálogo bloqueaba por la otra.

- [ ] **Step 3: Redondea el total de línea en `PosLineBuilder.jsx`**

`price_per_oz` es `decimal(12,2)`, así que una línea puede dar en crudo algo como `30000.015`. `RegisterSale` redondea cada `line_total` a 2 decimales antes de sumarlos (`$lineTotal = round($ounces * $pricePerOz + $containerPrice + $drops * $dropPrice, 2)`); si el carrito no hace lo mismo por línea, dos líneas así producen un subtotal de cliente que difiere del subtotal del servidor por un centavo, y el monto que `PosPaymentDialog` precarga queda rechazado sin que el cajero tenga cómo corregirlo a mano. El arreglo va en `add()`, donde nace la línea — no en el subtotal de `Pos/Index.jsx`, que solo suma lo que cada línea ya trae.

Añade `round2` al import existente de `@/lib/format` y envuelve el cálculo de `total`:

```jsx
import { formatCurrency, formatMl, formatOunces, mlToOz, round2 } from '@/lib/format';
```

```jsx
        const roundedOz = Number(oz.toFixed(2));
        const wholeDrops = Math.trunc(nDrops);
        // Redondeado aqui, no solo al sumar el carrito: price_per_oz es
        // decimal(12,2), asi que una linea puede dar en crudo 30000.015.
        // RegisterSale redondea cada line_total antes de sumarlos, asi que si
        // el carrito no hace lo mismo por linea, dos lineas asi dan un
        // subtotal de cliente que difiere del subtotal del servidor por un
        // centavo — y el monto precargado en PosPaymentDialog queda rechazado
        // sin que el cajero tenga forma de corregirlo a mano.
        const total = perfume
            ? round2(roundedOz * Number(perfume.price_per_oz ?? 0) + Number(container?.price ?? 0) + wholeDrops * Number(pheromonePricePerDrop))
            : 0;
```

Task 10 reescribe buena parte de este archivo (envase, combobox de extractos, onzas en 0) pero no toca `add()` en la parte del cálculo de `total` ni el import de `round2` — su propia sección ya nota que ese import se mantiene.

- [ ] **Step 4: Conecta el diálogo en `Pos/Index.jsx`**

Importa el componente y agrega el estado. Cambia el flujo de `checkout`/`submit`:

```jsx
    const [paying, setPaying] = useState(false);

    const subtotal = lines.reduce((sum, l) => sum + l.lineTotal, 0);

    const submit = (payments) => {
        setProcessing(true);
        router.post(route('sales.store'), {
            items: lines.map((l) => ({ container_id: l.container.id, perfume_id: l.perfume.id, ounces: l.ounces, pheromone_drops: l.drops })),
            payments,
        }, {
            preserveScroll: true,
            onSuccess: () => { setLines([]); setWarning(null); setPaying(false); },
            onError: (errors) => {
                const message = Object.values(errors)[0];
                if (message) toast.error(message);
            },
            onFinish: () => setProcessing(false),
        });
    };

    const checkout = () => {
        const shortages = detectShortages(lines, catalog.designated);
        if (shortages.length > 0) { setWarning(shortages); return; }
        setPaying(true);
    };
```

Y el render de los diálogos al final:

```jsx
            {warning && (
                <StockWarningDialog
                    shortages={warning}
                    onConfirm={() => { setWarning(null); setPaying(true); }}
                    onCancel={() => setWarning(null)}
                    processing={processing}
                />
            )}
            {paying && (
                <PosPaymentDialog
                    subtotal={subtotal}
                    methods={catalog.paymentMethods}
                    processing={processing}
                    onConfirm={submit}
                    onCancel={() => setPaying(false)}
                />
            )}
            {closing && <CloseShiftDialog shift={openShift} onClose={() => setClosing(false)} />}
```

> `StockWarningDialog.onConfirm` ya no envía la venta: ahora solo abre el cobro. Revisa su copy — si su botón dice "Vender de todos modos", cámbialo a "Continuar al cobro", porque ya no es la acción final.

- [ ] **Step 5: Compila y verifica a mano**

Run: `npm run build`
Expected: build limpio.

Con el entorno levantado, como Vendedor con turno abierto:
1. Arma un carrito de $100.000 y pulsa **Cobrar** → el diálogo abre con Efectivo y $100.000 precargados. Confirmar en dos clics.
2. Baja Efectivo a $50.000 → *Sin asignar* muestra $50.000 en rojo y **Confirmar** queda deshabilitado.
3. **Agregar medio** → la fila nueva llega con los $50.000 restantes. Elige Datáfono: aparece el recargo del 3% (+$1.500), el "se cobran $51.500", el campo de recibo, y el total sube a $101.500.
4. Deja el recibo vacío → Confirmar sigue deshabilitado y aparece el aviso.
5. Confirma con recibo → la venta se registra y el carrito se vacía.
6. Cierra el turno: el diálogo muestra Efectivo y Datáfono por separado, y **Efectivo esperado** solo suma el fondo más lo de efectivo.
7. Asigna más del subtotal (p. ej. $105.000 sobre una venta de $100.000) → la etiqueta cambia a *Sobran* con $5.000, no "Sin asignar -$5.000".
8. Con `processing` en curso (click en Confirmar mientras la petición está en vuelo), presiona Esc o haz clic fuera del diálogo → no se cierra ni cancela, igual que el botón Cancelar ya deshabilitado.
9. Si no hay medios de pago activos (desactívalos todos desde Medios de pago), el diálogo de cobro muestra el aviso de "No hay medios de pago activos…" y **Confirmar** queda deshabilitado — no hay filas que llenar.

- [ ] **Step 6: Commit**

```bash
git add resources/js/Components/PosPaymentDialog.jsx resources/js/Pages/Pos/Index.jsx resources/js/Components/StockWarningDialog.jsx resources/js/lib/format.js resources/js/Components/PosLineBuilder.jsx
git commit -m "feat: collect the payment method before closing a sale"
```

---

### Task 10: POS — envase más limpio, combobox de extractos y onzas en 0

Los tres refinamientos que el usuario pidió después de usar el POS. Todo es frontend salvo el `uuid`, que ya llegó en Task 8.

**Files:**
- Create: `resources/js/Components/ui/popover.jsx`
- Create: `resources/js/lib/search.js`
- Create: `resources/js/Components/PerfumeCombobox.jsx`
- Modify: `resources/js/lib/format.js`
- Modify: `resources/js/Components/PosLineBuilder.jsx`

**Interfaces:**
- Consumes: `catalog.perfumes[].uuid` (Task 8).
- Produces: `normalize(text)` y `matches(haystack, needle)` en `lib/search.js`.
- Produces: `formatMlShort(ml)` en `lib/format.js`.
- Produces: `PerfumeCombobox({ id, perfumes, value, onChange })` — `value` es el id como string o `''`; `id` se pone en el trigger para que `<Label htmlFor>` lo enfoque, ya que el trigger es un `Button`, no el `SelectTrigger` de antes.

- [ ] **Step 1: Escribe `lib/search.js`**

```js
// Busqueda insensible a mayusculas, a tildes y a puntuacion. Los nombres de
// extractos llevan acentos y apostrofos ("J'adore", "Ámbar Real") que nadie
// escribe con un cliente enfrente, asi que los dos lados de la comparacion se
// reducen a letras, digitos y espacios en minuscula antes de compararse.
export function normalize(text) {
    return String(text ?? '')
        .normalize('NFD')
        // El rango es el de los diacriticos combinantes. Se escribe escapado y
        // no con los caracteres literales: pegados en el archivo serian
        // invisibles y cualquier editor podria normalizarlos al guardar.
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        // Tambien se quita la puntuacion (apostrofos, guiones, etc.), no solo
        // los diacriticos: "J'adore" es el ejemplo que motivo esta busqueda y
        // un cajero real no va a escribir el apostrofo frente a un cliente.
        // Los espacios se conservan a proposito: quitarlos haria que "ab"
        // encuentre "Ambar Real", que sorprende mas de lo que ayuda.
        .replace(/[^a-z0-9\s]/g, '')
        .trim();
}

export function matches(haystack, needle) {
    return normalize(haystack).includes(normalize(needle));
}
```

- [ ] **Step 2: Agrega `formatMlShort` a `lib/format.js`**

Junto a `formatMl`, que se conserva porque otras pantallas la usan:

```js
/** Capacidad sin la conversion a onzas: en el POS solo agrega ruido. */
export function formatMlShort(ml) {
    return `${QTY.format(Number(ml ?? 0))} ml`;
}
```

`QTY` ya está declarado más abajo en el archivo; muévelo por encima de esta función o declara `formatMlShort` después de él. No dupliques el formateador.

- [ ] **Step 3: Escribe `ui/popover.jsx`**

Sigue el estilo exacto de `ui/select.jsx` y `ui/dialog.jsx` (import con namespace desde `radix-ui`, `data-slot`, `cn`):

```jsx
"use client"

import * as React from "react"
import { Popover as PopoverPrimitive } from "radix-ui"

import { cn } from "@/lib/utils"

function Popover({
  ...props
}) {
  return <PopoverPrimitive.Root data-slot="popover" {...props} />;
}

function PopoverTrigger({
  ...props
}) {
  return <PopoverPrimitive.Trigger data-slot="popover-trigger" {...props} />;
}

function PopoverContent({
  className,
  align = "start",
  sideOffset = 4,
  ...props
}) {
  return (
    <PopoverPrimitive.Portal>
      <PopoverPrimitive.Content
        data-slot="popover-content"
        align={align}
        sideOffset={sideOffset}
        className={cn(
          "bg-popover text-popover-foreground data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 data-[state=closed]:zoom-out-95 data-[state=open]:zoom-in-95 z-50 rounded-md border p-0 shadow-md outline-hidden",
          className
        )}
        {...props}
      />
    </PopoverPrimitive.Portal>
  );
}

export { Popover, PopoverTrigger, PopoverContent }
```

- [ ] **Step 4: Escribe `PerfumeCombobox.jsx`**

```jsx
import { useMemo, useState } from 'react';
import { Check, ChevronsUpDown } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/Components/ui/popover';
import { formatCurrency, formatOunces } from '@/lib/format';
import { matches } from '@/lib/search';

// Un catalogo grande dentro de un popover se vuelve inmanejable de scrollear y
// lento de renderizar. Quien tenga que ver mas de 50 coincidencias necesita
// escribir dos letras mas, no una lista mas larga.
const MAX_RESULTS = 50;

export default function PerfumeCombobox({ id, perfumes, value, onChange }) {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');

    const selected = perfumes.find((p) => String(p.id) === value) ?? null;

    const results = useMemo(() => {
        const q = query.trim();
        const pool = q === ''
            ? perfumes
            // El codigo es el uuid, que es lo que muestran los movimientos y lo
            // que queda impreso: buscar por el tiene que funcionar igual que
            // buscar por nombre.
            : perfumes.filter((p) => matches(p.name, q) || matches(p.uuid, q));
        return pool.slice(0, MAX_RESULTS);
    }, [perfumes, query]);

    const choose = (perfume) => {
        onChange(String(perfume.id));
        setQuery('');
        setOpen(false);
    };

    return (
        <Popover open={open} onOpenChange={(next) => { setOpen(next); if (!next) setQuery(''); }}>
            <PopoverTrigger asChild>
                <Button
                    id={id}
                    type="button" variant="outline" role="combobox" aria-expanded={open}
                    aria-label={selected ? `Extracto: ${selected.name}` : 'Extracto'}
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
                        autoFocus value={query} placeholder="Nombre o código…" aria-label="Buscar extracto"
                        onChange={(e) => setQuery(e.target.value)}
                    />
                </div>

                {results.length === 0 ? (
                    <p className="p-4 text-center text-sm text-muted-foreground">Ningún extracto coincide.</p>
                ) : (
                    <ul role="listbox" className="max-h-72 overflow-y-auto p-1">
                        {results.map((perfume) => {
                            const isSelected = String(perfume.id) === value;
                            return (
                                <li key={perfume.id}>
                                    <button
                                        type="button" role="option" aria-selected={isSelected}
                                        className="flex w-full items-start gap-2 rounded-sm px-2 py-2 text-left text-sm hover:bg-accent focus:bg-accent focus:outline-none"
                                        onClick={() => choose(perfume)}
                                    >
                                        <Check className={`mt-0.5 size-4 shrink-0 ${isSelected ? 'opacity-100' : 'opacity-0'}`} />
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate font-medium">{perfume.name}</span>
                                            <span className="block truncate text-xs text-muted-foreground">
                                                {perfume.category ?? 'Sin categoría'} · {formatCurrency(perfume.price_per_oz)}/oz · {formatOunces(perfume.quantity_oz)}
                                                {perfume.uuid && ` · ${perfume.uuid.slice(0, 8)}`}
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

- [ ] **Step 5: Reescribe `PosLineBuilder.jsx`**

Tres cambios. Los imports quedan: quita `formatMl` y `mlToOz`, agrega `formatMlShort` y `PerfumeCombobox`; `Input`, `Label`, `Select*` siguen usándose para el envase, las onzas y las gotas. Quita también `useMemo` si deja de usarse. `round2` se queda tal cual — lo agregó Task 9 para redondear el `total` de cada línea a 2 decimales en `add()`, y ninguno de los tres cambios de este Step lo toca.

**a) Onzas arranca y vuelve a `0`.** Borra `chooseContainer` entero y usa `setContainerId` directo en el Select. Cambia el estado inicial y el reset:

```jsx
    const [ounces, setOunces] = useState('0');
```

En `add()`, reemplaza la reprecarga por:

```jsx
        setPerfumeId('');
        setOunces('0');
        setDrops('0');
```

y borra el comentario de "Re-prefill from the still-selected container…", que describía la lógica que desaparece. `setSearch('')` también se va: el estado `search` deja de existir, igual que `filteredPerfumes`.

**b) Envase: nombre · capacidad · precio, con punto rojo y aviso.**

```jsx
            <div className="space-y-2">
                <Label htmlFor="pos-container">Envase</Label>
                <Select value={containerId} onValueChange={setContainerId}>
                    <SelectTrigger id="pos-container"><SelectValue placeholder="Elige un envase" /></SelectTrigger>
                    <SelectContent>
                        {containers.map((c) => (
                            <SelectItem key={c.id} value={String(c.id)}>
                                <span className="flex items-center gap-2">
                                    {c.quantity <= 0 && (
                                        <>
                                            <span className="size-2 shrink-0 rounded-full bg-danger" aria-hidden="true" />
                                            <span className="sr-only">Sin stock:</span>
                                        </>
                                    )}
                                    {c.name} · {formatMlShort(c.capacity_ml)}{c.price > 0 ? ` · ${formatCurrency(c.price)}` : ''}
                                </span>
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                {container && container.quantity <= 0 && (
                    <p role="status" className="text-sm text-danger">Este envase no tiene stock en el sistema.</p>
                )}
            </div>
```

El aviso no bloquea la venta: el POS de Fase 3 nunca bloquea por stock. Solo adelanta el aviso al momento de elegir, en vez de dejarlo para el cobro.

**c) Extracto: el campo suelto y el select se fusionan.**

```jsx
            <div className="space-y-2">
                <Label htmlFor="pos-perfume">Extracto</Label>
                <PerfumeCombobox id="pos-perfume" perfumes={perfumes} value={perfumeId} onChange={setPerfumeId} />
            </div>
```

El `id` es obligatorio aquí: `PerfumeCombobox` reemplaza el `SelectTrigger id="pos-perfume"` de antes por un `Button`, y sin pasarle el `id` el `<Label htmlFor="pos-perfume">` queda apuntando a nada — clicar la etiqueta no enfocaría ni abriría el combobox.

- [ ] **Step 6: Compila y verifica a mano**

Run: `npm run build`
Expected: build limpio, sin imports muertos (`formatMl`, `useMemo` en `PosLineBuilder.jsx`); `mlToOz` deja de tener consumidores en todo `resources/js` y se borra de `lib/format.js` (no solo su import), no solo se deja de importar en este archivo — verifícalo con un grep al árbol completo antes de borrarlo, `formatMl` se queda porque `Supplies/Index.jsx` la sigue usando.

En el POS:
1. El select de envases muestra `Envase 100ml · 100 ml · $ 1.800` — sin la conversión a onzas ni el conteo de unidades. Los agotados llevan punto rojo.
2. Al elegir un envase sin stock aparece *«Este envase no tiene stock en el sistema.»* y **Agregar al carrito** sigue habilitado.
3. **Onzas arranca en 0** y vuelve a 0 después de agregar, con el envase todavía seleccionado.
4. El combobox de extractos abre con foco en el campo de búsqueda. Escribir `ambar` encuentra *Ámbar Real*; `AMBAR` también. Pegar los primeros caracteres de un uuid (con o sin guiones) lo encuentra.
5. Escribir `jadore` (sin apóstrofo) encuentra *J'adore*; escribir `j'adore` (con apóstrofo) también lo encuentra — `matches()` quita puntuación además de tildes, no solo tildes, precisamente porque `J'adore` es el ejemplo que motivó este combobox y un cajero real no escribe el apóstrofo frente a un cliente.
6. Con la lista vacía aparece *«Ningún extracto coincide.»*
7. Clicar la etiqueta «Extracto» enfoca/abre el combobox — el `Label htmlFor="pos-perfume"` solo funciona porque `PerfumeCombobox` recibe `id="pos-perfume"` y lo pone en el `Button` que actúa de trigger.

- [ ] **Step 7: Corre la suite completa**

Run: `php artisan test`
Expected: verde. `PosSaleTest` solo verifica props, no el DOM.

- [ ] **Step 8: Commit**

```bash
git add resources/js/Components/ui/popover.jsx resources/js/lib/search.js resources/js/Components/PerfumeCombobox.jsx resources/js/lib/format.js resources/js/Components/PosLineBuilder.jsx
git commit -m "feat: searchable extract combobox, leaner container select, ounces at zero"
```

---

### Task 11: Filtros en Movimientos de extractos

La vista ya filtra por sucursal y perfume; gana fecha y usuario. La barra de filtros se extrae a un componente compartido porque Task 12 la reutiliza tal cual.

> **Permisos: sin cambios.** `InventoryLogPolicy::viewAny` sigue siendo exclusiva de Superadmin — esta fase no la amplía a Admin. Los fixtures de las pruebas de este task actúan como Superadmin (reutiliza `$this->superadmin` del `beforeEach` ya existente en el archivo), no como Admin.

**Files:**
- Create: `resources/js/Components/LogFilters.jsx`
- Modify: `app/Http/Controllers/InventoryLogController.php`
- Modify: `resources/js/Pages/Inventory/Logs.jsx`
- Test: `tests/Feature/InventoryLogTest.php`

**Interfaces:**
- Consumes: `BusinessDay::range()` y `BusinessDay::today()` (Task 1).
- Produces: `LogFilters({ routeName, only, filters, today, selects, errors })`, donde `selects` es `[{ key, label, allLabel, options: [{id, name}] }]` y `errors` es un objeto plano `{ from?, to? }` — el padre lo arma con su propia prop de errores, `LogFilters` no sabe su nombre.
- Produces: props `filters.{branch,perfume,user,from,to}`, `users`, `today`, `filterErrors` (mismo shape que `errors` de arriba).

> **Sin `$request->validate()` ni `usePage().props.errors`.** Un GET Inertia nunca actualiza `session('_previous.url')` (Inertia manda `X-Requested-With` en cada visita, y `StartSession::storeCurrentUrl` se salta esa actualizacion cuando `ajax()` es true), asi que el redirect que dispara una `ValidationException` cae en la ultima carga de pagina completa, no en la URL con filtros que el usuario tenia armada — un solo campo invalido borra branch/perfume/usuario/fechas de un plumazo. Por eso el controlador valida con `Validator::make()` explicito y nunca lanza: en un fallo, renderiza la misma pagina, aplica solo los campos que si validaron, y manda los errores en una prop propia (`filterErrors`) en vez de depender de la sesion.

> **Cada filtro necesita su propia fila distractora, aislada en esa unica dimension.** Un test que cambia varios filtros a la vez (branch, perfume, usuario, fecha) contra una sola fila que difiere en todos esos campos simultaneamente no prueba nada por separado: borrar cualquiera de esos `when()` del controlador, dejando los demas, la sigue excluyendo igual — el test sigue en verde. Compruébalo: comenta un `when()` a la vez, corre el archivo, confirma que falla exactamente el test que dice cubrir ese filtro, deshaz el cambio. Esto aplica tambien a `from`/`to`: una fila fuera de un rango `from`+`to` combinado puede quedar excluida por el limite equivocado sin que el test lo note (verificado en la revisión de Task 12 — comentar `from` solo en `SupplyInventoryLogController` dejaba el test combinado en verde). La prueba de huso horario de abajo ya aisla `from` (su segunda petición solo puede fallar por el límite inferior); agrega una prueba nueva para `to` con el mismo patrón, y una prueba por cada uno de `branch`/`perfume`/`user` con una fila que comparta todo lo demas con el target.

- [ ] **Step 1: Escribe la prueba que falla**

Agrega a `tests/Feature/InventoryLogTest.php`. La primera prueba es la que fija la decisión del huso horario — es la razón de ser de `BusinessDay`.

```php
it('finds a movement made at 8pm Bogota under that day, not the next', function () {
    $log = InventoryLog::factory()->create();
    // 2026-07-28 01:00 UTC = 2026-07-27 20:00 en Bogota.
    $log->forceFill(['created_at' => '2026-07-28 01:00:00'])->save();

    $this->actingAs($this->superadmin)
        ->get(route('inventory-logs.index', ['from' => '2026-07-27', 'to' => '2026-07-27']))
        ->assertInertia(fn ($page) => $page->count('logs.data', 1));

    $this->actingAs($this->superadmin)
        ->get(route('inventory-logs.index', ['from' => '2026-07-28', 'to' => '2026-07-28']))
        ->assertInertia(fn ($page) => $page->count('logs.data', 0));
});

it('filters movements up to a "to" date, excluding a later one', function () {
    // El test de arriba prueba "from" (la segunda peticion solo puede fallar
    // por el limite inferior), pero ninguna prueba aislaba "to": una fila
    // fechada despues del rango, con todo lo demas igual, es la unica forma
    // de probar que ese limite superior hace algo por si solo.
    $item = InventoryItem::factory()->create();
    $target = InventoryLog::factory()->create(['inventory_item_id' => $item->id, 'user_id' => $this->superadmin->id]);
    $target->forceFill(['created_at' => '2026-07-27 12:00:00'])->save();

    // Mismo item, mismo usuario: solo la fecha (despues del limite "hasta") difiere.
    $later = InventoryLog::factory()->create(['inventory_item_id' => $item->id, 'user_id' => $this->superadmin->id]);
    $later->forceFill(['created_at' => '2026-08-05 12:00:00'])->save();

    $this->actingAs($this->superadmin)
        ->get(route('inventory-logs.index', ['to' => '2026-07-30']))
        ->assertInertia(fn ($page) => $page
            ->count('logs.data', 1)
            ->where('logs.data.0.id', $target->id));
});

it('filters movements by user', function () {
    $mine = InventoryLog::factory()->create(['user_id' => $this->superadmin->id]);
    InventoryLog::factory()->create();

    $this->actingAs($this->superadmin)
        ->get(route('inventory-logs.index', ['user' => $this->superadmin->id]))
        ->assertInertia(fn ($page) => $page
            ->count('logs.data', 1)
            ->where('logs.data.0.id', $mine->id));
});

it('filters movements by branch', function () {
    $branchA = Branch::factory()->create();
    $branchB = Branch::factory()->create();
    $perfume = Perfume::factory()->create();
    $itemA = InventoryItem::factory()->create(['branch_id' => $branchA->id, 'perfume_id' => $perfume->id]);
    $itemB = InventoryItem::factory()->create(['branch_id' => $branchB->id, 'perfume_id' => $perfume->id]);

    // Mismo perfume, mismo usuario: solo la sucursal difiere.
    $target = InventoryLog::factory()->create(['inventory_item_id' => $itemA->id, 'user_id' => $this->superadmin->id]);
    InventoryLog::factory()->create(['inventory_item_id' => $itemB->id, 'user_id' => $this->superadmin->id]);

    $this->actingAs($this->superadmin)
        ->get(route('inventory-logs.index', ['branch' => $branchA->id]))
        ->assertInertia(fn ($page) => $page
            ->count('logs.data', 1)
            ->where('logs.data.0.id', $target->id));
});

it('filters movements by perfume', function () {
    $branch = Branch::factory()->create();
    $perfumeA = Perfume::factory()->create();
    $perfumeB = Perfume::factory()->create();
    $itemA = InventoryItem::factory()->create(['branch_id' => $branch->id, 'perfume_id' => $perfumeA->id]);
    $itemB = InventoryItem::factory()->create(['branch_id' => $branch->id, 'perfume_id' => $perfumeB->id]);

    // Misma sucursal, mismo usuario: solo el perfume difiere.
    $target = InventoryLog::factory()->create(['inventory_item_id' => $itemA->id, 'user_id' => $this->superadmin->id]);
    InventoryLog::factory()->create(['inventory_item_id' => $itemB->id, 'user_id' => $this->superadmin->id]);

    $this->actingAs($this->superadmin)
        ->get(route('inventory-logs.index', ['perfume' => $perfumeA->id]))
        ->assertInertia(fn ($page) => $page
            ->count('logs.data', 1)
            ->where('logs.data.0.id', $target->id));
});

it('rejects a reversed date range instead of showing an unexplained empty list', function () {
    $this->actingAs($this->superadmin)
        ->get(route('inventory-logs.index', ['from' => '2026-07-28', 'to' => '2026-07-27']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Inventory/Logs', false)
            ->where('filterErrors.to', 'La fecha "Hasta" no puede ser anterior a "Desde".'));
});

it('keeps the other filters and the typed dates when the date range is reversed', function () {
    // Sin redirect: branch y las fechas escritas sobreviven al fallo de "to",
    // que es exactamente lo que el redirect de $request->validate() rompia.
    $branch = Branch::factory()->create();

    $this->actingAs($this->superadmin)
        ->get(route('inventory-logs.index', ['branch' => $branch->id, 'from' => '2026-07-28', 'to' => '2026-07-27']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Inventory/Logs', false)
            ->where('filters.branch', $branch->id)
            ->where('filters.from', '2026-07-28')
            ->where('filters.to', '2026-07-27')
            ->where('filterErrors.to', 'La fecha "Hasta" no puede ser anterior a "Desde".'));
});

it('offers every active user in the filter, not only those with movements', function () {
    // $this->superadmin y $this->admin del beforeEach ya cuentan como activos:
    // el total esperado no es un numero fijo, es esa base mas los dos de aqui.
    $before = User::query()->active()->count();

    User::factory()->create(['name' => 'Beto']);
    User::factory()->create(['name' => 'Carlos', 'is_active' => false]);

    $this->actingAs($this->superadmin)->get(route('inventory-logs.index'))
        ->assertInertia(fn ($page) => $page
            ->count('users', $before + 1)
            ->where('users', fn ($users) => $users->pluck('name')->contains('Beto')
                && ! $users->pluck('name')->contains('Carlos')));
});

it('sends today in the business timezone for the Hoy button', function () {
    $this->travelTo('2026-07-28 02:00:00');

    $this->actingAs($this->superadmin)
        ->get(route('inventory-logs.index'))
        ->assertInertia(fn ($page) => $page->where('today', '2026-07-27'));
});
```

- [ ] **Step 2: Corre la prueba y confirma que falla**

Run: `php artisan test tests/Feature/InventoryLogTest.php`
Expected: FAIL — no hay filtro de fecha ni prop `users`.

- [ ] **Step 3: Reescribe `InventoryLogController::index()`**

```php
<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\InventoryLog;
use App\Models\Perfume;
use App\Models\User;
use App\Support\BusinessDay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

class InventoryLogController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', InventoryLog::class);

        // Un Validator explicito, sin lanzar: $request->validate() redirige a
        // url()->previous() en un fallo, pero Inertia manda
        // X-Requested-With en cada visita, asi que StartSession::storeCurrentUrl
        // nunca actualiza _previous.url en estas peticiones. El redirect caia
        // entonces en la ultima carga de pagina completa, no en la URL con
        // filtros que el usuario tenia armada, y los borraba todos por un
        // solo campo invalido. Aqui no se redirige nunca: se renderiza la
        // misma pagina, aplicando solo los campos que si validaron.
        $validator = Validator::make($request->query(), [
            'branch' => ['nullable', 'integer'],
            'perfume' => ['nullable', 'integer'],
            'user' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], [
            'to.after_or_equal' => 'La fecha "Hasta" no puede ser anterior a "Desde".',
            'from.date_format' => 'Ingresa una fecha válida en "Desde".',
            'to.date_format' => 'Ingresa una fecha válida en "Hasta".',
        ]);

        $fieldErrors = $validator->errors();

        // Un campo invalido no debe tirar los demas: si "hasta" viene
        // invertido, branch/perfume/user siguen aplicandose porque ya
        // pasaron su propia regla.
        $valid = fn (string $key): ?string => $fieldErrors->has($key) ? null : $request->query($key);

        $branchId = (int) ($valid('branch') ?? 0);
        $perfumeId = (int) ($valid('perfume') ?? 0);
        $userId = (int) ($valid('user') ?? 0);
        [$from, $to] = BusinessDay::range($valid('from'), $valid('to'));

        $logs = InventoryLog::query()
            ->with([
                'user:id,name',
                'inventoryItem.branch:id,name',
                'inventoryItem.perfume:id,name,uuid',
            ])
            ->when($branchId > 0, fn ($q) => $q->whereHas('inventoryItem', fn ($i) => $i->where('branch_id', $branchId)))
            ->when($perfumeId > 0, fn ($q) => $q->whereHas('inventoryItem', fn ($i) => $i->where('perfume_id', $perfumeId)))
            ->when($userId > 0, fn ($q) => $q->where('inventory_logs.user_id', $userId))
            ->when($from !== null, fn ($q) => $q->where('inventory_logs.created_at', '>=', $from))
            ->when($to !== null, fn ($q) => $q->where('inventory_logs.created_at', '<=', $to))
            ->latest('inventory_logs.created_at')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (InventoryLog $log) => [
                'id' => $log->id,
                'user' => $log->user?->name ?? 'Usuario eliminado',
                'branch' => $log->inventoryItem->branch?->name ?? 'Sucursal eliminada',
                'perfume' => $log->inventoryItem->perfume?->name ?? 'Perfume eliminado',
                'uuid' => $log->inventoryItem->perfume?->uuid,
                'quantity_before' => $log->quantity_before,
                'quantity_after' => $log->quantity_after,
                'delta' => number_format((float) $log->quantity_after - (float) $log->quantity_before, 2, '.', ''),
                'created_at' => $log->created_at->toIso8601String(),
            ]);

        return Inertia::render('Inventory/Logs', [
            'logs' => $logs,
            'filters' => [
                'branch' => $branchId ?: null,
                'perfume' => $perfumeId ?: null,
                'user' => $userId ?: null,
                // Lo que el usuario escribio, valido o no: si la peticion se
                // rechaza solo por el rango invertido, los campos de fecha no
                // vuelven a quedar en blanco.
                'from' => $request->query('from') ?: null,
                'to' => $request->query('to') ?: null,
            ],
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'perfumes' => Perfume::orderBy('name')->get(['id', 'name']),
            // Todos los usuarios activos, no solo los que movieron algo: una
            // lista que cambia con los datos hace imposible distinguir "este
            // usuario no movio nada" de "este usuario no existe".
            'users' => User::query()->active()->orderBy('name')->get(['id', 'name']),
            'today' => BusinessDay::today(),
            // Siempre presente aunque una recarga parcial de LogFilters no lo
            // pida: no viene de la sesion (no hay redirect que la llene), asi
            // que sin forzarlo aqui un `only` que no lo incluya lo dejaria
            // afuera de la respuesta.
            'filterErrors' => Inertia::always(
                collect($fieldErrors->messages())->map(fn (array $messages) => $messages[0])->all()
            ),
        ]);
    }
}
```

- [ ] **Step 4: Escribe `LogFilters.jsx`**

```jsx
import { router } from '@inertiajs/react';
import { CalendarDays } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';

export default function LogFilters({ routeName, only, filters, today, selects, errors = {} }) {
    const navigate = (overrides) =>
        router.get(route(routeName), { ...filters, ...overrides, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only });

    const val = (v) => (v ? String(v) : 'todos');

    return (
        <div className="flex flex-wrap items-end gap-3">
            {selects.map((s) => (
                <Select key={s.key} value={val(filters[s.key])} onValueChange={(v) => navigate({ [s.key]: v === 'todos' ? null : v })}>
                    <SelectTrigger className="w-52" aria-label={s.label}><SelectValue /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="todos">{s.allLabel}</SelectItem>
                        {s.options.map((o) => <SelectItem key={o.id} value={String(o.id)}>{o.name}</SelectItem>)}
                    </SelectContent>
                </Select>
            ))}

            <div className="space-y-1">
                <Label htmlFor="filter-from" className="text-xs text-muted-foreground">Desde</Label>
                <Input id="filter-from" type="date" className="w-40" value={filters.from ?? ''} aria-invalid={Boolean(errors.from)} onChange={(e) => navigate({ from: e.target.value || null })} />
                {errors.from && <p role="alert" className="text-sm text-danger">{errors.from}</p>}
            </div>

            <div className="space-y-1">
                <Label htmlFor="filter-to" className="text-xs text-muted-foreground">Hasta</Label>
                <Input id="filter-to" type="date" className="w-40" value={filters.to ?? ''} aria-invalid={Boolean(errors.to)} onChange={(e) => navigate({ to: e.target.value || null })} />
                {errors.to && <p role="alert" className="text-sm text-danger">{errors.to}</p>}
            </div>

            {/* Un dia exacto se consigue poniendo la misma fecha en los dos
                campos; este boton lo hace de una para el caso mas comun. */}
            <Button type="button" variant="outline" onClick={() => navigate({ from: today, to: today })}>
                <CalendarDays className="size-4" />Hoy
            </Button>
        </div>
    );
}
```

`errors` llega como prop porque no hay redirect que llene la `errors` compartida por sesion (`usePage().props.errors`) — el prop de la pagina (`filterErrors` en esta pantalla) es la unica fuente. Cada campo pinta su propio mensaje, igual que el resto de los formularios del proyecto (`AdjustStockDialog`, `PaymentMethodForm`, etc.): no un solo mensaje compartido que puede tapar el del otro campo si los dos fallan a la vez.

- [ ] **Step 5: Usa `LogFilters` en `Inventory/Logs.jsx`**

Reemplaza el `navigate`, el `val` y los dos `Select` sueltos por el componente. La firma pasa a `Logs({ logs, filters, branches, perfumes, users, today, filterErrors })`, y `router` deja de importarse:

```jsx
                <CardContent className="p-6 pb-0">
                    <LogFilters
                        routeName="inventory-logs.index"
                        only={['logs', 'filters']}
                        filters={filters}
                        today={today}
                        errors={filterErrors}
                        selects={[
                            { key: 'branch', label: 'Filtrar por sucursal', allLabel: 'Todas las sucursales', options: branches },
                            { key: 'perfume', label: 'Filtrar por perfume', allLabel: 'Todos los perfumes', options: perfumes },
                            { key: 'user', label: 'Filtrar por usuario', allLabel: 'Todos los usuarios', options: users },
                        ]}
                    />
                </CardContent>
```

Quita la clase `flex flex-wrap items-center gap-3` del `CardContent` — ahora la disposición la maneja `LogFilters`.

- [ ] **Step 6: Corre las pruebas y compila**

Run: `php artisan test tests/Feature/InventoryLogTest.php`
Expected: PASS.

Run: `npm run build`
Expected: build limpio.

- [ ] **Step 7: Corre la suite completa y commitea**

Run: `php artisan test`
Expected: verde.

```bash
./vendor/bin/pint --dirty
git add app/Http/Controllers/InventoryLogController.php resources/js/Components/LogFilters.jsx resources/js/Pages/Inventory/Logs.jsx tests/Feature/InventoryLogTest.php
git commit -m "feat: filter extract movements by date range and user"
```

---

### Task 12: Filtros en Movimientos de insumos

Esta vista no tiene hoy **ningún** filtro. Gana los cuatro, reutilizando el componente de Task 11.

> **Permisos: sin cambios.** `SupplyInventoryLogPolicy::viewAny` sigue siendo exclusiva de Superadmin — esta fase no la amplía a Admin. Los fixtures de las pruebas de este task actúan como Superadmin, no como Admin.

**Files:**
- Modify: `app/Http/Controllers/SupplyInventoryLogController.php`
- Modify: `resources/js/Pages/SupplyInventory/Logs.jsx`
- Test: `tests/Feature/SupplyInventoryLogFilterTest.php`

**Interfaces:**
- Consumes: `BusinessDay` (Task 1), `LogFilters` (Task 11).
- Produces: props `filters.{branch,supply,user,from,to}`, `branches`, `supplies`, `users`, `today`, `filterErrors`.

> **Igual que Task 11: sin `$request->validate()` ni `usePage().props.errors`.** Mismo motivo — ver la nota de Task 11 (el redirect de una `ValidationException` en un GET Inertia no vuelve a la URL con filtros, sino a la ultima carga de pagina completa, porque Inertia manda `X-Requested-With` y `StartSession::storeCurrentUrl` se salta la actualizacion de `_previous.url` en peticiones `ajax()`). Usa `Validator::make()` explicito sin lanzar, aplica solo los campos que validaron, y manda una prop `filterErrors` propia (`Inertia::always(...)`, no depende de la sesion). `LogFilters` ya lee `errors` como prop generica — aqui solo hace falta pasarle `errors={filterErrors}`.

> **Cada filtro necesita su propia fila distractora, aislada en esa unica dimension** — ver la nota de Task 11. El test combinado de abajo no aisla nada por si solo: su fila distractora difiere del target en sucursal, insumo Y usuario a la vez, asi que borrar cualquiera de esos tres `when()` del controlador (dejando los otros dos) la seguiria excluyendo igual. Y aunque esa fila si aisla la fecha frente a branch/supply/user, un `from`+`to` combinado en la misma peticion puede dejar sin probar uno de los dos limites si el otro ya excluye la misma fila por su cuenta — pasa exactamente eso aqui: la fila del 30/07 queda fuera del rango por "to" sola, asi que comentar solo el `when()` de "from" no hace fallar el test combinado. Agrega, ademas del combinado, un test por cada filtro (`branch`, `supply`, `user`, `from`, `to`) con una fila que comparta todo lo demas con el target.

- [ ] **Step 1: Escribe la prueba que falla**

`tests/Feature/SupplyInventoryLogFilterTest.php`:

```php
<?php

use App\Models\Branch;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
use App\Models\SupplyInventoryLog;
use App\Models\User;

function supplyLog(Branch $branch, Supply $supply, User $user, string $createdAt): SupplyInventoryLog
{
    // firstOrCreate, no factory()->create(): supply_inventory_items tiene
    // unique(branch_id, supply_id) y varias pruebas de aqui abajo llaman a
    // este helper dos veces con la misma pareja branch+supply a proposito
    // (dos logs sobre el mismo item, por ejemplo con distinto usuario o
    // fecha) — un create() sin condicionar chocaria con esa restriccion.
    $item = SupplyInventoryItem::query()->firstOrCreate(
        ['branch_id' => $branch->id, 'supply_id' => $supply->id],
        ['quantity' => 10]
    );
    $log = SupplyInventoryLog::create([
        'supply_inventory_item_id' => $item->id,
        'user_id' => $user->id,
        'quantity_before' => 0,
        'quantity_after' => 10,
        'note' => 'Prueba',
    ]);

    // No se puede encadenar como tap($log)->forceFill([...])->save(): tap()
    // sin callback devuelve un HigherOrderTapProxy cuyo __call ejecuta
    // forceFill() pero retorna el $log original (no el proxy), asi que el
    // ->save() que sigue es una llamada normal sobre el modelo y devuelve el
    // bool de save(), no el log — rompe el tipo de retorno declarado.
    $log->forceFill(['created_at' => $createdAt])->save();

    return $log;
}

it('filters supply movements by branch, supply, user and date', function () {
    $manager = User::factory()->superadmin()->create();
    $other = User::factory()->create();
    $branchA = Branch::factory()->create();
    $branchB = Branch::factory()->create();
    $envase = Supply::factory()->container(100, 0)->create();
    $alcohol = Supply::factory()->alcohol()->create();

    $target = supplyLog($branchA, $envase, $manager, '2026-07-28 01:00:00'); // 27/07 20:00 Bogota
    supplyLog($branchB, $alcohol, $other, '2026-07-28 01:00:00');
    supplyLog($branchA, $envase, $manager, '2026-07-30 12:00:00');

    $this->actingAs($manager)->get(route('supply-inventory-logs.index', [
        'branch' => $branchA->id, 'supply' => $envase->id, 'user' => $manager->id,
        'from' => '2026-07-27', 'to' => '2026-07-27',
    ]))->assertInertia(fn ($page) => $page
        ->count('logs.data', 1)
        ->where('logs.data.0.id', $target->id));
});

// El test combinado de arriba no aisla nada por si solo (ver la nota de mas
// arriba). Cada test de aqui abajo cambia una sola dimension a la vez para
// que solo su propio filtro pueda explicar el resultado.

it('filters supply movements by branch only', function () {
    $user = User::factory()->superadmin()->create();
    $supply = Supply::factory()->container(100, 0)->create();
    $branchA = Branch::factory()->create();
    $branchB = Branch::factory()->create();

    // Mismo insumo, mismo usuario, misma fecha: solo la sucursal difiere.
    $target = supplyLog($branchA, $supply, $user, '2026-07-27 12:00:00');
    supplyLog($branchB, $supply, $user, '2026-07-27 12:00:00');

    $this->actingAs($user)->get(route('supply-inventory-logs.index', ['branch' => $branchA->id]))
        ->assertInertia(fn ($page) => $page
            ->count('logs.data', 1)
            ->where('logs.data.0.id', $target->id));
});

it('filters supply movements by supply only', function () {
    $user = User::factory()->superadmin()->create();
    $branch = Branch::factory()->create();
    $supplyA = Supply::factory()->container(100, 0)->create();
    $supplyB = Supply::factory()->alcohol()->create();

    // Misma sucursal, mismo usuario, misma fecha: solo el insumo difiere.
    $target = supplyLog($branch, $supplyA, $user, '2026-07-27 12:00:00');
    supplyLog($branch, $supplyB, $user, '2026-07-27 12:00:00');

    $this->actingAs($user)->get(route('supply-inventory-logs.index', ['supply' => $supplyA->id]))
        ->assertInertia(fn ($page) => $page
            ->count('logs.data', 1)
            ->where('logs.data.0.id', $target->id));
});

it('filters supply movements by user only', function () {
    $branch = Branch::factory()->create();
    $supply = Supply::factory()->container(100, 0)->create();
    $userA = User::factory()->superadmin()->create();
    $userB = User::factory()->create();

    // Misma sucursal, mismo insumo, misma fecha: solo el usuario difiere.
    $target = supplyLog($branch, $supply, $userA, '2026-07-27 12:00:00');
    supplyLog($branch, $supply, $userB, '2026-07-27 12:00:00');

    $this->actingAs($userA)->get(route('supply-inventory-logs.index', ['user' => $userA->id]))
        ->assertInertia(fn ($page) => $page
            ->count('logs.data', 1)
            ->where('logs.data.0.id', $target->id));
});

it('filters supply movements by "from" only', function () {
    $branch = Branch::factory()->create();
    $supply = Supply::factory()->container(100, 0)->create();
    $user = User::factory()->superadmin()->create();

    // Mismo branch/insumo/usuario: solo la fecha (antes del limite "desde") difiere.
    $target = supplyLog($branch, $supply, $user, '2026-07-27 12:00:00');
    supplyLog($branch, $supply, $user, '2026-07-01 12:00:00');

    $this->actingAs($user)->get(route('supply-inventory-logs.index', ['from' => '2026-07-20']))
        ->assertInertia(fn ($page) => $page
            ->count('logs.data', 1)
            ->where('logs.data.0.id', $target->id));
});

it('filters supply movements by "to" only', function () {
    $branch = Branch::factory()->create();
    $supply = Supply::factory()->container(100, 0)->create();
    $user = User::factory()->superadmin()->create();

    // Mismo branch/insumo/usuario: solo la fecha (despues del limite "hasta") difiere.
    $target = supplyLog($branch, $supply, $user, '2026-07-27 12:00:00');
    supplyLog($branch, $supply, $user, '2026-08-05 12:00:00');

    $this->actingAs($user)->get(route('supply-inventory-logs.index', ['to' => '2026-07-30']))
        ->assertInertia(fn ($page) => $page
            ->count('logs.data', 1)
            ->where('logs.data.0.id', $target->id));
});

it('rejects a reversed date range', function () {
    $this->actingAs(User::factory()->superadmin()->create())
        ->get(route('supply-inventory-logs.index', ['from' => '2026-07-28', 'to' => '2026-07-27']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('SupplyInventory/Logs', false)
            ->where('filterErrors.to', 'La fecha "Hasta" no puede ser anterior a "Desde".'));
});

it('keeps the other filters and the typed dates when the date range is reversed', function () {
    // Sin redirect: branch y las fechas escritas sobreviven al fallo de "to".
    // Una prueba que solo revise el mensaje de error no habria detectado que
    // el redirect de $request->validate() los borraba a todos.
    $branch = Branch::factory()->create();

    $this->actingAs(User::factory()->superadmin()->create())
        ->get(route('supply-inventory-logs.index', ['branch' => $branch->id, 'from' => '2026-07-28', 'to' => '2026-07-27']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('SupplyInventory/Logs', false)
            ->where('filters.branch', $branch->id)
            ->where('filters.from', '2026-07-28')
            ->where('filters.to', '2026-07-27')
            ->where('filterErrors.to', 'La fecha "Hasta" no puede ser anterior a "Desde".'));
});

it('sends the filter options the screen needs', function () {
    $manager = User::factory()->superadmin()->create(['name' => 'Ana']);
    Branch::factory()->create(['name' => 'Centro']);
    Supply::factory()->container(100, 0)->create(['name' => 'Envase 100ml']);

    $this->actingAs($manager)->get(route('supply-inventory-logs.index'))
        ->assertInertia(fn ($page) => $page
            ->has('branches')->has('supplies')->has('users')->has('today')
            ->where('users.0.name', 'Ana'));
});
```

- [ ] **Step 2: Corre la prueba y confirma que falla**

Run: `php artisan test tests/Feature/SupplyInventoryLogFilterTest.php`
Expected: FAIL — no hay filtros ni props de opciones.

- [ ] **Step 3: Reescribe `SupplyInventoryLogController::index()`**

```php
<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Supply;
use App\Models\SupplyInventoryLog;
use App\Models\User;
use App\Support\BusinessDay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

class SupplyInventoryLogController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', SupplyInventoryLog::class);

        // Ver la nota de permisos/validacion de Task 11: sin $request->validate(),
        // que redirige y pierde los demas filtros en cualquier GET de Inertia.
        $validator = Validator::make($request->query(), [
            'branch' => ['nullable', 'integer'],
            'supply' => ['nullable', 'integer'],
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
        $supplyId = (int) ($valid('supply') ?? 0);
        $userId = (int) ($valid('user') ?? 0);
        [$from, $to] = BusinessDay::range($valid('from'), $valid('to'));

        $logs = SupplyInventoryLog::query()
            ->with(['user:id,name', 'item.branch:id,name', 'item.supply:id,name'])
            ->when($branchId > 0, fn ($q) => $q->whereHas('item', fn ($i) => $i->where('branch_id', $branchId)))
            ->when($supplyId > 0, fn ($q) => $q->whereHas('item', fn ($i) => $i->where('supply_id', $supplyId)))
            ->when($userId > 0, fn ($q) => $q->where('supply_inventory_logs.user_id', $userId))
            ->when($from !== null, fn ($q) => $q->where('supply_inventory_logs.created_at', '>=', $from))
            ->when($to !== null, fn ($q) => $q->where('supply_inventory_logs.created_at', '<=', $to))
            ->latest('supply_inventory_logs.created_at')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (SupplyInventoryLog $log) => [
                'id' => $log->id,
                'user' => $log->user?->name ?? 'Usuario eliminado',
                'branch' => $log->item->branch?->name ?? 'Sucursal eliminada',
                'supply' => $log->item->supply?->name ?? 'Insumo eliminado',
                'quantity_before' => (float) $log->quantity_before,
                'quantity_after' => (float) $log->quantity_after,
                'note' => $log->note,
                'created_at' => $log->created_at->toIso8601String(),
            ]);

        return Inertia::render('SupplyInventory/Logs', [
            'logs' => $logs,
            'filters' => [
                'branch' => $branchId ?: null,
                'supply' => $supplyId ?: null,
                'user' => $userId ?: null,
                'from' => $request->query('from') ?: null,
                'to' => $request->query('to') ?: null,
            ],
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'supplies' => Supply::orderBy('name')->get(['id', 'name']),
            'users' => User::query()->active()->orderBy('name')->get(['id', 'name']),
            'today' => BusinessDay::today(),
            'filterErrors' => Inertia::always(
                collect($fieldErrors->messages())->map(fn (array $messages) => $messages[0])->all()
            ),
        ]);
    }
}
```

- [ ] **Step 4: Agrega la barra a `SupplyInventory/Logs.jsx`**

Importa `LogFilters` y `CardContent` desde `@/Components/ui/card`, cambia la firma a `Logs({ logs, filters, branches, supplies, users, today, filterErrors })` e inserta la barra dentro del `Card`, antes del bloque condicional de la tabla:

```jsx
                <CardContent className="p-6 pb-0">
                    <LogFilters
                        routeName="supply-inventory-logs.index"
                        only={['logs', 'filters']}
                        filters={filters}
                        today={today}
                        errors={filterErrors}
                        selects={[
                            { key: 'branch', label: 'Filtrar por sucursal', allLabel: 'Todas las sucursales', options: branches },
                            { key: 'supply', label: 'Filtrar por insumo', allLabel: 'Todos los insumos', options: supplies },
                            { key: 'user', label: 'Filtrar por usuario', allLabel: 'Todos los usuarios', options: users },
                        ]}
                    />
                </CardContent>
```

Envuelve la tabla en `<div className="mt-4 overflow-x-auto">` (hoy es `overflow-x-auto` a secas) para que respire debajo de los filtros, igual que en `Inventory/Logs`. Y cambia el texto del `EmptyState` a: *"Todavía no se registraron movimientos con estos filtros."*

- [ ] **Step 5: Corre las pruebas y compila**

Run: `php artisan test tests/Feature/SupplyInventoryLogFilterTest.php`
Expected: PASS.

Run: `npm run build`
Expected: build limpio.

- [ ] **Step 6: Corre la suite completa**

Run: `php artisan test`
Expected: verde.

Verifica a mano en las dos pantallas de Movimientos: el botón **Hoy** llena ambas fechas y filtra el día correcto (prueba después de las 7 p.m., que es cuando el sesgo de UTC aparecía); un rango invertido muestra el mensaje en rojo en vez de una lista vacía; el filtro de usuario lista a todos los activos.

- [ ] **Step 7: Commit**

```bash
./vendor/bin/pint --dirty
git add app/Http/Controllers/SupplyInventoryLogController.php resources/js/Pages/SupplyInventory/Logs.jsx tests/Feature/SupplyInventoryLogFilterTest.php
git commit -m "feat: filter supply movements by branch, supply, user and date"
```

---

## Verificación final

Después de la Task 12, antes de la revisión de rama:

- [ ] `php artisan test` — suite completa verde.
- [ ] `./vendor/bin/pint --test` — sin diferencias de estilo.
- [ ] `npm run build` — sin advertencias.
- [ ] `php artisan migrate:fresh --seed` sobre una base limpia — los tres medios existen, las dos ventas de demo tienen pagos y la segunda muestra el recargo del datáfono.
- [ ] Recorrido manual completo: crear un medio con recargo fijo → vender con pago dividido → cerrar turno → revisar el arqueo → filtrar movimientos por hoy.

## Fuera de alcance (confirmado en el spec)

Impresión térmica de la tirilla; facturación electrónica DIAN; métricas del dashboard de vendedor; los centavos en `formatCurrency`; y corregir el sesgo de huso horario en cálculos de "hoy" preexistentes fuera de estos filtros.
