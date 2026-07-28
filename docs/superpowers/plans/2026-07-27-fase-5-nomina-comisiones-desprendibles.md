# Fase 5 — Nómina, Comisiones, Desprendibles e Informes: Plan de Implementación

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Que el sistema calcule cuánto se le debe a cada vendedor cada mes, permita marcar el pago con ajuste justificado, y deje un historial con desprendible en PDF e informe en Excel.

**Architecture:** Un perfil de compensación por vendedor (`compensation_profiles` + `commission_tiers`) define su esquema. `App\Support\PayCycle` delimita el mes calendario en hora de Bogotá; `App\Support\Earnings` es una función pura que convierte perfil + ventas en un total y un desglose de conceptos. Al pagar, `RegisterPayrollPayment` recalcula en el servidor y congela el resultado en `payroll_payments`, de donde salen el desprendible y el informe.

**Tech Stack:** Laravel 13 · PHP 8.3 · Inertia 2 · React 19 (JSX, no TSX) · Tailwind · shadcn/ui · Pest 4 · dompdf · maatwebsite/excel.

**Spec:** `docs/superpowers/specs/2026-07-27-fase-5-nomina-comisiones-desprendibles-design.md`

## Global Constraints

Estas reglas aplican a **todas** las tareas. No se repiten en cada una.

- **Español de Colombia, tuteo, nunca voseo.** Todo el copy visible: etiquetas, mensajes de validación, títulos, mensajes flash.
- **URLs en español, nombres de ruta en inglés.** `/nomina` → `payroll.index`. Igual que `medios-de-pago` → `payment-methods`.
- **Rejillas con container queries, nunca con viewport.** Envuelve en `<div className="@container">` y usa `@md:`/`@2xl:`, no `sm:`/`lg:`. El sidebar de 17rem hace que los breakpoints de viewport mientan sobre el ancho real y recorten los montos. Mira `resources/js/Pages/Shifts/Show.jsx` para el patrón ya aplicado.
- **JSX, no TSX.** El proyecto no usa TypeScript en el frontend.
- **Atributos PHP para la configuración de Eloquent:** `#[Fillable([...])]` sobre la clase, `casts()` como método protegido. No uses las propiedades `$fillable` / `$casts`.
- **Las Actions (`app/Actions`) son solo escritura.** Los cálculos de lectura viven en modelos (como `Shift::paymentBreakdown()`) o en `app/Support`.
- **El servidor calcula el dinero.** Ningún monto autoritativo llega desde el navegador.
- **`round($x, 2)` de PHP** para todo monto derivado.
- **Zona horaria:** `config('aroma.timezone')` = `America/Bogota`. La app sigue en UTC; nunca la cambies.
- **Las migraciones nuevas llevan timestamp posterior a `2026_07_27_120400`.**
- **Pruebas con Pest.** `tests/Feature` para lo que toca base de datos o HTTP; `tests/Unit` para lo puro (y ahí hay que declarar `uses(TestCase::class);` a mano, como en `tests/Unit/BusinessDayTest.php`).
- **Correr una prueba:** `php artisan test --filter=NombreDeLaPrueba`. Toda la suite: `php artisan test`.
- **Commits frecuentes**, uno por tarea como mínimo, en español, con `Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>` al final.

## Estructura de archivos

| Archivo | Responsabilidad | Tarea |
|---|---|---|
| `app/Enums/CompensationType.php` | Esquema del vendedor: comisión o salario fijo | 1 |
| `app/Enums/CommissionType.php` | Tipo de tope: porcentual o fijo | 1 |
| `app/Support/PayCycle.php` | Límites, etiqueta y aritmética de un ciclo `'YYYY-MM'` | 1 |
| `app/Models/CompensationProfile.php` | Esquema de un vendedor | 2 |
| `app/Models/CommissionTier.php` | Un tope con su premio | 2 |
| `app/Models/PayrollPayment.php` | Un pago congelado, con folio y anulación | 2 |
| `app/Support/Earnings.php` | Liquidación pura: perfil + ventas → total y desglose | 3 |
| `app/Models/Sale.php` | Gana `subtotalsByUser()` | 4 |
| `app/Policies/CompensationProfilePolicy.php` | Quién configura esquemas | 5 |
| `app/Policies/PayrollPaymentPolicy.php` | Quién liquida, anula, exporta y ve qué | 5 |
| `app/Actions/SaveCompensationProfile.php` | Guarda perfil y reemplaza sus topes | 6 |
| `app/Http/Controllers/CompensationProfileController.php` | Pantalla y guardado del esquema | 6 |
| `app/Http/Controllers/PayrollController.php` | Pantalla de nómina por ciclo | 7 |
| `app/Actions/RegisterPayrollPayment.php` | Recalcula, valida y congela el pago | 8 |
| `app/Http/Controllers/PayrollPaymentController.php` | Registrar pago e historial | 8, 10 |
| `app/Actions/VoidPayrollPayment.php` | Anula con autor, fecha y motivo | 9 |
| `app/Http/Controllers/PayrollPaymentVoidController.php` | Ruta de anulación | 9 |
| `app/Support/Branding.php` | Nombre, NIT y logo del negocio | 11 |
| `app/Http/Controllers/PayStubController.php` | Desprendible en PDF | 12 |
| `resources/views/pdf/pay-stub.blade.php` | Maqueta del desprendible | 12 |
| `app/Exports/PayrollReportExport.php` + hojas | Informe en Excel | 13 |
| `app/Http/Controllers/PayrollExportController.php` | Descarga del informe | 13 |
| `resources/js/Pages/Payroll/Compensation.jsx` | Formulario del esquema | 6 |
| `resources/js/Pages/Payroll/Index.jsx` | Nómina del ciclo | 7 |
| `resources/js/Components/PayrollPayDialog.jsx` | Diálogo de pago con ajuste | 8 |
| `resources/js/Pages/PayrollPayments/Index.jsx` | Historial | 10 |
| `resources/js/Components/EarningsWidget.jsx` | Widget del vendedor | 14 |

---

## Task 1: Enums y `PayCycle`

**Files:**
- Create: `app/Enums/CompensationType.php`
- Create: `app/Enums/CommissionType.php`
- Create: `app/Support/PayCycle.php`
- Test: `tests/Unit/CompensationEnumsTest.php`
- Test: `tests/Unit/PayCycleTest.php`

**Interfaces:**
- Consumes: `config('aroma.timezone')` (ya existe, vale `America/Bogota`).
- Produces:
  - `CompensationType::Commission` (`'comision'`), `CompensationType::Fixed` (`'salario_fijo'`), con `label(): string`, `tone(): string`, `static options(): array`.
  - `CommissionType::Percent` (`'porcentual'`), `CommissionType::Fixed` (`'fijo'`), con `label(): string`, `static options(): array`.
  - `PayCycle::bounds(string $cycle): array{0: CarbonImmutable, 1: CarbonImmutable}`
  - `PayCycle::current(): string`, `PayCycle::lastClosed(): string`, `PayCycle::isClosed(string $cycle): bool`
  - `PayCycle::label(string $cycle): string`, `PayCycle::shift(string $cycle, int $months): string`
  - `PayCycle::range(string $from, string $to): array<int, string>`

- [x] **Step 1: Escribe las pruebas de los enums**

`tests/Unit/CompensationEnumsTest.php`:

```php
<?php

use App\Enums\CommissionType;
use App\Enums\CompensationType;

it('labels every compensation type', function () {
    expect(CompensationType::Commission->label())->toBe('Comisión')
        ->and(CompensationType::Fixed->label())->toBe('Salario fijo');
});

it('shapes compensation types for a select', function () {
    expect(CompensationType::options())->toBe([
        ['value' => 'comision', 'label' => 'Comisión'],
        ['value' => 'salario_fijo', 'label' => 'Salario fijo'],
    ]);
});

it('labels every commission type', function () {
    expect(CommissionType::Percent->label())->toBe('Porcentual')
        ->and(CommissionType::Fixed->label())->toBe('Fijo');
});

it('shapes commission types for a select', function () {
    expect(CommissionType::options())->toBe([
        ['value' => 'porcentual', 'label' => 'Porcentual'],
        ['value' => 'fijo', 'label' => 'Fijo'],
    ]);
});
```

- [x] **Step 2: Corre las pruebas y verifica que fallan**

Run: `php artisan test --filter=CompensationEnumsTest`
Expected: FAIL con `Class "App\Enums\CompensationType" not found`.

- [x] **Step 3: Escribe los dos enums**

`app/Enums/CompensationType.php`:

```php
<?php

namespace App\Enums;

enum CompensationType: string
{
    case Commission = 'comision';
    case Fixed = 'salario_fijo';

    public function label(): string
    {
        return match ($this) {
            self::Commission => 'Comisión',
            self::Fixed => 'Salario fijo',
        };
    }

    /** Token de color semantico, igual que Role::tone(). */
    public function tone(): string
    {
        return match ($this) {
            self::Commission => 'info',
            self::Fixed => 'primary',
        };
    }

    /** @return array<int, array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(
            fn (self $type): array => ['value' => $type->value, 'label' => $type->label()],
            self::cases(),
        );
    }
}
```

`app/Enums/CommissionType.php`:

```php
<?php

namespace App\Enums;

/**
 * Como se premia un tope de ventas.
 *
 * Repite los valores de SurchargeType a proposito en vez de reutilizarlo:
 * un recargo es un costo que el negocio le cobra al cliente y una comision
 * es dinero que el negocio le paga a un empleado. Compartir el enum ataria
 * dos conceptos que hoy coinciden por casualidad.
 */
enum CommissionType: string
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

    /** @return array<int, array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(
            fn (self $type): array => ['value' => $type->value, 'label' => $type->label()],
            self::cases(),
        );
    }
}
```

- [x] **Step 4: Corre las pruebas de los enums**

Run: `php artisan test --filter=CompensationEnumsTest`
Expected: PASS (4 pruebas).

- [x] **Step 5: Escribe la prueba de `PayCycle`**

`tests/Unit/PayCycleTest.php`:

```php
<?php

use App\Support\PayCycle;
use Tests\TestCase;

uses(TestCase::class);

it('bounds a cycle with the UTC instants of that month in Bogota', function () {
    [$from, $to] = PayCycle::bounds('2026-07');

    // Bogota es UTC-5: julio arranca a las 05:00 UTC del dia 1 y termina
    // cinco horas despues de la medianoche local del 31.
    expect($from->toDateTimeString())->toBe('2026-07-01 05:00:00')
        ->and($to->toDateTimeString())->toBe('2026-08-01 04:59:59');
});

it('reports the current cycle in the business timezone, not UTC', function () {
    // 2026-08-01 02:00 UTC sigue siendo 31 de julio en Bogota.
    $this->travelTo('2026-08-01 02:00:00');

    expect(PayCycle::current())->toBe('2026-07');
});

it('reports the last closed cycle', function () {
    $this->travelTo('2026-08-05 15:00:00');

    expect(PayCycle::lastClosed())->toBe('2026-07');
});

it('does not skip a month when today has no equivalent in the previous one', function () {
    // Sin normalizar al primero del mes, restarle un mes al 31 de marzo cae
    // en el 3 de marzo y lastClosed devolveria marzo en vez de febrero.
    $this->travelTo('2026-03-31 15:00:00');

    expect(PayCycle::lastClosed())->toBe('2026-02');
});

it('knows which cycles are closed', function () {
    $this->travelTo('2026-08-05 15:00:00');

    expect(PayCycle::isClosed('2026-07'))->toBeTrue()
        ->and(PayCycle::isClosed('2026-08'))->toBeFalse()
        ->and(PayCycle::isClosed('2026-09'))->toBeFalse();
});

it('labels a cycle in Spanish with a capital initial', function () {
    expect(PayCycle::label('2026-07'))->toBe('Julio 2026')
        ->and(PayCycle::label('2026-12'))->toBe('Diciembre 2026');
});

it('shifts a cycle by whole months across a year boundary', function () {
    expect(PayCycle::shift('2026-01', -1))->toBe('2025-12')
        ->and(PayCycle::shift('2026-07', -11))->toBe('2025-08')
        ->and(PayCycle::shift('2026-11', 2))->toBe('2027-01');
});

it('lists every cycle in an inclusive range', function () {
    expect(PayCycle::range('2026-05', '2026-07'))->toBe(['2026-05', '2026-06', '2026-07'])
        ->and(PayCycle::range('2026-07', '2026-07'))->toBe(['2026-07'])
        ->and(PayCycle::range('2026-08', '2026-07'))->toBe([]);
});
```

- [x] **Step 6: Corre la prueba y verifica que falla**

Run: `php artisan test --filter=PayCycleTest`
Expected: FAIL con `Class "App\Support\PayCycle" not found`.

- [x] **Step 7: Escribe `PayCycle`**

`app/Support/PayCycle.php`:

```php
<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Un ciclo de nomina es un mes calendario en el huso del negocio,
 * identificado con la cadena 'YYYY-MM'.
 *
 * Lo delimita el calendario, no la fecha de pago: que el empleador liquide
 * el 3 o el 20 del mes siguiente no mueve el corte. Hermano de BusinessDay,
 * que hace lo mismo para un rango de dias.
 */
class PayCycle
{
    public const FORMAT = 'Y-m';

    /**
     * Los instantes UTC que delimitan el ciclo en el huso del negocio.
     *
     * No cambiamos el huso de la aplicacion: una venta de las 11:50 p.m. del
     * 31 de julio en Bogota esta guardada como 2026-08-01 04:50 UTC, y
     * recortando por fecha plana se le pagaria al vendedor un mes tarde.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function bounds(string $cycle): array
    {
        $start = self::parse($cycle);

        return [$start->utc(), $start->endOfMonth()->utc()];
    }

    public static function current(): string
    {
        return CarbonImmutable::now(config('aroma.timezone'))->format(self::FORMAT);
    }

    public static function lastClosed(): string
    {
        return self::shift(self::current(), -1);
    }

    /**
     * Un ciclo esta cerrado cuando ya paso por completo.
     *
     * La comparacion de cadenas alcanza porque 'YYYY-MM' esta rellenado con
     * ceros: '2026-07' < '2026-08' y '2025-12' < '2026-01' ordenan bien.
     */
    public static function isClosed(string $cycle): bool
    {
        return $cycle < self::current();
    }

    public static function label(string $cycle): string
    {
        return Str::ucfirst(self::parse($cycle)->locale('es')->isoFormat('MMMM YYYY'));
    }

    /**
     * Corre un ciclo la cantidad de meses indicada, hacia adelante o atras.
     *
     * parse() normaliza al primero del mes antes de sumar: restarle un mes al
     * 31 de marzo cae en el 3 de marzo y devolveria el ciclo del que salio.
     */
    public static function shift(string $cycle, int $months): string
    {
        return self::parse($cycle)->addMonths($months)->format(self::FORMAT);
    }

    /**
     * Todos los ciclos entre dos extremos, inclusive. Vacio si estan al reves.
     *
     * @return array<int, string>
     */
    public static function range(string $from, string $to): array
    {
        $cycles = [];
        $cursor = self::parse($from);
        $end = self::parse($to);

        while ($cursor <= $end) {
            $cycles[] = $cursor->format(self::FORMAT);
            $cursor = $cursor->addMonth();
        }

        return $cycles;
    }

    private static function parse(string $cycle): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $cycle.'-01 00:00:00',
            config('aroma.timezone'),
        )->startOfMonth();
    }
}
```

- [x] **Step 8: Corre la prueba de `PayCycle`**

Run: `php artisan test --filter=PayCycleTest`
Expected: PASS (8 pruebas).

- [x] **Step 9: Commit**

```bash
git add app/Enums/CompensationType.php app/Enums/CommissionType.php app/Support/PayCycle.php tests/Unit/CompensationEnumsTest.php tests/Unit/PayCycleTest.php
git commit -m "feat: agrega los enums de compensacion y el ciclo de nomina

PayCycle delimita el mes calendario en hora de Bogota y normaliza al
primero del mes antes de restar, para que un 31 de marzo no salte
febrero por completo.

Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>"
```

---

## Task 2: Migraciones, modelos y factories

**Files:**
- Create: `database/migrations/2026_07_27_130100_create_compensation_profiles_table.php`
- Create: `database/migrations/2026_07_27_130200_create_commission_tiers_table.php`
- Create: `database/migrations/2026_07_27_130300_create_payroll_payments_table.php`
- Create: `app/Models/CompensationProfile.php`, `app/Models/CommissionTier.php`, `app/Models/PayrollPayment.php`
- Create: `database/factories/CompensationProfileFactory.php`, `database/factories/CommissionTierFactory.php`, `database/factories/PayrollPaymentFactory.php`
- Modify: `app/Models/User.php` (agrega la relación `compensationProfile()`)
- Test: `tests/Feature/PayrollModelTest.php`

**Interfaces:**
- Consumes: `CompensationType`, `CommissionType` de la Tarea 1.
- Produces:
  - `CompensationProfile` con `user(): BelongsTo`, `tiers(): HasMany` (ordenada por `threshold_amount`), campos `type`, `base_salary`, `commission_rate`, `tier_type`, `shows_widget`.
  - `CommissionTier` con `profile(): BelongsTo`, campos `threshold_amount`, `reward_value`.
  - `PayrollPayment` con `user()`, `paidBy()`, `voidedBy()`, `folio(): string`, `difference(): float`, `isVoided(): bool`, scope `live()`.
  - `User::compensationProfile(): HasOne`.

- [x] **Step 1: Escribe la prueba de los modelos**

`tests/Feature/PayrollModelTest.php`:

```php
<?php

use App\Enums\CommissionType;
use App\Enums\CompensationType;
use App\Models\CommissionTier;
use App\Models\CompensationProfile;
use App\Models\PayrollPayment;
use App\Models\User;

it('pads the folio to six digits', function () {
    $payment = PayrollPayment::factory()->create();

    expect($payment->folio())->toBe('DP-'.str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT))
        ->and($payment->folio())->toHaveLength(9);
});

it('derives the difference between paid and calculated', function () {
    $discounted = PayrollPayment::factory()->create([
        'calculated_amount' => 1650000,
        'paid_amount' => 1600000,
    ]);

    $bonus = PayrollPayment::factory()->create([
        'calculated_amount' => 1000000,
        'paid_amount' => 1050000,
    ]);

    expect($discounted->difference())->toBe(-50000.0)
        ->and($bonus->difference())->toBe(50000.0);
});

it('keeps voided payments out of the live scope but not out of the table', function () {
    $live = PayrollPayment::factory()->create();
    $voided = PayrollPayment::factory()->voided()->create();

    expect(PayrollPayment::live()->pluck('id')->all())->toBe([$live->id])
        ->and(PayrollPayment::count())->toBe(2)
        ->and($voided->isVoided())->toBeTrue()
        ->and($live->isVoided())->toBeFalse();
});

it('returns tiers ordered by threshold no matter the insertion order', function () {
    $profile = CompensationProfile::factory()->fixed()->create();

    CommissionTier::factory()->for($profile, 'profile')->create(['threshold_amount' => 15000000]);
    CommissionTier::factory()->for($profile, 'profile')->create(['threshold_amount' => 10000000]);

    expect($profile->tiers()->pluck('threshold_amount')->map(fn ($v) => (float) $v)->all())
        ->toBe([10000000.0, 15000000.0]);
});

it('links a seller to a single profile and drops its tiers with it', function () {
    $seller = User::factory()->create();
    $profile = CompensationProfile::factory()->fixed()->for($seller)->create();
    CommissionTier::factory()->for($profile, 'profile')->create();

    expect($seller->fresh()->compensationProfile->id)->toBe($profile->id);

    $profile->delete();

    expect(CommissionTier::count())->toBe(0);
});

it('casts the frozen breakdown back into an array', function () {
    $payment = PayrollPayment::factory()->create([
        'breakdown' => [['concepto' => 'Salario base', 'detalle' => null, 'monto' => 1400000.0]],
    ]);

    expect($payment->fresh()->breakdown)->toBe([
        ['concepto' => 'Salario base', 'detalle' => null, 'monto' => 1400000.0],
    ]);
});

it('casts the enums on both models', function () {
    $profile = CompensationProfile::factory()->fixed()->create(['tier_type' => CommissionType::Fixed]);
    $payment = PayrollPayment::factory()->create(['compensation_type' => CompensationType::Commission]);

    expect($profile->fresh()->type)->toBe(CompensationType::Fixed)
        ->and($profile->fresh()->tier_type)->toBe(CommissionType::Fixed)
        ->and($payment->fresh()->compensation_type)->toBe(CompensationType::Commission);
});
```

- [x] **Step 2: Corre la prueba y verifica que falla**

Run: `php artisan test --filter=PayrollModelTest`
Expected: FAIL con `Class "App\Models\PayrollPayment" not found`.

- [x] **Step 3: Escribe las tres migraciones**

`database/migrations/2026_07_27_130100_create_compensation_profiles_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compensation_profiles', function (Blueprint $table): void {
            $table->id();
            // Unica: un vendedor tiene a lo sumo un esquema vigente. No tener
            // ninguno es un estado valido y visible ("Sin configurar").
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->decimal('base_salary', 12, 2)->default(0);
            $table->decimal('commission_rate', 5, 2)->nullable();
            $table->string('tier_type')->nullable();
            $table->boolean('shows_widget')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('compensation_profiles');
    }
};
```

`database/migrations/2026_07_27_130200_create_commission_tiers_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commission_tiers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('compensation_profile_id')->constrained()->cascadeOnDelete();
            $table->decimal('threshold_amount', 14, 2);
            // Porcentaje si el perfil es de topes porcentuales, pesos si es de
            // topes fijos. El perfil manda: dos columnas separadas dejarian
            // una siempre nula y no impedirian llenar la equivocada.
            $table->decimal('reward_value', 12, 2);
            $table->timestamps();

            $table->index('compensation_profile_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_tiers');
    }
};
```

`database/migrations/2026_07_27_130300_create_payroll_payments_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_payments', function (Blueprint $table): void {
            $table->id();
            // Restrict, no cascade: borrar un usuario no puede llevarse la
            // constancia de lo que se le pago.
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('cycle', 7);

            // El esquema aplicado queda congelado junto con su resultado:
            // reimprimir el desprendible de marzo en diciembre tiene que dar
            // el mismo papel aunque el esquema haya cambiado tres veces.
            $table->string('compensation_type');
            $table->decimal('sales_total', 14, 2);
            $table->decimal('base_salary', 12, 2);
            $table->decimal('commission_total', 12, 2);
            $table->decimal('calculated_amount', 12, 2);
            $table->decimal('paid_amount', 12, 2);
            $table->json('breakdown');
            $table->text('note')->nullable();

            $table->timestamp('paid_at');
            $table->foreignId('paid_by_id')->constrained('users')->restrictOnDelete();

            // Un pago no se borra: se anula, que es un estado con autor, fecha
            // y motivo. La fila sigue siendo visible e imprimible a proposito.
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('void_reason')->nullable();

            $table->timestamps();

            // Sin unique(user_id, cycle): la regla real es un pago *vigente*
            // por vendedor y ciclo, y un indice no distingue un pago anulado
            // de uno vivo. Con el, un ciclo anulado no se podria volver a
            // pagar. La impone RegisterPayrollPayment en su transaccion.
            $table->index(['user_id', 'cycle']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_payments');
    }
};
```

- [x] **Step 4: Escribe los tres modelos y la relación en `User`**

`app/Models/CompensationProfile.php`:

```php
<?php

namespace App\Models;

use App\Enums\CommissionType;
use App\Enums\CompensationType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'type', 'base_salary', 'commission_rate', 'tier_type', 'shows_widget'])]
class CompensationProfile extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'type' => CompensationType::class,
            'tier_type' => CommissionType::class,
            'base_salary' => 'decimal:2',
            'commission_rate' => 'decimal:2',
            'shows_widget' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Los topes, siempre de menor a mayor.
     *
     * El orden va en la relacion y no en cada consumidor: el calculo
     * acumulativo y la pantalla dependen de el, y dejarselo a quien llame es
     * dejar que uno de los dos se olvide.
     */
    public function tiers(): HasMany
    {
        return $this->hasMany(CommissionTier::class)->orderBy('threshold_amount');
    }
}
```

`app/Models/CommissionTier.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['compensation_profile_id', 'threshold_amount', 'reward_value'])]
class CommissionTier extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'threshold_amount' => 'decimal:2',
            'reward_value' => 'decimal:2',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(CompensationProfile::class, 'compensation_profile_id');
    }
}
```

`app/Models/PayrollPayment.php`:

```php
<?php

namespace App\Models;

use App\Enums\CompensationType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id', 'cycle', 'compensation_type', 'sales_total', 'base_salary',
    'commission_total', 'calculated_amount', 'paid_amount', 'breakdown',
    'note', 'paid_at', 'paid_by_id', 'voided_at', 'voided_by_id', 'void_reason',
])]
class PayrollPayment extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'compensation_type' => CompensationType::class,
            'sales_total' => 'decimal:2',
            'base_salary' => 'decimal:2',
            'commission_total' => 'decimal:2',
            'calculated_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'breakdown' => 'array',
            'paid_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    /**
     * Conserva el ".0" de los montos enteros del desglose.
     *
     * Sin este flag, json_encode escribe un float de valor entero como
     * entero (1400000.0 -> 1400000) y al releerlo vuelve como int. El
     * desglose quedaria con montos de tipo mixto segun tengan o no
     * centavos, y no seria identico a lo que calculo Earnings.
     */
    protected function getJsonCastFlags($key): int
    {
        return parent::getJsonCastFlags($key) | JSON_PRESERVE_ZERO_FRACTION;
    }

    /**
     * El numero que lee un humano en el papel.
     *
     * Derivado del id: es unico por construccion, no necesita secuencia
     * propia, no tiene condicion de carrera y no puede desincronizarse.
     */
    public function folio(): string
    {
        return 'DP-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Lo que se pago de mas o de menos respecto de lo calculado.
     *
     * No se guarda: las dos entradas ya estan congeladas, asi que
     * almacenarla solo crearia un segundo lugar donde puede estar mal.
     */
    public function difference(): float
    {
        return round((float) $this->paid_amount - (float) $this->calculated_amount, 2);
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    /** @param Builder<PayrollPayment> $query */
    public function scopeLive(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by_id');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by_id');
    }
}
```

En `app/Models/User.php`: agrega `use Illuminate\Database\Eloquent\Relations\HasOne;` a los imports y este método justo después de `branch()`:

```php
    public function compensationProfile(): HasOne
    {
        return $this->hasOne(CompensationProfile::class);
    }
```

- [x] **Step 5: Escribe las tres factories**

`database/factories/CompensationProfileFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Enums\CommissionType;
use App\Enums\CompensationType;
use App\Models\CompensationProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CompensationProfile> */
class CompensationProfileFactory extends Factory
{
    protected $model = CompensationProfile::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => CompensationType::Commission,
            'base_salary' => 0,
            'commission_rate' => 3,
            'tier_type' => null,
            'shows_widget' => true,
        ];
    }

    public function commission(float $rate = 3): static
    {
        return $this->state(fn (): array => [
            'type' => CompensationType::Commission,
            'base_salary' => 0,
            'commission_rate' => $rate,
            'tier_type' => null,
        ]);
    }

    public function fixed(float $baseSalary = 1400000, ?CommissionType $tierType = CommissionType::Fixed): static
    {
        return $this->state(fn (): array => [
            'type' => CompensationType::Fixed,
            'base_salary' => $baseSalary,
            'commission_rate' => null,
            'tier_type' => $tierType,
        ]);
    }

    public function hidden(): static
    {
        return $this->state(fn (): array => ['shows_widget' => false]);
    }
}
```

`database/factories/CommissionTierFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\CommissionTier;
use App\Models\CompensationProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CommissionTier> */
class CommissionTierFactory extends Factory
{
    protected $model = CommissionTier::class;

    public function definition(): array
    {
        return [
            'compensation_profile_id' => CompensationProfile::factory(),
            'threshold_amount' => 10000000,
            'reward_value' => 100000,
        ];
    }
}
```

`database/factories/PayrollPaymentFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Enums\CompensationType;
use App\Models\PayrollPayment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PayrollPayment> */
class PayrollPaymentFactory extends Factory
{
    protected $model = PayrollPayment::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'cycle' => '2026-07',
            'compensation_type' => CompensationType::Fixed,
            'sales_total' => 15000000,
            'base_salary' => 1400000,
            'commission_total' => 250000,
            'calculated_amount' => 1650000,
            'paid_amount' => 1650000,
            'breakdown' => [
                ['concepto' => 'Salario base', 'detalle' => null, 'monto' => 1400000.0],
                ['concepto' => 'Tope alcanzado', 'detalle' => 'Ventas ≥ $10.000.000', 'monto' => 100000.0],
                ['concepto' => 'Tope alcanzado', 'detalle' => 'Ventas ≥ $15.000.000', 'monto' => 150000.0],
            ],
            'note' => null,
            'paid_at' => now(),
            'paid_by_id' => User::factory(),
        ];
    }

    public function voided(string $reason = 'Monto equivocado'): static
    {
        return $this->state(fn (): array => [
            'voided_at' => now(),
            'voided_by_id' => User::factory(),
            'void_reason' => $reason,
        ]);
    }
}
```

- [x] **Step 6: Corre las migraciones y la prueba**

```bash
php artisan migrate
php artisan test --filter=PayrollModelTest
```

Expected: las migraciones corren sin error y las 7 pruebas pasan.

- [x] **Step 7: Commit**

```bash
git add database/migrations app/Models database/factories tests/Feature/PayrollModelTest.php
git commit -m "feat: agrega las tablas y modelos de nomina

payroll_payments guarda el esquema aplicado junto al resultado para que
un desprendible reimpreso no cambie de contenido. Sin unique(user_id,
cycle) a proposito: la regla es un pago vigente por ciclo, y un indice
no distingue un pago anulado de uno vivo.

Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>"
```

---

## Task 3: `Earnings` — la aritmética de la liquidación

**Files:**
- Create: `app/Support/Earnings.php`
- Test: `tests/Unit/EarningsTest.php`

**Interfaces:**
- Consumes: `CompensationProfile`, `CommissionTier` (Tarea 2), `CompensationType`, `CommissionType` (Tarea 1).
- Produces: `Earnings::for(CompensationProfile $profile, float $salesTotal): array` con las claves `sales_total`, `base_salary`, `commission_total`, `total` (todas `float`) y `breakdown` (`array<int, array{concepto: string, detalle: ?string, monto: float}>`).
- **Precondición:** `$profile` debe llegar con la relación `tiers` cargada (`->with('tiers')` o `setRelation`). `Earnings` no consulta la base de datos.

- [x] **Step 1: Escribe la prueba del cálculo**

Es la prueba más importante de la fase: fija la aritmética del dinero. No toca la base de datos — los modelos se arman en memoria con `setRelation`, que es lo que prueba que la clase es pura.

`tests/Unit/EarningsTest.php`:

```php
<?php

use App\Enums\CommissionType;
use App\Enums\CompensationType;
use App\Models\CommissionTier;
use App\Models\CompensationProfile;
use App\Support\Earnings;

/**
 * Arma un perfil en memoria, sin tocar la base de datos: si esta funcion
 * llegara a necesitar una conexion, Earnings dejo de ser pura.
 *
 * @param  array<int, array{0: float, 1: float}>  $tiers  pares [tope, premio]
 */
function profile(CompensationType $type, array $attributes = [], array $tiers = []): CompensationProfile
{
    $profile = new CompensationProfile([...['type' => $type], ...$attributes]);

    $profile->setRelation('tiers', collect($tiers)->map(fn (array $tier) => new CommissionTier([
        'threshold_amount' => $tier[0],
        'reward_value' => $tier[1],
    ])));

    return $profile;
}

it('pays a pure commission on the whole sales total', function () {
    $result = Earnings::for(profile(CompensationType::Commission, ['commission_rate' => 3]), 15000000);

    expect($result['base_salary'])->toBe(0.0)
        ->and($result['commission_total'])->toBe(450000.0)
        ->and($result['total'])->toBe(450000.0)
        ->and($result['breakdown'])->toHaveCount(1)
        ->and($result['breakdown'][0]['concepto'])->toBe('Comisión sobre ventas')
        ->and($result['breakdown'][0]['detalle'])->toBe('3,00% sobre $15.000.000');
});

it('pays nothing on a pure commission with no sales', function () {
    $result = Earnings::for(profile(CompensationType::Commission, ['commission_rate' => 3]), 0);

    expect($result['commission_total'])->toBe(0.0)
        ->and($result['total'])->toBe(0.0);
});

it('pays a percent tier only on the excess above the threshold', function () {
    $result = Earnings::for(
        profile(
            CompensationType::Fixed,
            ['base_salary' => 1400000, 'tier_type' => CommissionType::Percent],
            [[10000000, 5]],
        ),
        12000000,
    );

    // 5% sobre los 2.000.000 que pasan del tope, no sobre los 12.000.000.
    expect($result['base_salary'])->toBe(1400000.0)
        ->and($result['commission_total'])->toBe(100000.0)
        ->and($result['total'])->toBe(1500000.0)
        ->and($result['breakdown'])->toHaveCount(2)
        ->and($result['breakdown'][1]['concepto'])->toBe('Comisión sobre el excedente')
        ->and($result['breakdown'][1]['detalle'])->toBe('5,00% sobre $2.000.000');
});

it('emits no commission line when a percent tier was not reached', function () {
    $result = Earnings::for(
        profile(
            CompensationType::Fixed,
            ['base_salary' => 1400000, 'tier_type' => CommissionType::Percent],
            [[10000000, 5]],
        ),
        8000000,
    );

    // Una linea de $0 sugiere un error de calculo donde en realidad no se
    // alcanzo el tope: mejor no dibujarla.
    expect($result['commission_total'])->toBe(0.0)
        ->and($result['total'])->toBe(1400000.0)
        ->and($result['breakdown'])->toHaveCount(1);
});

it('stacks every fixed tier the seller reached', function () {
    $result = Earnings::for(
        profile(
            CompensationType::Fixed,
            ['base_salary' => 1400000, 'tier_type' => CommissionType::Fixed],
            [[10000000, 100000], [15000000, 150000]],
        ),
        15000000,
    );

    // Los topes fijos son acumulables: quien llega al segundo cobra tambien
    // el primero. Este es el requisito literal del usuario.
    expect($result['commission_total'])->toBe(250000.0)
        ->and($result['total'])->toBe(1650000.0)
        ->and($result['breakdown'])->toHaveCount(3)
        ->and($result['breakdown'][1]['detalle'])->toBe('Ventas ≥ $10.000.000')
        ->and($result['breakdown'][2]['detalle'])->toBe('Ventas ≥ $15.000.000');
});

it('pays only the fixed tiers actually reached', function () {
    $result = Earnings::for(
        profile(
            CompensationType::Fixed,
            ['base_salary' => 1400000, 'tier_type' => CommissionType::Fixed],
            [[10000000, 100000], [15000000, 150000]],
        ),
        12000000,
    );

    expect($result['commission_total'])->toBe(100000.0)
        ->and($result['breakdown'])->toHaveCount(2);
});

it('applies fixed tiers in ascending order however they were written', function () {
    $result = Earnings::for(
        profile(
            CompensationType::Fixed,
            ['base_salary' => 1400000, 'tier_type' => CommissionType::Fixed],
            [[15000000, 150000], [10000000, 100000]],
        ),
        15000000,
    );

    expect($result['commission_total'])->toBe(250000.0)
        ->and($result['breakdown'][1]['detalle'])->toBe('Ventas ≥ $10.000.000')
        ->and($result['breakdown'][2]['detalle'])->toBe('Ventas ≥ $15.000.000');
});

it('pays only the base salary when there are no tiers', function () {
    $result = Earnings::for(
        profile(CompensationType::Fixed, ['base_salary' => 1400000, 'tier_type' => null]),
        20000000,
    );

    expect($result['commission_total'])->toBe(0.0)
        ->and($result['total'])->toBe(1400000.0)
        ->and($result['breakdown'])->toHaveCount(1);
});

it('keeps the breakdown adding up to the total', function () {
    $result = Earnings::for(
        profile(
            CompensationType::Fixed,
            ['base_salary' => 1400000, 'tier_type' => CommissionType::Fixed],
            [[10000000, 100000], [15000000, 150000]],
        ),
        15000000,
    );

    // Invariante que el desprendible y la pantalla de detalle dan por hecho:
    // renderizan las lineas tal cual y no recalculan nada.
    $sum = array_sum(array_column($result['breakdown'], 'monto'));

    expect(round($sum, 2))->toBe($result['total']);
});
```

- [x] **Step 2: Corre la prueba y verifica que falla**

Run: `php artisan test --filter=EarningsTest`
Expected: FAIL con `Class "App\Support\Earnings" not found`.

- [x] **Step 3: Escribe `Earnings`**

`app/Support/Earnings.php`:

```php
<?php

namespace App\Support;

use App\Enums\CommissionType;
use App\Enums\CompensationType;
use App\Models\CommissionTier;
use App\Models\CompensationProfile;

/**
 * Convierte un esquema de pago y un total de ventas en lo que se le debe al
 * vendedor, con el desglose que lo explica.
 *
 * Es una funcion pura: no consulta la base de datos. El perfil tiene que
 * llegar con sus topes ya cargados. Asi la aritmetica del dinero se prueba
 * con numeros sueltos, sin montar turnos ni ventas.
 */
class Earnings
{
    /**
     * @return array{
     *     sales_total: float,
     *     base_salary: float,
     *     commission_total: float,
     *     total: float,
     *     breakdown: array<int, array{concepto: string, detalle: ?string, monto: float}>
     * }
     */
    public static function for(CompensationProfile $profile, float $salesTotal): array
    {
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
        } else {
            $base = round((float) $profile->base_salary, 2);
            $breakdown[] = ['concepto' => 'Salario base', 'detalle' => null, 'monto' => $base];

            // Ordena aqui tambien, ademas de en la relacion: un perfil armado
            // en memoria (pruebas, o un futuro consumidor) no pasa por el
            // orderBy de tiers(), y el calculo acumulativo depende del orden.
            $tiers = $profile->tiers->sortBy(fn (CommissionTier $tier): float => (float) $tier->threshold_amount)->values();

            if ($profile->tier_type === CommissionType::Percent) {
                $tier = $tiers->first();

                if ($tier !== null) {
                    $excess = max(0.0, $salesTotal - (float) $tier->threshold_amount);

                    // Sin excedente no se emite linea: una de $0 sugiere un
                    // error de calculo donde solo faltaron ventas.
                    if ($excess > 0) {
                        $rate = (float) $tier->reward_value;
                        $commission = round($excess * $rate / 100, 2);

                        $breakdown[] = [
                            'concepto' => 'Comisión sobre el excedente',
                            'detalle' => self::percent($rate).' sobre '.self::money($excess),
                            'monto' => $commission,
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

    /** Los montos del desglose se congelan ya escritos: el desprendible los imprime tal cual. */
    private static function money(float $value): string
    {
        return '$'.number_format($value, 0, ',', '.');
    }

    private static function percent(float $value): string
    {
        return number_format($value, 2, ',', '.').'%';
    }
}
```

- [x] **Step 4: Corre la prueba**

Run: `php artisan test --filter=EarningsTest`
Expected: PASS (9 pruebas).

- [x] **Step 5: Commit**

```bash
git add app/Support/Earnings.php tests/Unit/EarningsTest.php
git commit -m "feat: calcula la liquidacion de un vendedor

Earnings es pura y no consulta la base de datos: la aritmetica del
dinero se prueba con numeros sueltos. Los topes fijos son acumulables y
el tope porcentual comisiona solo el excedente.

Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>"
```

---

## Task 4: `Sale::subtotalsByUser` — las ventas del ciclo

**Files:**
- Modify: `app/Models/Sale.php`
- Test: `tests/Feature/PayrollSalesTest.php`

**Interfaces:**
- Consumes: `PayCycle::bounds()` (Tarea 1).
- Produces: `Sale::subtotalsByUser(string $cycle, ?int $userId = null): Collection` — colección `[user_id => float]` con la suma de `subtotal` de cada vendedor dentro del ciclo. Sin `$userId` devuelve a todos.

- [x] **Step 1: Escribe la prueba**

`tests/Feature/PayrollSalesTest.php`:

```php
<?php

use App\Models\Sale;
use App\Models\User;

it('counts a late-night sale in the cycle it was made in Bogota', function () {
    $seller = User::factory()->create();

    // 2026-08-01 04:50 UTC son las 11:50 p.m. del 31 de julio en Bogota:
    // esa venta es de julio, y pagarsela en agosto seria un mes tarde.
    Sale::factory()->create([
        'user_id' => $seller->id,
        'subtotal' => 50000,
        'created_at' => '2026-08-01 04:50:00',
    ]);

    expect(Sale::subtotalsByUser('2026-07')->get($seller->id))->toBe(50000.0)
        ->and(Sale::subtotalsByUser('2026-08')->get($seller->id))->toBeNull();
});

it('leaves out a sale made just after the cycle closed', function () {
    $seller = User::factory()->create();

    // 2026-08-01 05:00 UTC es la medianoche del 1 de agosto en Bogota.
    Sale::factory()->create([
        'user_id' => $seller->id,
        'subtotal' => 50000,
        'created_at' => '2026-08-01 05:00:00',
    ]);

    expect(Sale::subtotalsByUser('2026-07')->get($seller->id))->toBeNull()
        ->and(Sale::subtotalsByUser('2026-08')->get($seller->id))->toBe(50000.0);
});

it('adds up the sales of each seller separately', function () {
    [$ana, $juan] = User::factory()->count(2)->create();

    Sale::factory()->count(2)->create(['user_id' => $ana->id, 'subtotal' => 30000, 'created_at' => '2026-07-10 15:00:00']);
    Sale::factory()->create(['user_id' => $juan->id, 'subtotal' => 45000, 'created_at' => '2026-07-11 15:00:00']);

    $totals = Sale::subtotalsByUser('2026-07');

    expect($totals->get($ana->id))->toBe(60000.0)
        ->and($totals->get($juan->id))->toBe(45000.0);
});

it('narrows to a single seller when asked', function () {
    [$ana, $juan] = User::factory()->count(2)->create();

    Sale::factory()->create(['user_id' => $ana->id, 'subtotal' => 30000, 'created_at' => '2026-07-10 15:00:00']);
    Sale::factory()->create(['user_id' => $juan->id, 'subtotal' => 45000, 'created_at' => '2026-07-10 15:00:00']);

    $totals = Sale::subtotalsByUser('2026-07', $ana->id);

    expect($totals->get($ana->id))->toBe(30000.0)
        ->and($totals->has($juan->id))->toBeFalse();
});

it('commissions the subtotal and not the surcharge', function () {
    $seller = User::factory()->create();

    // El recargo del datafono es un costo del medio de pago, no valor
    // vendido: comisionarlo le pagaria al vendedor por el cobro del banco.
    Sale::factory()->create([
        'user_id' => $seller->id,
        'subtotal' => 100000,
        'surcharge_total' => 3000,
        'total' => 103000,
        'created_at' => '2026-07-10 15:00:00',
    ]);

    expect(Sale::subtotalsByUser('2026-07')->get($seller->id))->toBe(100000.0);
});

it('returns an empty collection for a cycle with no sales', function () {
    expect(Sale::subtotalsByUser('2026-01'))->toBeEmpty();
});
```

- [x] **Step 2: Corre la prueba y verifica que falla**

Run: `php artisan test --filter=PayrollSalesTest`
Expected: FAIL con `Call to undefined method App\Models\Sale::subtotalsByUser()`.

- [x] **Step 3: Agrega el método a `Sale`**

En `app/Models/Sale.php`, suma estos imports:

```php
use App\Support\PayCycle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
```

Y agrega el método al final de la clase, después de `payments()`:

```php
    /**
     * Lo que vendio cada vendedor dentro de un ciclo, en subtotales.
     *
     * Comisiona el subtotal y no el total: el recargo del medio de pago es
     * un costo del cobro, no valor vendido.
     *
     * Devuelve el mapa completo agrupado por usuario en vez de un total por
     * vendedor porque la pantalla de nomina los necesita todos a la vez, y
     * un metodo por modelo la volveria N+1 desde el primer dia.
     *
     * @return Collection<int, float>
     */
    public static function subtotalsByUser(string $cycle, ?int $userId = null): Collection
    {
        [$from, $to] = PayCycle::bounds($cycle);

        return static::query()
            ->selectRaw('user_id, SUM(subtotal) as aggregate')
            ->whereBetween('created_at', [$from, $to])
            ->when($userId !== null, fn (Builder $query) => $query->where('user_id', $userId))
            ->groupBy('user_id')
            ->pluck('aggregate', 'user_id')
            ->map(fn ($total): float => (float) $total);
    }
```

- [x] **Step 4: Corre la prueba**

Run: `php artisan test --filter=PayrollSalesTest`
Expected: PASS (6 pruebas).

- [x] **Step 5: Commit**

```bash
git add app/Models/Sale.php tests/Feature/PayrollSalesTest.php
git commit -m "feat: suma las ventas de cada vendedor por ciclo

Recorta por los limites del ciclo en hora de Bogota: una venta de las
11:50 p.m. del 31 de julio esta guardada como 1 de agosto en UTC y
pagarsela en agosto seria un mes tarde.

Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>"
```

---

## Task 5: Políticas y claves `can`

**Files:**
- Create: `app/Policies/CompensationProfilePolicy.php`
- Create: `app/Policies/PayrollPaymentPolicy.php`
- Modify: `app/Http/Middleware/HandleInertiaRequests.php`
- Test: `tests/Feature/PayrollPolicyTest.php`

**Interfaces:**
- Consumes: `CompensationProfile`, `PayrollPayment` (Tarea 2), `Role` (ya existe).
- Produces:
  - `CompensationProfilePolicy::viewAny(User)`, `::update(User)` — Admin y Superadmin.
  - `PayrollPaymentPolicy::viewAny(User)` (todos), `::view(User, PayrollPayment)` (gerente o dueño del pago), `::create(User)`, `::void(User, PayrollPayment)`, `::export(User)` — los tres últimos, Admin y Superadmin.
  - Claves compartidas `auth.user.can.viewPayroll` y `auth.user.can.viewPayrollPayments`.

Laravel descubre las políticas por convención de nombres (`App\Models\X` → `App\Policies\XPolicy`), igual que `CategoryPolicy`. No hay que registrarlas.

- [x] **Step 1: Escribe la prueba de las políticas**

`tests/Feature/PayrollPolicyTest.php`:

```php
<?php

use App\Enums\Role;
use App\Models\CompensationProfile;
use App\Models\PayrollPayment;
use App\Models\User;

it('lets only managers configure compensation schemes', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $superadmin = User::factory()->create(['role' => Role::Superadmin]);
    $seller = User::factory()->create(['role' => Role::Vendedor]);

    expect($admin->can('viewAny', CompensationProfile::class))->toBeTrue()
        ->and($superadmin->can('update', CompensationProfile::class))->toBeTrue()
        ->and($seller->can('viewAny', CompensationProfile::class))->toBeFalse()
        ->and($seller->can('update', CompensationProfile::class))->toBeFalse();
});

it('lets everyone open the payment history', function () {
    // El alcance lo acota el controlador por rol, no la politica: un
    // vendedor entra pero solo ve los suyos.
    $seller = User::factory()->create(['role' => Role::Vendedor]);

    expect($seller->can('viewAny', PayrollPayment::class))->toBeTrue();
});

it('lets a seller see only their own payment', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    $other = User::factory()->create(['role' => Role::Vendedor]);
    $admin = User::factory()->create(['role' => Role::Admin]);

    $payment = PayrollPayment::factory()->create(['user_id' => $seller->id]);

    expect($seller->can('view', $payment))->toBeTrue()
        ->and($other->can('view', $payment))->toBeFalse()
        ->and($admin->can('view', $payment))->toBeTrue();
});

it('lets only managers pay, void and export', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    $payment = PayrollPayment::factory()->create(['user_id' => $seller->id]);

    expect($admin->can('create', PayrollPayment::class))->toBeTrue()
        ->and($admin->can('void', $payment))->toBeTrue()
        ->and($admin->can('export', PayrollPayment::class))->toBeTrue()
        ->and($seller->can('create', PayrollPayment::class))->toBeFalse()
        ->and($seller->can('void', $payment))->toBeFalse()
        ->and($seller->can('export', PayrollPayment::class))->toBeFalse();
});

it('shares the two new capability keys', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $seller = User::factory()->create(['role' => Role::Vendedor]);

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->where('auth.user.can.viewPayroll', true)
            ->where('auth.user.can.viewPayrollPayments', true));

    $this->actingAs($seller)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->where('auth.user.can.viewPayroll', false)
            ->where('auth.user.can.viewPayrollPayments', true));
});
```

- [x] **Step 2: Corre la prueba y verifica que falla**

Run: `php artisan test --filter=PayrollPolicyTest`
Expected: FAIL — sin política, `can('viewAny', CompensationProfile::class)` devuelve `false` para el Admin.

- [x] **Step 3: Escribe las dos políticas**

`app/Policies/CompensationProfilePolicy.php`:

```php
<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

class CompensationProfilePolicy
{
    private function isManager(User $actor): bool
    {
        return in_array($actor->role, [Role::Superadmin, Role::Admin], true);
    }

    public function viewAny(User $actor): bool
    {
        return $this->isManager($actor);
    }

    public function update(User $actor): bool
    {
        return $this->isManager($actor);
    }
}
```

`app/Policies/PayrollPaymentPolicy.php`:

```php
<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\PayrollPayment;
use App\Models\User;

class PayrollPaymentPolicy
{
    private function isManager(User $actor): bool
    {
        return in_array($actor->role, [Role::Superadmin, Role::Admin], true);
    }

    /**
     * Todos entran al historial; el controlador acota la consulta por rol.
     *
     * El alcance se decide en el servidor y no con un filtro que el
     * navegador pueda cambiar.
     */
    public function viewAny(User $actor): bool
    {
        return true;
    }

    public function view(User $actor, PayrollPayment $payment): bool
    {
        return $this->isManager($actor) || $actor->id === $payment->user_id;
    }

    public function create(User $actor): bool
    {
        return $this->isManager($actor);
    }

    public function void(User $actor, PayrollPayment $payment): bool
    {
        return $this->isManager($actor);
    }

    public function export(User $actor): bool
    {
        return $this->isManager($actor);
    }
}
```

- [x] **Step 4: Agrega las claves compartidas**

En `app/Http/Middleware/HandleInertiaRequests.php` suma los imports:

```php
use App\Models\CompensationProfile;
use App\Models\PayrollPayment;
```

Y dentro del arreglo `'can'`, justo después de `'viewExpenses'`:

```php
                        'viewPayroll' => $user->can('viewAny', CompensationProfile::class),
                        'viewPayrollPayments' => $user->can('viewAny', PayrollPayment::class),
```

- [x] **Step 5: Revisa que `SharedPropsTest` siga pasando**

Run: `php artisan test --filter=SharedPropsTest`

Si falla porque afirma la lista completa de claves de `can` (por ejemplo con un `toHaveKeys` exhaustivo o comparando un arreglo entero), agrega `viewPayroll` y `viewPayrollPayments` a esa lista. Si pasa, no toques nada.

- [x] **Step 6: Corre la prueba de políticas**

Run: `php artisan test --filter=PayrollPolicyTest`
Expected: PASS (5 pruebas).

- [x] **Step 7: Commit**

```bash
git add app/Policies app/Http/Middleware/HandleInertiaRequests.php tests/Feature/PayrollPolicyTest.php
git commit -m "feat: agrega las politicas de nomina

viewAny del historial deja entrar a todos y el controlador acota la
consulta por rol: el alcance se decide en el servidor y no con un
filtro que el navegador pueda cambiar.

Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>"
```

---

## Task 6: Configurar el esquema de un vendedor

**Files:**
- Create: `app/Http/Requests/UpdateCompensationProfileRequest.php`
- Create: `app/Actions/SaveCompensationProfile.php`
- Create: `app/Http/Controllers/CompensationProfileController.php`
- Create: `resources/js/Pages/Payroll/Compensation.jsx`
- Modify: `routes/web.php`
- Test: `tests/Feature/CompensationProfileTest.php`

**Interfaces:**
- Consumes: `SaveCompensationProfile`, `CompensationProfilePolicy`, `CompensationType`, `CommissionType`, `Earnings` no se usa aquí.
- Produces:
  - Rutas `compensation.edit` (`GET /nomina/{user}/configuracion`) y `compensation.update` (`PUT /nomina/{user}/configuracion`).
  - `SaveCompensationProfile::handle(User $seller, array $data): CompensationProfile`.
  - Página Inertia `Payroll/Compensation` con props `seller`, `profile`, `typeOptions`, `tierTypeOptions`, `widgetGloballyOn`.

> **Nota:** este formulario redirige a `payroll.index`, que existe hasta la Tarea 7. Hasta entonces la prueba afirma el `redirect()` sin seguirlo; no agregues el enlace del sidebar todavía.

- [x] **Step 1: Escribe la prueba**

`tests/Feature/CompensationProfileTest.php`:

```php
<?php

use App\Enums\CommissionType;
use App\Enums\CompensationType;
use App\Enums\Role;
use App\Models\CommissionTier;
use App\Models\CompensationProfile;
use App\Models\User;

beforeEach(function (): void {
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->seller = User::factory()->create(['role' => Role::Vendedor]);
});

it('saves a pure commission scheme', function () {
    $this->actingAs($this->admin)
        ->put(route('compensation.update', $this->seller), [
            'type' => CompensationType::Commission->value,
            'commission_rate' => '3.5',
            'shows_widget' => true,
        ])->assertRedirect();

    $profile = $this->seller->fresh()->compensationProfile;

    expect($profile->type)->toBe(CompensationType::Commission)
        ->and((float) $profile->commission_rate)->toBe(3.5)
        ->and((float) $profile->base_salary)->toBe(0.0)
        ->and($profile->tier_type)->toBeNull()
        ->and($profile->tiers)->toHaveCount(0);
});

it('saves a fixed salary with stacking tiers, ordered ascending', function () {
    $this->actingAs($this->admin)
        ->put(route('compensation.update', $this->seller), [
            'type' => CompensationType::Fixed->value,
            'base_salary' => '1400000',
            'tier_type' => CommissionType::Fixed->value,
            'tiers' => [
                ['threshold_amount' => '15000000', 'reward_value' => '150000'],
                ['threshold_amount' => '10000000', 'reward_value' => '100000'],
            ],
            'shows_widget' => true,
        ])->assertRedirect();

    $profile = $this->seller->fresh()->compensationProfile;

    expect((float) $profile->base_salary)->toBe(1400000.0)
        ->and($profile->tiers->pluck('threshold_amount')->map(fn ($v) => (float) $v)->all())
            ->toBe([10000000.0, 15000000.0]);
});

it('replaces the tier list instead of merging it', function () {
    $profile = CompensationProfile::factory()->fixed()->for($this->seller)->create();
    CommissionTier::factory()->for($profile, 'profile')->create(['threshold_amount' => 5000000]);

    $this->actingAs($this->admin)
        ->put(route('compensation.update', $this->seller), [
            'type' => CompensationType::Fixed->value,
            'base_salary' => '1400000',
            'tier_type' => CommissionType::Fixed->value,
            'tiers' => [['threshold_amount' => '10000000', 'reward_value' => '100000']],
            'shows_widget' => true,
        ])->assertRedirect();

    // Fusionar dejaria vivo el tope de 5.000.000 que el empleador acaba de
    // borrar en pantalla.
    expect(CommissionTier::count())->toBe(1)
        ->and((float) CommissionTier::first()->threshold_amount)->toBe(10000000.0);
});

it('demands exactly one tier for a percent scheme', function () {
    $this->actingAs($this->admin)
        ->put(route('compensation.update', $this->seller), [
            'type' => CompensationType::Fixed->value,
            'base_salary' => '1400000',
            'tier_type' => CommissionType::Percent->value,
            'tiers' => [
                ['threshold_amount' => '10000000', 'reward_value' => '5'],
                ['threshold_amount' => '15000000', 'reward_value' => '8'],
            ],
        ])->assertSessionHasErrors('tiers');
});

it('rejects two tiers with the same threshold', function () {
    // Dos topes iguales con premios distintos no tienen lectura correcta.
    $this->actingAs($this->admin)
        ->put(route('compensation.update', $this->seller), [
            'type' => CompensationType::Fixed->value,
            'base_salary' => '1400000',
            'tier_type' => CommissionType::Fixed->value,
            'tiers' => [
                ['threshold_amount' => '10000000', 'reward_value' => '100000'],
                ['threshold_amount' => '10000000', 'reward_value' => '150000'],
            ],
        ])->assertSessionHasErrors('tiers.0.threshold_amount');
});

it('rejects more than ten tiers', function () {
    $tiers = collect(range(1, 11))
        ->map(fn (int $i): array => ['threshold_amount' => (string) ($i * 1000000), 'reward_value' => '50000'])
        ->all();

    $this->actingAs($this->admin)
        ->put(route('compensation.update', $this->seller), [
            'type' => CompensationType::Fixed->value,
            'base_salary' => '1400000',
            'tier_type' => CommissionType::Fixed->value,
            'tiers' => $tiers,
        ])->assertSessionHasErrors('tiers');
});

it('rejects a commission rate above one hundred', function () {
    $this->actingAs($this->admin)
        ->put(route('compensation.update', $this->seller), [
            'type' => CompensationType::Commission->value,
            'commission_rate' => '120',
        ])->assertSessionHasErrors('commission_rate');
});

it('accepts a fixed salary with no tiers at all', function () {
    $this->actingAs($this->admin)
        ->put(route('compensation.update', $this->seller), [
            'type' => CompensationType::Fixed->value,
            'base_salary' => '1400000',
            'tier_type' => null,
            'shows_widget' => true,
        ])->assertRedirect();

    expect($this->seller->fresh()->compensationProfile->tiers)->toHaveCount(0);
});

it('drops the fields of the scheme that was not chosen', function () {
    // Guardar una tasa de comision en un salario fijo dejaria un numero que
    // despues nadie sabe si aplica.
    $this->actingAs($this->admin)
        ->put(route('compensation.update', $this->seller), [
            'type' => CompensationType::Fixed->value,
            'base_salary' => '1400000',
            'commission_rate' => '9',
            'tier_type' => null,
            'shows_widget' => true,
        ])->assertRedirect();

    expect($this->seller->fresh()->compensationProfile->commission_rate)->toBeNull();
});

it('answers 404 for a user who is not a seller', function () {
    $other = User::factory()->create(['role' => Role::Admin]);

    $this->actingAs($this->admin)
        ->get(route('compensation.edit', $other))->assertNotFound();
});

it('forbids a seller from configuring schemes', function () {
    $this->actingAs($this->seller)
        ->get(route('compensation.edit', $this->seller))->assertForbidden();
});

it('renders the form with the saved scheme', function () {
    $profile = CompensationProfile::factory()->fixed()->for($this->seller)->create();
    CommissionTier::factory()->for($profile, 'profile')->create();

    $this->actingAs($this->admin)
        ->get(route('compensation.edit', $this->seller))
        ->assertInertia(fn ($page) => $page
            ->component('Payroll/Compensation')
            ->where('seller.name', $this->seller->name)
            ->where('profile.type', 'salario_fijo')
            ->has('profile.tiers', 1));
});
```

- [x] **Step 2: Corre la prueba y verifica que falla**

Run: `php artisan test --filter=CompensationProfileTest`
Expected: FAIL con `Route [compensation.update] not defined`.

- [x] **Step 3: Escribe el Form Request**

`app/Http/Requests/UpdateCompensationProfileRequest.php`:

```php
<?php

namespace App\Http\Requests;

use App\Enums\CommissionType;
use App\Enums\CompensationType;
use App\Models\CompensationProfile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCompensationProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', CompensationProfile::class);
    }

    /**
     * Normaliza antes de validar: los campos del esquema que no se eligio se
     * anulan aqui en vez de ignorarse al guardar. Dejarlos pasar guardaria
     * una tasa de comision en un salario fijo, y despues nadie sabria si
     * aplica.
     */
    protected function prepareForValidation(): void
    {
        $isCommission = $this->input('type') === CompensationType::Commission->value;
        $isFixed = $this->input('type') === CompensationType::Fixed->value;
        $tierType = $isFixed ? $this->input('tier_type') : null;

        $this->merge([
            'commission_rate' => $isCommission ? $this->input('commission_rate') : null,
            'base_salary' => $isFixed ? $this->input('base_salary', 0) : 0,
            'tier_type' => $tierType,
            'tiers' => $tierType === null ? [] : array_values((array) $this->input('tiers', [])),
        ]);
    }

    public function rules(): array
    {
        $tierType = $this->input('tier_type');
        $isPercent = $tierType === CommissionType::Percent->value;

        return [
            'type' => ['required', Rule::enum(CompensationType::class)],
            'base_salary' => ['required', 'numeric', 'gte:0', 'max:99999999.99', 'decimal:0,2'],
            'commission_rate' => [
                Rule::requiredIf($this->input('type') === CompensationType::Commission->value),
                'nullable', 'numeric', 'gt:0', 'max:100', 'decimal:0,2',
            ],
            'tier_type' => ['nullable', Rule::enum(CommissionType::class)],
            'shows_widget' => ['boolean'],
            'tiers' => [
                'array',
                // Porcentual: un solo tope, y se comisiona el excedente.
                // Fijo: de uno a diez, acumulables. Sin tipo: ninguno.
                match ($tierType) {
                    CommissionType::Percent->value => 'size:1',
                    CommissionType::Fixed->value => 'between:1,10',
                    default => 'size:0',
                },
            ],
            'tiers.*.threshold_amount' => ['required', 'numeric', 'gte:1', 'max:999999999999.99', 'decimal:0,2', 'distinct'],
            'tiers.*.reward_value' => $isPercent
                ? ['required', 'numeric', 'gt:0', 'max:100', 'decimal:0,2']
                : ['required', 'numeric', 'gte:1', 'max:99999999.99', 'decimal:0,2'],
        ];
    }

    public function messages(): array
    {
        return [
            'tiers.size' => $this->input('tier_type') === CommissionType::Percent->value
                ? 'Un tope porcentual lleva exactamente un tope.'
                : 'Este esquema no lleva topes.',
            'tiers.between' => 'Pon entre 1 y 10 topes.',
            'tiers.*.threshold_amount.distinct' => 'No puedes repetir el mismo tope dos veces.',
            'tiers.*.threshold_amount.required' => 'Escribe el monto del tope.',
            'tiers.*.reward_value.required' => 'Escribe la comisión de este tope.',
        ];
    }
}
```

- [x] **Step 4: Escribe la Action**

`app/Actions/SaveCompensationProfile.php`:

```php
<?php

namespace App\Actions;

use App\Models\CompensationProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SaveCompensationProfile
{
    /**
     * Crea o actualiza el esquema de un vendedor y reemplaza sus topes.
     *
     * @param  array<string, mixed>  $data  ya validado por UpdateCompensationProfileRequest
     */
    public function handle(User $seller, array $data): CompensationProfile
    {
        return DB::transaction(function () use ($seller, $data): CompensationProfile {
            $profile = CompensationProfile::updateOrCreate(
                ['user_id' => $seller->id],
                [
                    'type' => $data['type'],
                    'base_salary' => $data['base_salary'],
                    'commission_rate' => $data['commission_rate'],
                    'tier_type' => $data['tier_type'],
                    'shows_widget' => $data['shows_widget'] ?? true,
                ],
            );

            // Los topes se reemplazan, no se fusionan: el formulario manda la
            // lista completa, y fusionar dejaria vivos los que el empleador
            // acaba de borrar en pantalla.
            $profile->tiers()->delete();

            $profile->tiers()->createMany(
                collect($data['tiers'] ?? [])
                    ->sortBy(fn (array $tier): float => (float) $tier['threshold_amount'])
                    ->map(fn (array $tier): array => [
                        'threshold_amount' => $tier['threshold_amount'],
                        'reward_value' => $tier['reward_value'],
                    ])
                    ->values()
                    ->all(),
            );

            return $profile->load('tiers');
        });
    }
}
```

- [x] **Step 5: Escribe el controlador y las rutas**

`app/Http/Controllers/CompensationProfileController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Actions\SaveCompensationProfile;
use App\Enums\CommissionType;
use App\Enums\CompensationType;
use App\Enums\Role;
use App\Http\Requests\UpdateCompensationProfileRequest;
use App\Models\CommissionTier;
use App\Models\CompensationProfile;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class CompensationProfileController extends Controller
{
    public function edit(User $user): Response
    {
        $this->authorize('viewAny', CompensationProfile::class);
        $this->ensureSeller($user);

        $profile = $user->compensationProfile()->with('tiers')->first();

        return Inertia::render('Payroll/Compensation', [
            'seller' => [
                'id' => $user->id,
                'name' => $user->name,
                'branch' => $user->branch?->name,
            ],
            'profile' => $profile === null ? null : [
                'type' => $profile->type->value,
                'base_salary' => (float) $profile->base_salary,
                'commission_rate' => $profile->commission_rate === null ? null : (float) $profile->commission_rate,
                'tier_type' => $profile->tier_type?->value,
                'shows_widget' => $profile->shows_widget,
                'tiers' => $profile->tiers->map(fn (CommissionTier $tier): array => [
                    'threshold_amount' => (float) $tier->threshold_amount,
                    'reward_value' => (float) $tier->reward_value,
                ])->all(),
            ],
            'typeOptions' => CompensationType::options(),
            'tierTypeOptions' => CommissionType::options(),
            'widgetGloballyOn' => Setting::get('show_earnings_widget', '1') === '1',
        ]);
    }

    public function update(
        UpdateCompensationProfileRequest $request,
        User $user,
        SaveCompensationProfile $action,
    ): RedirectResponse {
        $this->ensureSeller($user);

        $action->handle($user, $request->validated());

        return redirect()->route('payroll.index')->with('success', 'Esquema de pago guardado.');
    }

    /**
     * El esquema aplica solo a Vendedores: Admin y Superadmin no se liquidan
     * aqui, y pedir el formulario de uno es pedir algo que no existe.
     */
    private function ensureSeller(User $user): void
    {
        abort_unless($user->role === Role::Vendedor, 404);
    }
}
```

En `routes/web.php` agrega el import `use App\Http\Controllers\CompensationProfileController;` y, dentro del grupo `auth`, justo después del bloque de `gastos`:

```php
    Route::get('/nomina/{user}/configuracion', [CompensationProfileController::class, 'edit'])->name('compensation.edit');
    // PUT y no PATCH como el resto del proyecto: reemplaza el perfil junto
    // con toda su lista de topes, no fusiona campos sueltos.
    Route::put('/nomina/{user}/configuracion', [CompensationProfileController::class, 'update'])->name('compensation.update');
```

- [x] **Step 6: Escribe la pantalla**

`resources/js/Pages/Payroll/Compensation.jsx`:

```jsx
import { useForm } from '@inertiajs/react';
import { Loader2, Plus, Trash2 } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Switch } from '@/Components/ui/switch';

// Radix Select no admite el string vacio como valor, asi que "sin topes"
// viaja con un centinela y se convierte en null al enviar.
const NO_TIERS = 'ninguno';
const EMPTY_TIER = { threshold_amount: '', reward_value: '' };

function Field({ id, label, error, hint = null, children }) {
    return (
        <div className="space-y-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && !error && <p className="text-xs text-muted-foreground">{hint}</p>}
            {error && <p role="alert" className="text-sm text-danger">{error}</p>}
        </div>
    );
}

export default function Compensation({ seller, profile, typeOptions, tierTypeOptions, widgetGloballyOn }) {
    const form = useForm({
        type: profile?.type ?? 'comision',
        commission_rate: profile?.commission_rate ?? '',
        base_salary: profile?.base_salary ?? '',
        tier_type: profile?.tier_type ?? NO_TIERS,
        tiers: profile?.tiers?.length ? profile.tiers.map((t) => ({ ...t })) : [{ ...EMPTY_TIER }],
        shows_widget: profile?.shows_widget ?? true,
    });

    const { data, setData, processing, errors } = form;

    const isCommission = data.type === 'comision';
    const isPercentTier = data.tier_type === 'porcentual';
    const hasTiers = data.tier_type !== NO_TIERS;

    const setTier = (index, key, value) =>
        setData('tiers', data.tiers.map((tier, i) => (i === index ? { ...tier, [key]: value } : tier)));

    const addTier = () => setData('tiers', [...data.tiers, { ...EMPTY_TIER }]);
    const removeTier = (index) => setData('tiers', data.tiers.filter((_, i) => i !== index));

    const chooseTierType = (value) => {
        // Un tope porcentual lleva exactamente uno: al cambiar de tipo se
        // recorta la lista en vez de dejar filas que el servidor rechazaria.
        form.setData((current) => ({
            ...current,
            tier_type: value,
            tiers: value === 'porcentual' ? current.tiers.slice(0, 1) : current.tiers,
        }));
    };

    const submit = (e) => {
        e.preventDefault();
        form.transform((payload) => ({
            ...payload,
            tier_type: payload.tier_type === NO_TIERS ? null : payload.tier_type,
        })).put(route('compensation.update', seller.id), { preserveScroll: true });
    };

    return (
        <AppLayout
            title={`Esquema de pago · ${seller.name}`}
            breadcrumbs={[{ label: 'Finanzas' }, { label: 'Nómina', href: route('payroll.index') }, { label: seller.name }]}
        >
            <PageHeader
                title={`Esquema de pago de ${seller.name}`}
                description={seller.branch ? `Sucursal ${seller.branch}` : 'Sin sucursal asignada'}
            />

            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <form onSubmit={submit} className="space-y-6">
                        <Field id="type" label="Cómo se le paga" error={errors.type}>
                            <Select value={data.type} onValueChange={(value) => setData('type', value)}>
                                <SelectTrigger id="type"><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    {typeOptions.map((option) => (
                                        <SelectItem key={option.value} value={option.value}>{option.label}</SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </Field>

                        {isCommission ? (
                            <Field
                                id="commission_rate"
                                label="Porcentaje de comisión"
                                error={errors.commission_rate}
                                hint="Se calcula sobre el subtotal de sus ventas del mes, sin los recargos de los medios de pago."
                            >
                                <Input
                                    id="commission_rate"
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    max="100"
                                    inputMode="decimal"
                                    value={data.commission_rate}
                                    onChange={(e) => setData('commission_rate', e.target.value)}
                                    aria-invalid={Boolean(errors.commission_rate)}
                                />
                            </Field>
                        ) : (
                            <>
                                <Field id="base_salary" label="Salario base mensual" error={errors.base_salary}>
                                    <Input
                                        id="base_salary"
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        inputMode="decimal"
                                        value={data.base_salary}
                                        onChange={(e) => setData('base_salary', e.target.value)}
                                        aria-invalid={Boolean(errors.base_salary)}
                                    />
                                </Field>

                                <Field
                                    id="tier_type"
                                    label="Comisión por topes"
                                    error={errors.tier_type}
                                    hint="Los topes fijos son acumulables: quien alcanza el segundo cobra también el primero."
                                >
                                    <Select value={data.tier_type} onValueChange={chooseTierType}>
                                        <SelectTrigger id="tier_type"><SelectValue /></SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value={NO_TIERS}>— Sin topes —</SelectItem>
                                            {tierTypeOptions.map((option) => (
                                                <SelectItem key={option.value} value={option.value}>{option.label}</SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </Field>

                                {hasTiers && (
                                    <div className="space-y-3">
                                        <p className="text-sm font-medium">
                                            {isPercentTier ? 'Tope y porcentaje sobre el excedente' : 'Topes y su comisión'}
                                        </p>

                                        {data.tiers.map((tier, index) => (
                                            <div key={index} className="@container">
                                                <div className="grid gap-3 @md:grid-cols-[1fr_1fr_auto] @md:items-end">
                                                    <Field
                                                        id={`tier-${index}-threshold`}
                                                        label="Tope de ventas"
                                                        error={errors[`tiers.${index}.threshold_amount`]}
                                                    >
                                                        <Input
                                                            id={`tier-${index}-threshold`}
                                                            type="number"
                                                            step="0.01"
                                                            min="1"
                                                            inputMode="decimal"
                                                            value={tier.threshold_amount}
                                                            onChange={(e) => setTier(index, 'threshold_amount', e.target.value)}
                                                        />
                                                    </Field>

                                                    <Field
                                                        id={`tier-${index}-reward`}
                                                        label={isPercentTier ? 'Porcentaje del excedente' : 'Comisión'}
                                                        error={errors[`tiers.${index}.reward_value`]}
                                                    >
                                                        <Input
                                                            id={`tier-${index}-reward`}
                                                            type="number"
                                                            step="0.01"
                                                            min={isPercentTier ? '0.01' : '1'}
                                                            max={isPercentTier ? '100' : undefined}
                                                            inputMode="decimal"
                                                            value={tier.reward_value}
                                                            onChange={(e) => setTier(index, 'reward_value', e.target.value)}
                                                        />
                                                    </Field>

                                                    {!isPercentTier && data.tiers.length > 1 && (
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="icon"
                                                            aria-label={`Quitar el tope ${index + 1}`}
                                                            onClick={() => removeTier(index)}
                                                        >
                                                            <Trash2 className="size-4" />
                                                        </Button>
                                                    )}
                                                </div>
                                            </div>
                                        ))}

                                        {errors.tiers && <p role="alert" className="text-sm text-danger">{errors.tiers}</p>}

                                        {!isPercentTier && data.tiers.length < 10 && (
                                            <Button type="button" variant="outline" size="sm" onClick={addTier}>
                                                <Plus className="size-4" />Agregar tope
                                            </Button>
                                        )}
                                    </div>
                                )}
                            </>
                        )}

                        <div className="flex items-center justify-between gap-4 rounded-lg border p-4">
                            <div className="space-y-1">
                                <Label htmlFor="shows_widget">Mostrarle su widget de ganancias</Label>
                                <p className="text-xs text-muted-foreground">
                                    {widgetGloballyOn
                                        ? 'Verá en su dashboard cuánto lleva ganado en el mes en curso.'
                                        : 'El interruptor general de Ajustes está apagado, así que ahora mismo ningún vendedor ve su widget.'}
                                </p>
                            </div>
                            <Switch
                                id="shows_widget"
                                checked={data.shows_widget}
                                onCheckedChange={(checked) => setData('shows_widget', checked)}
                            />
                        </div>

                        <Button type="submit" disabled={processing}>
                            {processing && <Loader2 className="size-4 animate-spin" />}
                            Guardar esquema
                        </Button>
                    </form>
                </CardContent>
            </Card>
        </AppLayout>
    );
}
```

- [x] **Step 7: Corre la prueba**

Run: `php artisan test --filter=CompensationProfileTest`
Expected: PASS (12 pruebas).

> Si `it('renders the form with the saved scheme')` falla con un error de Ziggy sobre `payroll.index`, es porque el breadcrumb la referencia y esa ruta llega en la Tarea 7. Deja el breadcrumb sin `href` (`{ label: 'Nómina' }`) hasta terminar la Tarea 7 y vuelve a ponerlo entonces.

- [x] **Step 8: Commit**

```bash
git add app/Http/Requests/UpdateCompensationProfileRequest.php app/Actions/SaveCompensationProfile.php app/Http/Controllers/CompensationProfileController.php resources/js/Pages/Payroll/Compensation.jsx routes/web.php tests/Feature/CompensationProfileTest.php
git commit -m "feat: configura el esquema de pago de un vendedor

Los topes se reemplazan en bloque, no se fusionan: el formulario manda
la lista completa. Los campos del esquema que no se eligio se anulan
antes de validar, para no guardar una tasa que despues nadie sabe si
aplica.

Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>"
```

---

## Task 7: Pantalla de nómina

**Files:**
- Create: `app/Http/Controllers/PayrollController.php`
- Create: `resources/js/Pages/Payroll/Index.jsx`
- Modify: `routes/web.php`, `resources/js/Components/AppSidebar.jsx`, `tests/Pest.php`, `database/factories/PayrollPaymentFactory.php`
- Test: `tests/Feature/PayrollScreenTest.php`

**Interfaces:**
- Consumes: `PayCycle`, `Earnings`, `Sale::subtotalsByUser`, `CompensationProfile`, `PayrollPayment`.
- Produces:
  - Ruta `payroll.index` (`GET /nomina`), con el ciclo en `?cycle=YYYY-MM`.
  - Página Inertia `Payroll/Index` con props `cycle` (`{value, label, is_open}`), `cycleOptions`, `rows`, `pendingCycles`.
  - Cada fila de `rows`: `{id, name, branch, is_active, scheme, scheme_tone, sales_total, calculated, breakdown, status, payment}`. `status` es `'en_curso' | 'pendiente' | 'pagado' | 'sin_configurar'`.

- [x] **Step 0: Prepara el terreno de pruebas**

Esta pantalla es la primera que **cuenta vendedores**, y eso destapa dos trampas que hay que desarmar antes de escribir la prueba.

**a) Vendedores fantasma.** `UserFactory` nace con `role => Vendedor`, así que cualquier `User::factory()` anidada siembra un vendedor de más que después aparece en la nómina y corre las filas de sitio. `PayrollPaymentFactory` lo hace dos veces. Cámbiala para que `paid_by_id` y `voided_by_id` creen **Admins**, que además es lo correcto: a la nómina la registra un administrador, no un vendedor.

En `database/factories/PayrollPaymentFactory.php`, agrega el import `use App\Enums\Role;` y cambia esas dos líneas:

```php
            'paid_by_id' => User::factory()->state(['role' => Role::Admin]),
```

```php
    public function voided(string $reason = 'Monto equivocado'): static
    {
        return $this->state(fn (): array => [
            'voided_at' => now(),
            // Admin y no el vendedor por defecto de UserFactory: quien anula
            // es un administrador, y un Vendedor de mas ensucia toda prueba
            // que cuente cuantos hay.
            'voided_by_id' => User::factory()->state(['role' => Role::Admin]),
            'void_reason' => $reason,
        ]);
    }
```

**b) Los montos pierden el tipo al viajar.** `AssertableInertia::fromTestResponse()` reconstruye la página con `json_decode(json_encode(...), true)` sin `JSON_PRESERVE_ZERO_FRACTION`, así que un float sin centavos como `15000000.0` vuelve como `int`. Como `where()` compara con `assertSame`, la aserción falla siempre. El flag está dentro del paquete: no hay gancho de aplicación que lo cambie, a diferencia del cast JSON de la Tarea 2.

Lo que importa es el valor, no el tipo con el que sobrevivió al transporte. Agrega este helper al final de `tests/Pest.php`, junto a `cashPayment()`:

```php
/**
 * Compara un monto de una prop de Inertia sin depender del tipo.
 *
 * AssertableInertia reconstruye la pagina con json_encode/json_decode sin
 * JSON_PRESERVE_ZERO_FRACTION, asi que un float sin centavos (15000000.0)
 * vuelve como int y where() lo compara con assertSame. La holgura de medio
 * centavo es el mismo criterio que usa RegisterSale para cuadrar pagos.
 */
function money(float $expected): Closure
{
    return fn ($actual): bool => abs((float) $actual - $expected) < 0.005;
}
```

- [x] **Step 1: Escribe la prueba**

`tests/Feature/PayrollScreenTest.php`:

```php
<?php

use App\Enums\CommissionType;
use App\Enums\Role;
use App\Models\CommissionTier;
use App\Models\CompensationProfile;
use App\Models\PayrollPayment;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\User;

beforeEach(function (): void {
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->travelTo('2026-08-05 15:00:00');
});

/**
 * Una venta del vendedor en la fecha dada.
 *
 * Fija el turno al mismo vendedor a proposito: SaleFactory crea un
 * Shift::factory() propio y UserFactory nace con rol Vendedor, asi que
 * dejarlo por defecto sembraria un vendedor fantasma que despues aparece
 * en la nomina y corre las filas de sitio.
 */
function sellerSale(User $seller, float $subtotal, string $createdAt): void
{
    Sale::factory()->create([
        'user_id' => $seller->id,
        'shift_id' => Shift::factory()->for($seller),
        'subtotal' => $subtotal,
        'created_at' => $createdAt,
    ]);
}

it('opens on the last closed cycle, not the current month', function () {
    // Si hoy es 5 de agosto, lo que hay por pagar es julio.
    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page
            ->component('Payroll/Index')
            ->where('cycle.value', '2026-07')
            ->where('cycle.label', 'Julio 2026')
            ->where('cycle.is_open', false));
});

it('marks the current month as open and offers no payment', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->commission()->for($seller)->create();

    $this->actingAs($this->admin)->get(route('payroll.index', ['cycle' => '2026-08']))
        ->assertInertia(fn ($page) => $page
            ->where('cycle.is_open', true)
            ->where('rows.0.status', 'en_curso'));
});

it('falls back to the last closed cycle for a bogus or future cycle', function () {
    $this->actingAs($this->admin)->get(route('payroll.index', ['cycle' => 'no-es-un-ciclo']))
        ->assertInertia(fn ($page) => $page->where('cycle.value', '2026-07'));

    $this->actingAs($this->admin)->get(route('payroll.index', ['cycle' => '2027-01']))
        ->assertInertia(fn ($page) => $page->where('cycle.value', '2026-07'));
});

it('calculates each seller row with their scheme', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    $profile = CompensationProfile::factory()->fixed(1400000, CommissionType::Fixed)->for($seller)->create();
    CommissionTier::factory()->for($profile, 'profile')->create(['threshold_amount' => 10000000, 'reward_value' => 100000]);
    CommissionTier::factory()->for($profile, 'profile')->create(['threshold_amount' => 15000000, 'reward_value' => 150000]);

    sellerSale($seller, 15000000, '2026-07-15 15:00:00');

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.sales_total', money(15000000))
            ->where('rows.0.calculated', money(1650000))
            ->where('rows.0.status', 'pendiente')
            ->has('rows.0.breakdown', 3));
});

it('shows a seller with no scheme as unconfigured', function () {
    User::factory()->create(['role' => Role::Vendedor]);

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.status', 'sin_configurar')
            ->where('rows.0.calculated', null));
});

it('shows a paid cycle with its folio', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->commission()->for($seller)->create();
    $payment = PayrollPayment::factory()->create(['user_id' => $seller->id, 'cycle' => '2026-07']);

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.status', 'pagado')
            ->where('rows.0.payment.folio', $payment->folio()));
});

it('treats a voided payment as still pending', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->commission()->for($seller)->create();
    PayrollPayment::factory()->voided()->create(['user_id' => $seller->id, 'cycle' => '2026-07']);

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page->where('rows.0.status', 'pendiente'));
});

it('lists every closed cycle the seller still has unpaid', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    $profile = CompensationProfile::factory()->commission()->for($seller)->create();
    $profile->forceFill(['created_at' => '2026-05-01 12:00:00'])->save();

    PayrollPayment::factory()->create(['user_id' => $seller->id, 'cycle' => '2026-06']);

    // Mayo y julio quedaron sin pagar; junio ya se pago.
    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page->where('pendingCycles', ['2026-07', '2026-05']));
});

it('keeps an inactive seller on the payroll', function () {
    // A alguien que desactivaste el 20 le sigues debiendo el mes.
    $seller = User::factory()->create(['role' => Role::Vendedor, 'is_active' => false]);
    CompensationProfile::factory()->commission()->for($seller)->create();

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page->has('rows', 1)->where('rows.0.is_active', false));
});

it('leaves deleted sellers out', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->commission()->for($seller)->create();
    $seller->delete();

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page->has('rows', 0));
});

it('forbids a seller', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Vendedor]))
        ->get(route('payroll.index'))->assertForbidden();
});
```

- [x] **Step 2: Corre la prueba y verifica que falla**

Run: `php artisan test --filter=PayrollScreenTest`
Expected: FAIL con `Route [payroll.index] not defined`.

- [x] **Step 3: Escribe el controlador**

`app/Http/Controllers/PayrollController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\CompensationProfile;
use App\Models\PayrollPayment;
use App\Models\Sale;
use App\Models\User;
use App\Support\Earnings;
use App\Support\PayCycle;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class PayrollController extends Controller
{
    /** Hasta doce ciclos atras: mas alla no hay nomina que cobrar. */
    private const LOOKBACK = 11;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', CompensationProfile::class);

        $cycle = $this->resolveCycle($request->query('cycle'));
        $isOpen = ! PayCycle::isClosed($cycle);

        $sellers = User::query()
            ->where('role', Role::Vendedor)
            ->with(['branch:id,name', 'compensationProfile.tiers'])
            ->orderBy('name')
            ->get();

        $sales = Sale::subtotalsByUser($cycle);

        $payments = PayrollPayment::query()->live()
            ->where('cycle', $cycle)
            ->whereIn('user_id', $sellers->pluck('id'))
            ->get()
            ->keyBy('user_id');

        return Inertia::render('Payroll/Index', [
            'cycle' => [
                'value' => $cycle,
                'label' => PayCycle::label($cycle),
                'is_open' => $isOpen,
            ],
            'cycleOptions' => $this->cycleOptions(),
            'rows' => $sellers->map(function (User $seller) use ($sales, $payments, $isOpen): array {
                $profile = $seller->compensationProfile;
                $salesTotal = (float) ($sales->get($seller->id) ?? 0);
                $payment = $payments->get($seller->id);
                $earnings = $profile === null ? null : Earnings::for($profile, $salesTotal);

                return [
                    'id' => $seller->id,
                    'name' => $seller->name,
                    'branch' => $seller->branch?->name,
                    'is_active' => $seller->is_active,
                    'scheme' => $profile?->type->label(),
                    'scheme_tone' => $profile?->type->tone(),
                    'sales_total' => $salesTotal,
                    'calculated' => $earnings['total'] ?? null,
                    'breakdown' => $earnings['breakdown'] ?? null,
                    'status' => match (true) {
                        $profile === null => 'sin_configurar',
                        $payment !== null => 'pagado',
                        $isOpen => 'en_curso',
                        default => 'pendiente',
                    },
                    'payment' => $payment === null ? null : [
                        'id' => $payment->id,
                        'folio' => $payment->folio(),
                        'paid_amount' => (float) $payment->paid_amount,
                    ],
                ];
            })->all(),
            'pendingCycles' => $this->pendingCycles($sellers),
        ]);
    }

    /**
     * El ciclo pedido, o el ultimo cerrado si viene ausente, mal escrito o en
     * el futuro. Un mes en curso se acepta: se puede mirar, no liquidar.
     */
    private function resolveCycle(?string $requested): string
    {
        $default = PayCycle::lastClosed();

        if ($requested === null || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $requested) !== 1) {
            return $default;
        }

        return $requested > PayCycle::current() ? $default : $requested;
    }

    /**
     * Los doce ciclos mas recientes, del mas nuevo al mas viejo, sin bajar
     * del mes de la primera venta registrada.
     *
     * @return array<int, array{value: string, label: string}>
     */
    private function cycleOptions(): array
    {
        $current = PayCycle::current();
        $floor = PayCycle::shift($current, -self::LOOKBACK);
        $firstSale = Sale::query()->min('created_at');

        if ($firstSale !== null) {
            $floor = max($floor, CarbonImmutable::parse($firstSale)
                ->setTimezone(config('aroma.timezone'))
                ->format(PayCycle::FORMAT));
        }

        return collect(PayCycle::range($floor, $current))
            ->reverse()
            ->map(fn (string $option): array => [
                'value' => $option,
                'label' => PayCycle::label($option).($option === $current ? ' · En curso' : ''),
            ])
            ->values()
            ->all();
    }

    /**
     * Ciclos cerrados que algun vendedor todavia tiene sin liquidar, del mas
     * reciente al mas viejo.
     *
     * Cuenta desde el mes en que cada vendedor quedo configurado: antes de
     * eso no habia nada que pagarle. Un ciclo anulado vuelve a aparecer aqui,
     * que es exactamente lo que debe pasar.
     *
     * @param  Collection<int, User>  $sellers
     * @return array<int, string>
     */
    private function pendingCycles(Collection $sellers): array
    {
        $lastClosed = PayCycle::lastClosed();
        $floor = PayCycle::shift($lastClosed, -self::LOOKBACK);

        $paid = PayrollPayment::query()->live()
            ->whereIn('user_id', $sellers->pluck('id'))
            ->get(['user_id', 'cycle'])
            ->map(fn (PayrollPayment $payment): string => "{$payment->user_id}:{$payment->cycle}")
            ->flip();

        $pending = [];

        foreach ($sellers as $seller) {
            $profile = $seller->compensationProfile;

            if ($profile === null) {
                continue;
            }

            $from = max($floor, $profile->created_at
                ->setTimezone(config('aroma.timezone'))
                ->format(PayCycle::FORMAT));

            foreach (PayCycle::range($from, $lastClosed) as $cycle) {
                if (! $paid->has("{$seller->id}:{$cycle}")) {
                    $pending[$cycle] = true;
                }
            }
        }

        krsort($pending);

        return array_keys($pending);
    }
}
```

En `routes/web.php` agrega el import `use App\Http\Controllers\PayrollController;` y esta ruta justo **antes** de las dos de `compensation`:

```php
    Route::get('/nomina', [PayrollController::class, 'index'])->name('payroll.index');
```

- [x] **Step 4: Escribe la pantalla**

`resources/js/Pages/Payroll/Index.jsx`:

```jsx
import { Link, router } from '@inertiajs/react';
import { AlertTriangle, HandCoins, Settings2 } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { formatCurrency } from '@/lib/format';

const STATUS = {
    en_curso: { label: 'En curso', className: 'bg-info-soft text-info' },
    pendiente: { label: 'Pendiente', className: 'bg-warning-soft text-warning' },
    pagado: { label: 'Pagado', className: 'bg-success-soft text-success' },
    sin_configurar: { label: 'Sin configurar', className: 'bg-muted text-muted-foreground' },
};

const TONE_CLASS = {
    primary: 'bg-primary-soft text-primary',
    secondary: 'bg-secondary-soft text-secondary',
    info: 'bg-info-soft text-info',
    warning: 'bg-warning-soft text-warning',
};

export default function Index({ cycle, cycleOptions, rows, pendingCycles }) {
    const chooseCycle = (value) =>
        router.get(route('payroll.index'), { cycle: value }, { preserveState: true, preserveScroll: true, replace: true });

    const pendingLabels = pendingCycles
        .map((value) => cycleOptions.find((option) => option.value === value)?.label ?? value)
        .join(', ');

    return (
        <AppLayout title="Nómina" breadcrumbs={[{ label: 'Finanzas' }, { label: 'Nómina' }]}>
            <PageHeader
                title="Nómina"
                description="Lo que se le debe a cada vendedor en el ciclo seleccionado."
            />

            {pendingCycles.length > 0 && (
                <div className="mb-4 flex items-start gap-3 rounded-lg border border-warning/40 bg-warning-soft p-4 text-sm text-warning">
                    <AlertTriangle className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                    <p>
                        <strong>
                            {pendingCycles.length === 1 ? '1 ciclo sin liquidar' : `${pendingCycles.length} ciclos sin liquidar`}
                        </strong>
                        : {pendingLabels}.
                    </p>
                </div>
            )}

            <Card className="rounded-lg">
                <CardContent className="flex flex-wrap items-center gap-3 p-6 pb-0">
                    <Select value={cycle.value} onValueChange={chooseCycle}>
                        <SelectTrigger className="w-56" aria-label="Elegir ciclo"><SelectValue /></SelectTrigger>
                        <SelectContent>
                            {cycleOptions.map((option) => (
                                <SelectItem key={option.value} value={option.value}>{option.label}</SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    {cycle.is_open && (
                        <p className="text-xs text-muted-foreground">
                            Este mes todavía está abierto. Vas a poder liquidarlo cuando cierre.
                        </p>
                    )}
                </CardContent>

                {rows.length === 0 ? (
                    <EmptyState
                        icon={HandCoins}
                        title="No hay vendedores"
                        description="Crea usuarios con rol Vendedor para poder liquidarles el mes."
                    />
                ) : (
                    <div className="mt-4 overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Vendedor</TableHead>
                                    <TableHead>Esquema</TableHead>
                                    <TableHead className="text-right">Ventas del ciclo</TableHead>
                                    <TableHead className="text-right">Calculado</TableHead>
                                    <TableHead>Estado</TableHead>
                                    <TableHead className="text-right">Acciones</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows.map((row) => (
                                    <TableRow key={row.id}>
                                        <TableCell>
                                            <p className="font-medium">{row.name}</p>
                                            <p className="text-xs text-muted-foreground">
                                                {row.branch ?? 'Sin sucursal'}
                                                {!row.is_active && ' · Inactivo'}
                                            </p>
                                        </TableCell>
                                        <TableCell>
                                            {row.scheme ? (
                                                <Badge variant="outline" className={TONE_CLASS[row.scheme_tone] ?? TONE_CLASS.primary}>
                                                    {row.scheme}
                                                </Badge>
                                            ) : (
                                                <span className="text-muted-foreground">—</span>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">{formatCurrency(row.sales_total)}</TableCell>
                                        <TableCell className="text-right font-medium tabular-nums">
                                            {row.calculated === null ? '—' : formatCurrency(row.calculated)}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="outline" className={STATUS[row.status].className}>
                                                {STATUS[row.status].label}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <Button variant="ghost" size="sm" asChild>
                                                <Link href={route('compensation.edit', row.id)}>
                                                    <Settings2 className="size-4" />Configurar
                                                </Link>
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </Card>
        </AppLayout>
    );
}
```

> El botón **Pagar** y el de **Desprendible** entran en las Tareas 8 y 12; por ahora la columna de acciones solo lleva *Configurar*.

- [x] **Step 5: Agrega la entrada al sidebar**

En `resources/js/Components/AppSidebar.jsx`, suma `HandCoins` a los iconos importados de `lucide-react` y cambia el grupo Finanzas:

```jsx
                {(can.viewExpenses || can.viewPayroll) && (
                    <SidebarGroup>
                        <SidebarGroupLabel>Finanzas</SidebarGroupLabel>
                        <SidebarMenu>
                            {can.viewExpenses && (
                                <NavLink href={route('expenses.index')} icon={Wallet} label="Gastos" active={isActive('/gastos')} />
                            )}
                            {can.viewPayroll && (
                                <NavLink href={route('payroll.index')} icon={HandCoins} label="Nómina" active={isActive('/nomina')} />
                            )}
                        </SidebarMenu>
                    </SidebarGroup>
                )}
```

- [x] **Step 6: Restaura el breadcrumb de la Tarea 6**

Si en la Tarea 6 dejaste el breadcrumb de `Payroll/Compensation.jsx` sin `href`, vuelve a ponerlo ahora que `payroll.index` existe:

```jsx
breadcrumbs={[{ label: 'Finanzas' }, { label: 'Nómina', href: route('payroll.index') }, { label: seller.name }]}
```

- [x] **Step 7: Corre las pruebas**

Run: `php artisan test --filter="PayrollScreenTest|CompensationProfileTest"`
Expected: PASS (11 + 12 pruebas).

- [x] **Step 8: Commit**

```bash
git add app/Http/Controllers/PayrollController.php resources/js/Pages/Payroll routes/web.php resources/js/Components/AppSidebar.jsx tests/Feature/PayrollScreenTest.php
git commit -m "feat: agrega la pantalla de nomina por ciclo

Abre en el ultimo ciclo cerrado y no en el mes en curso: si hoy es 5 de
agosto, lo que hay por pagar es julio. Avisa de los ciclos atrasados
porque el pago se demora y la pantalla no puede depender de que el
dueno recuerde cuales faltan.

Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>"
```

---

## Task 8: Registrar el pago

**Files:**
- Create: `app/Actions/RegisterPayrollPayment.php`
- Create: `app/Http/Requests/StorePayrollPaymentRequest.php`
- Create: `app/Http/Controllers/PayrollPaymentController.php`
- Create: `resources/js/Components/PayrollPayDialog.jsx`
- Modify: `routes/web.php`, `resources/js/Pages/Payroll/Index.jsx`
- Test: `tests/Feature/RegisterPayrollPaymentTest.php`

**Interfaces:**
- Consumes: `Earnings`, `PayCycle`, `Sale::subtotalsByUser`, `CompensationProfile`, `PayrollPayment`.
- Produces:
  - Ruta `payroll-payments.store` (`POST /nomina/{user}/pagar`), cuerpo `{cycle, paid_amount, note}`.
  - `RegisterPayrollPayment::handle(User $actor, User $seller, string $cycle, float $paidAmount, ?string $note): PayrollPayment`.
  - `PayrollPayDialog` — props `row`, `cycle`, `open`, `onOpenChange`.

- [x] **Step 1: Escribe la prueba**

`tests/Feature/RegisterPayrollPaymentTest.php`:

```php
<?php

use App\Enums\CommissionType;
use App\Enums\CompensationType;
use App\Enums\Role;
use App\Models\CommissionTier;
use App\Models\CompensationProfile;
use App\Models\PayrollPayment;
use App\Models\Sale;
use App\Models\User;

beforeEach(function (): void {
    $this->travelTo('2026-08-05 15:00:00');
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->seller = User::factory()->create(['role' => Role::Vendedor]);
});

/** Salario fijo de 1.400.000 con topes acumulables de 10M/100k y 15M/150k. */
function fixedScheme(User $seller): CompensationProfile
{
    $profile = CompensationProfile::factory()
        ->fixed(1400000, CommissionType::Fixed)->for($seller)->create();

    CommissionTier::factory()->for($profile, 'profile')->create(['threshold_amount' => 10000000, 'reward_value' => 100000]);
    CommissionTier::factory()->for($profile, 'profile')->create(['threshold_amount' => 15000000, 'reward_value' => 150000]);

    return $profile;
}

it('freezes the calculation when the payment is registered', function () {
    fixedScheme($this->seller);
    Sale::factory()->create(['user_id' => $this->seller->id, 'subtotal' => 15000000, 'created_at' => '2026-07-15 15:00:00']);

    $this->actingAs($this->admin)
        ->post(route('payroll-payments.store', $this->seller), [
            'cycle' => '2026-07',
            'paid_amount' => '1650000',
        ])->assertRedirect();

    $payment = PayrollPayment::sole();

    expect($payment->compensation_type)->toBe(CompensationType::Fixed)
        ->and((float) $payment->sales_total)->toBe(15000000.0)
        ->and((float) $payment->base_salary)->toBe(1400000.0)
        ->and((float) $payment->commission_total)->toBe(250000.0)
        ->and((float) $payment->calculated_amount)->toBe(1650000.0)
        ->and((float) $payment->paid_amount)->toBe(1650000.0)
        ->and($payment->breakdown)->toHaveCount(3)
        ->and($payment->paid_by_id)->toBe($this->admin->id)
        ->and($payment->paid_at)->not->toBeNull();
});

it('ignores the amount the browser claims and recomputes it', function () {
    fixedScheme($this->seller);
    Sale::factory()->create(['user_id' => $this->seller->id, 'subtotal' => 15000000, 'created_at' => '2026-07-15 15:00:00']);

    $this->actingAs($this->admin)
        ->post(route('payroll-payments.store', $this->seller), [
            'cycle' => '2026-07',
            'calculated_amount' => '99999999',
            'paid_amount' => '1650000',
        ])->assertRedirect();

    expect((float) PayrollPayment::sole()->calculated_amount)->toBe(1650000.0);
});

it('refuses to liquidate a cycle that has not closed', function () {
    CompensationProfile::factory()->commission()->for($this->seller)->create();

    $this->actingAs($this->admin)
        ->post(route('payroll-payments.store', $this->seller), [
            'cycle' => '2026-08',
            'paid_amount' => '100000',
        ])->assertSessionHasErrors('cycle');

    expect(PayrollPayment::count())->toBe(0);
});

it('demands a justification when the amount differs', function () {
    fixedScheme($this->seller);
    Sale::factory()->create(['user_id' => $this->seller->id, 'subtotal' => 15000000, 'created_at' => '2026-07-15 15:00:00']);

    $this->actingAs($this->admin)
        ->post(route('payroll-payments.store', $this->seller), [
            'cycle' => '2026-07',
            'paid_amount' => '1600000',
        ])->assertSessionHasErrors('note');

    expect(PayrollPayment::count())->toBe(0);
});

it('records the adjustment in both directions with its justification', function () {
    fixedScheme($this->seller);
    Sale::factory()->create(['user_id' => $this->seller->id, 'subtotal' => 15000000, 'created_at' => '2026-07-15 15:00:00']);

    $this->actingAs($this->admin)
        ->post(route('payroll-payments.store', $this->seller), [
            'cycle' => '2026-07',
            'paid_amount' => '1600000',
            'note' => 'Descuento por loción personal',
        ])->assertRedirect();

    $payment = PayrollPayment::sole();

    expect($payment->difference())->toBe(-50000.0)
        ->and($payment->note)->toBe('Descuento por loción personal');
});

it('accepts a payment equal to the calculation with no justification', function () {
    CompensationProfile::factory()->commission(3)->for($this->seller)->create();
    Sale::factory()->create(['user_id' => $this->seller->id, 'subtotal' => 10000000, 'created_at' => '2026-07-15 15:00:00']);

    $this->actingAs($this->admin)
        ->post(route('payroll-payments.store', $this->seller), [
            'cycle' => '2026-07',
            'paid_amount' => '300000',
        ])->assertRedirect();

    expect((float) PayrollPayment::sole()->paid_amount)->toBe(300000.0);
});

it('allows only one live payment per cycle', function () {
    CompensationProfile::factory()->commission()->for($this->seller)->create();
    PayrollPayment::factory()->create(['user_id' => $this->seller->id, 'cycle' => '2026-07']);

    $this->actingAs($this->admin)
        ->post(route('payroll-payments.store', $this->seller), [
            'cycle' => '2026-07',
            'paid_amount' => '0',
        ])->assertSessionHasErrors('cycle');

    expect(PayrollPayment::count())->toBe(1);
});

it('lets a voided cycle be paid again', function () {
    CompensationProfile::factory()->commission()->for($this->seller)->create();
    PayrollPayment::factory()->voided()->create(['user_id' => $this->seller->id, 'cycle' => '2026-07']);

    $this->actingAs($this->admin)
        ->post(route('payroll-payments.store', $this->seller), [
            'cycle' => '2026-07',
            'paid_amount' => '0',
        ])->assertRedirect();

    expect(PayrollPayment::live()->count())->toBe(1)
        ->and(PayrollPayment::count())->toBe(2);
});

it('refuses to pay a seller with no scheme', function () {
    $this->actingAs($this->admin)
        ->post(route('payroll-payments.store', $this->seller), [
            'cycle' => '2026-07',
            'paid_amount' => '100000',
        ])->assertSessionHasErrors('cycle');
});

it('does not change an old payment when the scheme changes later', function () {
    $profile = fixedScheme($this->seller);
    Sale::factory()->create(['user_id' => $this->seller->id, 'subtotal' => 15000000, 'created_at' => '2026-07-15 15:00:00']);

    $this->actingAs($this->admin)
        ->post(route('payroll-payments.store', $this->seller), ['cycle' => '2026-07', 'paid_amount' => '1650000']);

    $profile->update(['base_salary' => 3000000]);
    $profile->tiers()->delete();

    expect((float) PayrollPayment::sole()->calculated_amount)->toBe(1650000.0)
        ->and(PayrollPayment::sole()->breakdown)->toHaveCount(3);
});

it('forbids a seller from paying themselves', function () {
    CompensationProfile::factory()->commission()->for($this->seller)->create();

    $this->actingAs($this->seller)
        ->post(route('payroll-payments.store', $this->seller), [
            'cycle' => '2026-07',
            'paid_amount' => '100000',
        ])->assertForbidden();
});
```

- [x] **Step 2: Corre la prueba y verifica que falla**

Run: `php artisan test --filter=RegisterPayrollPaymentTest`
Expected: FAIL con `Route [payroll-payments.store] not defined`.

- [x] **Step 3: Escribe la Action**

`app/Actions/RegisterPayrollPayment.php`:

```php
<?php

namespace App\Actions;

use App\Models\PayrollPayment;
use App\Models\Sale;
use App\Models\User;
use App\Support\Earnings;
use App\Support\PayCycle;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegisterPayrollPayment
{
    /**
     * Liquida un ciclo cerrado y congela el resultado.
     *
     * El monto calculado nunca llega del navegador: se vuelve a computar
     * aqui con el esquema vigente. Si alguien manipulara la cifra en
     * pantalla, lo unico que lograria es una diferencia que exige
     * justificacion.
     *
     * @throws ValidationException si el ciclo sigue abierto, el vendedor no
     *                             tiene esquema, ya hay un pago vigente o
     *                             falta la justificacion del ajuste.
     */
    public function handle(User $actor, User $seller, string $cycle, float $paidAmount, ?string $note): PayrollPayment
    {
        if (! PayCycle::isClosed($cycle)) {
            throw ValidationException::withMessages([
                'cycle' => 'Solo puedes liquidar un ciclo que ya cerró.',
            ]);
        }

        $profile = $seller->compensationProfile()->with('tiers')->first();

        if ($profile === null) {
            throw ValidationException::withMessages([
                'cycle' => 'Este vendedor todavía no tiene un esquema de pago configurado.',
            ]);
        }

        $salesTotal = (float) (Sale::subtotalsByUser($cycle, $seller->id)->get($seller->id) ?? 0);
        $earnings = Earnings::for($profile, $salesTotal);

        $paid = round($paidAmount, 2);
        $note = trim((string) $note);

        // El medio centavo de holgura es el mismo criterio con el que
        // RegisterSale compara los pagos contra el subtotal.
        if (abs($paid - $earnings['total']) >= 0.005 && $note === '') {
            throw ValidationException::withMessages([
                'note' => 'Escribe por qué el monto pagado es distinto del calculado.',
            ]);
        }

        return DB::transaction(function () use ($actor, $seller, $cycle, $earnings, $profile, $paid, $note): PayrollPayment {
            // La comprobacion va dentro de la transaccion: hacerla antes deja
            // una ventana en la que dos pestanas abiertas pagan el mismo
            // ciclo dos veces.
            $taken = PayrollPayment::query()->live()
                ->where('user_id', $seller->id)
                ->where('cycle', $cycle)
                ->lockForUpdate()
                ->exists();

            if ($taken) {
                throw ValidationException::withMessages([
                    'cycle' => 'Este ciclo ya tiene un pago registrado. Anúlalo si necesitas corregirlo.',
                ]);
            }

            return PayrollPayment::create([
                'user_id' => $seller->id,
                'cycle' => $cycle,
                'compensation_type' => $profile->type,
                'sales_total' => $earnings['sales_total'],
                'base_salary' => $earnings['base_salary'],
                'commission_total' => $earnings['commission_total'],
                'calculated_amount' => $earnings['total'],
                'paid_amount' => $paid,
                'breakdown' => $earnings['breakdown'],
                'note' => $note === '' ? null : $note,
                // La fecha la pone el servidor: una fecha de pago editable
                // convierte el historial en algo que no sirve para probar
                // cuando se pago.
                'paid_at' => now(),
                'paid_by_id' => $actor->id,
            ]);
        });
    }
}
```

- [x] **Step 4: Escribe el Form Request y el controlador**

`app/Http/Requests/StorePayrollPaymentRequest.php`:

```php
<?php

namespace App\Http\Requests;

use App\Models\PayrollPayment;
use Illuminate\Foundation\Http\FormRequest;

class StorePayrollPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', PayrollPayment::class);
    }

    public function rules(): array
    {
        return [
            'cycle' => ['required', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            // El techo es un guardia contra el cero de mas al escribir, no
            // un limite de negocio.
            'paid_amount' => ['required', 'numeric', 'gte:0', 'max:99999999.99', 'decimal:0,2'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'cycle.regex' => 'El ciclo no tiene un formato válido.',
            'paid_amount.max' => 'Revisa el monto: parece tener un cero de más.',
        ];
    }
}
```

`app/Http/Controllers/PayrollPaymentController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Actions\RegisterPayrollPayment;
use App\Enums\Role;
use App\Http\Requests\StorePayrollPaymentRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

class PayrollPaymentController extends Controller
{
    public function store(
        StorePayrollPaymentRequest $request,
        User $user,
        RegisterPayrollPayment $action,
    ): RedirectResponse {
        abort_unless($user->role === Role::Vendedor, 404);

        $data = $request->validated();

        $payment = $action->handle(
            $request->user(),
            $user,
            $data['cycle'],
            (float) $data['paid_amount'],
            $data['note'] ?? null,
        );

        return back()->with('success', "Pago registrado con folio {$payment->folio()}.");
    }
}
```

En `routes/web.php` agrega el import `use App\Http\Controllers\PayrollPaymentController;` y esta ruta después de las de `compensation`:

```php
    Route::post('/nomina/{user}/pagar', [PayrollPaymentController::class, 'store'])->name('payroll-payments.store');
```

- [x] **Step 5: Escribe el diálogo**

`resources/js/Components/PayrollPayDialog.jsx`:

```jsx
import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { formatCurrency, round2 } from '@/lib/format';

export default function PayrollPayDialog({ row, cycle, open, onOpenChange }) {
    const form = useForm({ cycle: cycle.value, paid_amount: '', note: '' });
    const { data, setData, processing, errors } = form;

    // El monto arranca igual al calculado: el caso comun es confirmar sin
    // tocar nada.
    useEffect(() => {
        if (open) {
            form.setDefaults({ cycle: cycle.value, paid_amount: String(row.calculated), note: '' });
            form.reset();
            form.clearErrors();
        }
    }, [open, row.id, cycle.value]);

    const difference = round2(Number(data.paid_amount || 0) - row.calculated);
    const needsNote = difference !== 0;
    const canSubmit = data.paid_amount !== '' && (!needsNote || data.note.trim() !== '');

    const submit = (e) => {
        e.preventDefault();
        form.post(route('payroll-payments.store', row.id), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Pagar a {row.name} — {cycle.label}</DialogTitle>
                    <DialogDescription>
                        El monto sale de su esquema de pago y de lo que vendió en el ciclo.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-4">
                    <dl className="space-y-1.5 rounded-lg border p-4 text-sm">
                        <div className="flex justify-between gap-4">
                            <dt className="text-muted-foreground">Ventas del ciclo</dt>
                            <dd className="tabular-nums">{formatCurrency(row.sales_total)}</dd>
                        </div>
                        {row.breakdown.map((line, index) => (
                            <div key={index} className="flex justify-between gap-4">
                                <dt className="text-muted-foreground">
                                    {line.concepto}
                                    {line.detalle && <span className="block text-xs">{line.detalle}</span>}
                                </dt>
                                <dd className="tabular-nums">{formatCurrency(line.monto)}</dd>
                            </div>
                        ))}
                        <div className="flex justify-between gap-4 border-t pt-1.5 font-medium">
                            <dt>Calculado</dt>
                            <dd className="tabular-nums">{formatCurrency(row.calculated)}</dd>
                        </div>
                    </dl>

                    <div className="space-y-2">
                        <Label htmlFor="paid_amount">Monto a pagar</Label>
                        <Input
                            id="paid_amount"
                            type="number"
                            step="0.01"
                            min="0"
                            inputMode="decimal"
                            value={data.paid_amount}
                            onChange={(e) => setData('paid_amount', e.target.value)}
                            aria-invalid={Boolean(errors.paid_amount)}
                        />
                        {errors.paid_amount && <p role="alert" className="text-sm text-danger">{errors.paid_amount}</p>}
                        {errors.cycle && <p role="alert" className="text-sm text-danger">{errors.cycle}</p>}
                    </div>

                    {needsNote && (
                        <p className={`text-sm tabular-nums ${difference < 0 ? 'text-danger' : 'text-success'}`}>
                            Diferencia {difference < 0 ? '−' : '+'} {formatCurrency(Math.abs(difference))}
                        </p>
                    )}

                    <div className="space-y-2">
                        <Label htmlFor="note">
                            Justificación{needsNote ? '' : ' (opcional)'}
                        </Label>
                        <Textarea
                            id="note"
                            rows={2}
                            maxLength={500}
                            placeholder="Descuento por loción personal, adelanto del 15…"
                            value={data.note}
                            onChange={(e) => setData('note', e.target.value)}
                            aria-invalid={Boolean(errors.note)}
                        />
                        {errors.note && <p role="alert" className="text-sm text-danger">{errors.note}</p>}
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>Cancelar</Button>
                        <Button type="submit" disabled={processing || !canSubmit}>
                            {processing && <Loader2 className="size-4 animate-spin" />}
                            Marcar como pagado
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
```

- [x] **Step 6: Enchufa el botón en la nómina**

En `resources/js/Pages/Payroll/Index.jsx`:

1. Suma los imports:

```jsx
import { useState } from 'react';
import { AlertTriangle, HandCoins, Settings2, Wallet } from 'lucide-react';
import PayrollPayDialog from '@/Components/PayrollPayDialog';
```

2. Dentro del componente, antes del `return`:

```jsx
    const [paying, setPaying] = useState(null);
```

3. En la celda de acciones, antes del botón *Configurar*:

```jsx
                                            {row.status === 'pendiente' && (
                                                <Button variant="ghost" size="sm" onClick={() => setPaying(row)}>
                                                    <Wallet className="size-4" />Pagar
                                                </Button>
                                            )}
```

4. Justo antes de cerrar `</AppLayout>`:

```jsx
            {paying && (
                <PayrollPayDialog
                    open
                    row={paying}
                    cycle={cycle}
                    onOpenChange={(next) => !next && setPaying(null)}
                />
            )}
```

- [x] **Step 7: Corre la prueba**

Run: `php artisan test --filter=RegisterPayrollPaymentTest`
Expected: PASS (11 pruebas).

- [x] **Step 8: Commit**

```bash
git add app/Actions/RegisterPayrollPayment.php app/Http/Requests/StorePayrollPaymentRequest.php app/Http/Controllers/PayrollPaymentController.php resources/js/Components/PayrollPayDialog.jsx resources/js/Pages/Payroll/Index.jsx routes/web.php tests/Feature/RegisterPayrollPaymentTest.php
git commit -m "feat: liquida y congela el pago de un ciclo

El servidor recalcula el monto y guarda el suyo: el navegador solo
propone cuanto se paga de verdad. La comprobacion de pago unico va
dentro de la transaccion, para que dos pestanas abiertas no liquiden el
mismo ciclo dos veces.

Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>"
```

---

## Task 9: Anular el pago

**Files:**
- Create: `app/Actions/VoidPayrollPayment.php`
- Create: `app/Http/Requests/VoidPayrollPaymentRequest.php`
- Create: `app/Http/Controllers/PayrollPaymentVoidController.php`
- Create: `resources/js/Components/PayrollVoidDialog.jsx`
- Modify: `routes/web.php`, `resources/js/Pages/Payroll/Index.jsx`
- Test: `tests/Feature/VoidPayrollPaymentTest.php`

**Interfaces:**
- Consumes: `PayrollPayment`, `PayrollPaymentPolicy::void`.
- Produces:
  - Ruta `payroll-payments.void` (`PATCH /pagos/{payrollPayment}/anular`), cuerpo `{void_reason}`.
  - `VoidPayrollPayment::handle(User $actor, PayrollPayment $payment, string $reason): PayrollPayment`.

- [x] **Step 1: Escribe la prueba**

`tests/Feature/VoidPayrollPaymentTest.php`:

```php
<?php

use App\Enums\Role;
use App\Models\PayrollPayment;
use App\Models\User;

beforeEach(function (): void {
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->seller = User::factory()->create(['role' => Role::Vendedor]);
    $this->payment = PayrollPayment::factory()->create(['user_id' => $this->seller->id, 'cycle' => '2026-07']);
});

it('voids a payment with its author, date and reason', function () {
    $this->actingAs($this->admin)
        ->patch(route('payroll-payments.void', $this->payment), [
            'void_reason' => 'Le pagué de más por error',
        ])->assertRedirect();

    $payment = $this->payment->fresh();

    expect($payment->isVoided())->toBeTrue()
        ->and($payment->voided_by_id)->toBe($this->admin->id)
        ->and($payment->void_reason)->toBe('Le pagué de más por error')
        ->and($payment->voided_at)->not->toBeNull();
});

it('keeps the voided row in the table', function () {
    // El papel viejo ya circulo: hay que poder mostrar que quedo sin efecto,
    // no hacerlo desaparecer.
    $this->actingAs($this->admin)
        ->patch(route('payroll-payments.void', $this->payment), ['void_reason' => 'Error']);

    expect(PayrollPayment::count())->toBe(1)
        ->and(PayrollPayment::live()->count())->toBe(0);
});

it('demands a reason', function () {
    $this->actingAs($this->admin)
        ->patch(route('payroll-payments.void', $this->payment), ['void_reason' => ''])
        ->assertSessionHasErrors('void_reason');

    expect($this->payment->fresh()->isVoided())->toBeFalse();
});

it('refuses to void an already voided payment', function () {
    $voided = PayrollPayment::factory()->voided()->create(['user_id' => $this->seller->id]);

    $this->actingAs($this->admin)
        ->patch(route('payroll-payments.void', $voided), ['void_reason' => 'Otra vez'])
        ->assertSessionHasErrors('void_reason');
});

it('forbids a seller from voiding their own payment', function () {
    $this->actingAs($this->seller)
        ->patch(route('payroll-payments.void', $this->payment), ['void_reason' => 'No me alcanzó'])
        ->assertForbidden();
});
```

- [x] **Step 2: Corre la prueba y verifica que falla**

Run: `php artisan test --filter=VoidPayrollPaymentTest`
Expected: FAIL con `Route [payroll-payments.void] not defined`.

- [x] **Step 3: Escribe la Action, el Request y el controlador**

`app/Actions/VoidPayrollPayment.php`:

```php
<?php

namespace App\Actions;

use App\Models\PayrollPayment;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class VoidPayrollPayment
{
    /**
     * Deja un pago sin efecto sin borrarlo.
     *
     * Corregir un pago equivocado se hace anulando y volviendo a pagar, no
     * editando: el desprendible que ya circulo tiene que poder mostrarse
     * como anulado en vez de cambiar de contenido a espaldas de quien lo
     * recibio.
     *
     * @throws ValidationException si el pago ya estaba anulado.
     */
    public function handle(User $actor, PayrollPayment $payment, string $reason): PayrollPayment
    {
        if ($payment->isVoided()) {
            throw ValidationException::withMessages([
                'void_reason' => 'Este pago ya está anulado.',
            ]);
        }

        $payment->update([
            'voided_at' => now(),
            'voided_by_id' => $actor->id,
            'void_reason' => trim($reason),
        ]);

        return $payment;
    }
}
```

`app/Http/Requests/VoidPayrollPaymentRequest.php`:

```php
<?php

namespace App\Http\Requests;

use App\Models\PayrollPayment;
use Illuminate\Foundation\Http\FormRequest;

class VoidPayrollPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('void', $this->route('payrollPayment'));
    }

    public function rules(): array
    {
        return [
            'void_reason' => ['required', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'void_reason.required' => 'Escribe por qué anulas este pago.',
        ];
    }
}
```

`app/Http/Controllers/PayrollPaymentVoidController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Actions\VoidPayrollPayment;
use App\Http\Requests\VoidPayrollPaymentRequest;
use App\Models\PayrollPayment;
use Illuminate\Http\RedirectResponse;

class PayrollPaymentVoidController extends Controller
{
    public function update(
        VoidPayrollPaymentRequest $request,
        PayrollPayment $payrollPayment,
        VoidPayrollPayment $action,
    ): RedirectResponse {
        $action->handle($request->user(), $payrollPayment, $request->validated()['void_reason']);

        return back()->with('success', "Pago {$payrollPayment->folio()} anulado.");
    }
}
```

En `routes/web.php` agrega el import `use App\Http\Controllers\PayrollPaymentVoidController;` y la ruta:

```php
    Route::patch('/pagos/{payrollPayment}/anular', [PayrollPaymentVoidController::class, 'update'])->name('payroll-payments.void');
```

- [x] **Step 4: Escribe el diálogo**

`resources/js/Components/PayrollVoidDialog.jsx`:

```jsx
import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';

export default function PayrollVoidDialog({ payment, sellerName, open, onOpenChange }) {
    const form = useForm({ void_reason: '' });
    const { data, setData, processing, errors } = form;

    const submit = (e) => {
        e.preventDefault();
        form.patch(route('payroll-payments.void', payment.id), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>¿Anular el pago {payment.folio}?</DialogTitle>
                    <DialogDescription>
                        El pago de {sellerName} queda sin efecto y el ciclo vuelve a estar pendiente.
                        El desprendible se sigue pudiendo descargar, marcado como anulado.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-4">
                    <div className="space-y-2">
                        <Label htmlFor="void_reason">Motivo</Label>
                        <Textarea
                            id="void_reason"
                            rows={2}
                            maxLength={500}
                            value={data.void_reason}
                            onChange={(e) => setData('void_reason', e.target.value)}
                            aria-invalid={Boolean(errors.void_reason)}
                        />
                        {errors.void_reason && <p role="alert" className="text-sm text-danger">{errors.void_reason}</p>}
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>Cancelar</Button>
                        <Button type="submit" variant="destructive" disabled={processing || data.void_reason.trim() === ''}>
                            {processing && <Loader2 className="size-4 animate-spin" />}
                            Anular pago
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
```

- [x] **Step 5: Enchufa el botón en la nómina**

En `resources/js/Pages/Payroll/Index.jsx`:

1. Suma `import PayrollVoidDialog from '@/Components/PayrollVoidDialog';` y `Ban` a los iconos de `lucide-react`.
2. Junto a `paying`, agrega `const [voiding, setVoiding] = useState(null);`
3. En la celda de acciones, después del botón *Pagar*:

```jsx
                                            {row.status === 'pagado' && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    className="text-danger focus:text-danger"
                                                    onClick={() => setVoiding(row)}
                                                >
                                                    <Ban className="size-4" />Anular
                                                </Button>
                                            )}
```

4. Junto al otro diálogo:

```jsx
            {voiding && (
                <PayrollVoidDialog
                    open
                    payment={voiding.payment}
                    sellerName={voiding.name}
                    onOpenChange={(next) => !next && setVoiding(null)}
                />
            )}
```

- [x] **Step 6: Corre la prueba**

Run: `php artisan test --filter=VoidPayrollPaymentTest`
Expected: PASS (5 pruebas).

- [x] **Step 7: Commit**

```bash
git add app/Actions/VoidPayrollPayment.php app/Http/Requests/VoidPayrollPaymentRequest.php app/Http/Controllers/PayrollPaymentVoidController.php resources/js/Components/PayrollVoidDialog.jsx resources/js/Pages/Payroll/Index.jsx routes/web.php tests/Feature/VoidPayrollPaymentTest.php
git commit -m "feat: anula un pago sin borrarlo

Un pago anulado conserva su fila, su folio y su desprendible: el papel
viejo ya circulo y hay que poder mostrar que quedo sin efecto.

Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>"
```

---

## Task 10: Historial de pagos

**Files:**
- Modify: `app/Http/Controllers/PayrollPaymentController.php` (agrega `index`)
- Create: `resources/js/Pages/PayrollPayments/Index.jsx`
- Modify: `routes/web.php`, `resources/js/Components/AppSidebar.jsx`
- Test: `tests/Feature/PayrollPaymentHistoryTest.php`

**Interfaces:**
- Consumes: `PayrollPayment`, `PayrollPaymentPolicy::viewAny`, `PayCycle::label`.
- Produces:
  - Ruta `payroll-payments.index` (`GET /pagos`), filtros `?seller=&from=&to=&voided=`.
  - Página Inertia `PayrollPayments/Index` con props `payments` (paginado), `filters`, `sellers`, `isManager`.

- [x] **Step 1: Escribe la prueba**

`tests/Feature/PayrollPaymentHistoryTest.php`:

```php
<?php

use App\Enums\Role;
use App\Models\PayrollPayment;
use App\Models\User;

beforeEach(function (): void {
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->ana = User::factory()->create(['role' => Role::Vendedor, 'name' => 'Ana']);
    $this->juan = User::factory()->create(['role' => Role::Vendedor, 'name' => 'Juan']);
});

it('shows every payment to a manager', function () {
    PayrollPayment::factory()->create(['user_id' => $this->ana->id]);
    PayrollPayment::factory()->create(['user_id' => $this->juan->id]);

    $this->actingAs($this->admin)->get(route('payroll-payments.index'))
        ->assertInertia(fn ($page) => $page
            ->component('PayrollPayments/Index')
            ->where('isManager', true)
            ->has('payments.data', 2));
});

it('shows a seller only their own payments', function () {
    PayrollPayment::factory()->create(['user_id' => $this->ana->id]);
    PayrollPayment::factory()->create(['user_id' => $this->juan->id]);

    // El alcance lo decide el servidor con el rol, no un filtro que el
    // navegador pueda cambiar: pedir el de otra persona no cambia nada.
    $this->actingAs($this->ana)->get(route('payroll-payments.index', ['seller' => $this->juan->id]))
        ->assertInertia(fn ($page) => $page
            ->where('isManager', false)
            ->has('payments.data', 1)
            ->where('payments.data.0.seller', 'Ana'));
});

it('hides voided payments unless asked for them', function () {
    PayrollPayment::factory()->create(['user_id' => $this->ana->id]);
    PayrollPayment::factory()->voided()->create(['user_id' => $this->ana->id]);

    $this->actingAs($this->admin)->get(route('payroll-payments.index'))
        ->assertInertia(fn ($page) => $page->has('payments.data', 1));

    $this->actingAs($this->admin)->get(route('payroll-payments.index', ['voided' => 1]))
        ->assertInertia(fn ($page) => $page->has('payments.data', 2));
});

it('filters by seller and by cycle range', function () {
    PayrollPayment::factory()->create(['user_id' => $this->ana->id, 'cycle' => '2026-05']);
    PayrollPayment::factory()->create(['user_id' => $this->ana->id, 'cycle' => '2026-07']);
    PayrollPayment::factory()->create(['user_id' => $this->juan->id, 'cycle' => '2026-07']);

    $this->actingAs($this->admin)
        ->get(route('payroll-payments.index', ['seller' => $this->ana->id, 'from' => '2026-06', 'to' => '2026-07']))
        ->assertInertia(fn ($page) => $page
            ->has('payments.data', 1)
            ->where('payments.data.0.cycle', '2026-07'));
});

it('exposes the folio, the difference and the void reason', function () {
    $payment = PayrollPayment::factory()->voided('Monto equivocado')->create([
        'user_id' => $this->ana->id,
        'calculated_amount' => 1650000,
        'paid_amount' => 1600000,
        'note' => 'Adelanto del 15',
    ]);

    $this->actingAs($this->admin)->get(route('payroll-payments.index', ['voided' => 1]))
        ->assertInertia(fn ($page) => $page
            ->where('payments.data.0.folio', $payment->folio())
            ->where('payments.data.0.difference', money(-50000))
            ->where('payments.data.0.note', 'Adelanto del 15')
            ->where('payments.data.0.void_reason', 'Monto equivocado'));
});

it('rejects an inverted cycle range', function () {
    $this->actingAs($this->admin)
        ->get(route('payroll-payments.index', ['from' => '2026-07', 'to' => '2026-05']))
        ->assertSessionHasErrors('to');
});

it('offers the seller filter only to a manager', function () {
    $this->actingAs($this->admin)->get(route('payroll-payments.index'))
        ->assertInertia(fn ($page) => $page->has('sellers', 2));

    $this->actingAs($this->ana)->get(route('payroll-payments.index'))
        ->assertInertia(fn ($page) => $page->has('sellers', 0));
});
```

- [x] **Step 2: Corre la prueba y verifica que falla**

Run: `php artisan test --filter=PayrollPaymentHistoryTest`
Expected: FAIL con `Route [payroll-payments.index] not defined`.

- [x] **Step 3: Agrega `index` al controlador**

En `app/Http/Controllers/PayrollPaymentController.php` suma los imports:

```php
use App\Models\PayrollPayment;
use App\Support\PayCycle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
```

Y agrega el método `index` **antes** de `store`:

```php
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', PayrollPayment::class);

        $isManager = $request->user()->can('create', PayrollPayment::class);

        $filters = $request->validate([
            'seller' => ['nullable', 'integer'],
            'from' => ['nullable', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            // Un rango invertido devuelve un error de validacion en vez de
            // una lista vacia sin explicacion, igual que los filtros de
            // movimientos de Fase 4.
            //
            // after_or_equal, no gte: gte compara por longitud de cadena
            // cuando el valor no es numerico, y 'YYYY-MM' siempre mide 7
            // caracteres, asi que gte:from nunca rechazaria nada.
            // after_or_equal si interpreta ambos lados como fecha.
            'to' => ['nullable', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/', 'after_or_equal:from'],
            'voided' => ['nullable', 'boolean'],
        ]);

        $payments = PayrollPayment::query()
            ->with(['user:id,name', 'paidBy:id,name'])
            // El alcance lo decide el rol en el servidor. Un vendedor que
            // mande ?seller=otro sigue viendo solo los suyos.
            ->when(! $isManager, fn (Builder $query) => $query->where('user_id', $request->user()->id))
            ->when($isManager && isset($filters['seller']), fn (Builder $query) => $query->where('user_id', $filters['seller']))
            ->when(isset($filters['from']), fn (Builder $query) => $query->where('cycle', '>=', $filters['from']))
            ->when(isset($filters['to']), fn (Builder $query) => $query->where('cycle', '<=', $filters['to']))
            ->unless($filters['voided'] ?? false, fn (Builder $query) => $query->live())
            ->orderByDesc('cycle')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (PayrollPayment $payment): array => [
                'id' => $payment->id,
                'folio' => $payment->folio(),
                'seller' => $payment->user->name,
                'cycle' => $payment->cycle,
                'cycle_label' => PayCycle::label($payment->cycle),
                'scheme' => $payment->compensation_type->label(),
                'sales_total' => (float) $payment->sales_total,
                'calculated_amount' => (float) $payment->calculated_amount,
                'paid_amount' => (float) $payment->paid_amount,
                'difference' => $payment->difference(),
                'note' => $payment->note,
                'is_voided' => $payment->isVoided(),
                'void_reason' => $payment->void_reason,
                'paid_at' => $payment->paid_at->toIso8601String(),
                'paid_by' => $payment->paidBy?->name,
            ]);

        return Inertia::render('PayrollPayments/Index', [
            'payments' => $payments,
            'filters' => [
                'seller' => $filters['seller'] ?? null,
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
                'voided' => (bool) ($filters['voided'] ?? false),
            ],
            'isManager' => $isManager,
            // Lista todos los vendedores, no solo los que tienen pagos: una
            // lista que cambia con los datos hace imposible distinguir "a
            // este no le he pagado" de "este no existe".
            'sellers' => $isManager
                ? User::query()->where('role', Role::Vendedor)->orderBy('name')
                    ->get(['id', 'name'])
                    ->map(fn (User $seller): array => ['value' => $seller->id, 'label' => $seller->name])
                : [],
        ]);
    }
```

En `routes/web.php` agrega la ruta **antes** de la de anulación:

```php
    Route::get('/pagos', [PayrollPaymentController::class, 'index'])->name('payroll-payments.index');
```

- [x] **Step 4: Escribe la pantalla**

`resources/js/Pages/PayrollPayments/Index.jsx`:

```jsx
import { router } from '@inertiajs/react';
import { ReceiptText } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import Pagination from '@/Components/DataTable/Pagination';
import { Badge } from '@/Components/ui/badge';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Switch } from '@/Components/ui/switch';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { formatCurrency, formatDate } from '@/lib/format';

export default function Index({ payments, filters, sellers, isManager }) {
    const navigate = (overrides) =>
        router.get(route('payroll-payments.index'), { ...filters, ...overrides, page: 1 }, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ['payments', 'filters'],
        });

    return (
        <AppLayout
            title={isManager ? 'Pagos' : 'Mis pagos'}
            breadcrumbs={[{ label: 'Finanzas' }, { label: isManager ? 'Pagos' : 'Mis pagos' }]}
        >
            <PageHeader
                title={isManager ? 'Pagos' : 'Mis pagos'}
                description={isManager
                    ? 'Todo lo que se le ha pagado a cada vendedor.'
                    : 'Lo que has recibido, ciclo por ciclo.'}
            />

            <Card className="rounded-lg">
                <CardContent className="flex flex-wrap items-end gap-3 p-6 pb-0">
                    {isManager && (
                        <div className="space-y-2">
                            <Label htmlFor="seller">Vendedor</Label>
                            <Select
                                value={filters.seller ? String(filters.seller) : 'todos'}
                                onValueChange={(value) => navigate({ seller: value === 'todos' ? null : value })}
                            >
                                <SelectTrigger id="seller" className="w-48"><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="todos">Todos los vendedores</SelectItem>
                                    {sellers.map((seller) => (
                                        <SelectItem key={seller.value} value={String(seller.value)}>{seller.label}</SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    )}

                    <div className="space-y-2">
                        <Label htmlFor="from">Desde</Label>
                        <Input
                            id="from"
                            type="month"
                            className="w-40"
                            value={filters.from}
                            onChange={(e) => navigate({ from: e.target.value })}
                        />
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="to">Hasta</Label>
                        <Input
                            id="to"
                            type="month"
                            className="w-40"
                            value={filters.to}
                            onChange={(e) => navigate({ to: e.target.value })}
                        />
                    </div>

                    <div className="flex items-center gap-2 pb-2">
                        <Switch
                            id="voided"
                            checked={filters.voided}
                            onCheckedChange={(checked) => navigate({ voided: checked ? 1 : null })}
                        />
                        <Label htmlFor="voided">Incluir anulados</Label>
                    </div>
                </CardContent>

                {payments.data.length === 0 ? (
                    <EmptyState
                        icon={ReceiptText}
                        title="No hay pagos que coincidan"
                        description="Prueba con otros filtros."
                    />
                ) : (
                    <>
                        <div className="mt-4 overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Folio</TableHead>
                                        {isManager && <TableHead>Vendedor</TableHead>}
                                        <TableHead>Ciclo</TableHead>
                                        <TableHead>Esquema</TableHead>
                                        <TableHead className="text-right">Ventas</TableHead>
                                        <TableHead className="text-right">Calculado</TableHead>
                                        <TableHead className="text-right">Pagado</TableHead>
                                        <TableHead className="text-right">Diferencia</TableHead>
                                        <TableHead>Fecha</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {payments.data.map((payment) => (
                                        <TableRow key={payment.id} className={payment.is_voided ? 'opacity-60' : undefined}>
                                            <TableCell className="font-mono text-xs">
                                                <span className={payment.is_voided ? 'line-through' : undefined}>{payment.folio}</span>
                                                {payment.is_voided && (
                                                    <Badge variant="outline" className="ml-2 bg-danger-soft text-danger">Anulado</Badge>
                                                )}
                                            </TableCell>
                                            {isManager && <TableCell>{payment.seller}</TableCell>}
                                            <TableCell>{payment.cycle_label}</TableCell>
                                            <TableCell className="text-muted-foreground">{payment.scheme}</TableCell>
                                            <TableCell className="text-right tabular-nums">{formatCurrency(payment.sales_total)}</TableCell>
                                            <TableCell className="text-right tabular-nums">{formatCurrency(payment.calculated_amount)}</TableCell>
                                            <TableCell className="text-right font-medium tabular-nums">{formatCurrency(payment.paid_amount)}</TableCell>
                                            <TableCell className={`text-right tabular-nums ${payment.difference < 0 ? 'text-danger' : payment.difference > 0 ? 'text-success' : 'text-muted-foreground'}`}>
                                                {payment.difference === 0 ? '—' : formatCurrency(payment.difference)}
                                                {payment.note && <span className="block text-xs text-muted-foreground">{payment.note}</span>}
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">
                                                {formatDate(payment.paid_at)}
                                                {payment.is_voided && payment.void_reason && (
                                                    <span className="block text-xs text-danger">Anulado: {payment.void_reason}</span>
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                        <Pagination meta={payments} />
                    </>
                )}
            </Card>
        </AppLayout>
    );
}
```

> La columna del desprendible y el botón *Exportar Excel* llegan en las Tareas 12 y 13.

- [x] **Step 5: Agrega la entrada al sidebar**

En `resources/js/Components/AppSidebar.jsx`, suma `ReceiptText` a los iconos y agrega dentro del grupo Finanzas, después de *Nómina*:

```jsx
                            {can.viewPayrollPayments && (
                                <NavLink
                                    href={route('payroll-payments.index')}
                                    icon={ReceiptText}
                                    label={can.viewPayroll ? 'Pagos' : 'Mis pagos'}
                                    active={isActive('/pagos')}
                                />
                            )}
```

Y cambia la condición del grupo para que un vendedor también lo vea:

```jsx
                {(can.viewExpenses || can.viewPayroll || can.viewPayrollPayments) && (
```

- [x] **Step 6: Corre la prueba**

Run: `php artisan test --filter=PayrollPaymentHistoryTest`
Expected: PASS (7 pruebas).

- [x] **Step 7: Commit**

```bash
git add app/Http/Controllers/PayrollPaymentController.php resources/js/Pages/PayrollPayments routes/web.php resources/js/Components/AppSidebar.jsx tests/Feature/PayrollPaymentHistoryTest.php
git commit -m "feat: agrega el historial de pagos con alcance por rol

Un vendedor ve solo los suyos aunque mande ?seller=otro: el alcance se
acota en el servidor y no con un filtro que el navegador controle. Los
anulados salen tachados y con su motivo, no escondidos.

Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>"
```

---

## Task 11: Datos del negocio y visibilidad global en Ajustes

**Files:**
- Create: `app/Support/Branding.php`
- Modify: `app/Http/Controllers/SettingController.php`, `app/Http/Requests/UpdateSettingRequest.php`, `resources/js/Pages/Settings/Edit.jsx`
- Test: `tests/Feature/BusinessSettingsTest.php`

**Interfaces:**
- Consumes: `Setting` (ya existe).
- Produces:
  - Claves de `Setting`: `business_name`, `business_nit`, `business_logo_path`, `show_earnings_widget`.
  - `Branding::current(): array{name: string, nit: ?string, logo: ?string}` — `logo` ya viene como data URI.

- [x] **Step 1: Escribe la prueba**

`tests/Feature/BusinessSettingsTest.php`:

```php
<?php

use App\Enums\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\Branding;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

// Setting::$memo es una cache estatica de vida de proceso que el rollback
// de RefreshDatabase no toca. Este archivo escribe ajustes por el
// controlador, asi que hay que limpiarla para no filtrar valores viejos a
// la prueba que corra despues en el mismo proceso.
afterEach(function (): void {
    (new ReflectionProperty(Setting::class, 'memo'))->setValue(null, null);
});

beforeEach(function (): void {
    Storage::fake('public');
    $this->admin = User::factory()->create(['role' => Role::Admin]);
});

/** El payload minimo que el formulario de ajustes ya exigia antes de esta fase. */
function settingsPayload(array $extra = []): array
{
    return [...['pheromone_price_per_drop' => 500], ...$extra];
}

it('saves the business name and nit', function () {
    $this->actingAs($this->admin)
        ->patch(route('settings.update'), settingsPayload([
            'business_name' => 'Perfumería Aroma',
            'business_nit' => '901.234.567-8',
        ]))->assertRedirect();

    expect(Setting::get('business_name'))->toBe('Perfumería Aroma')
        ->and(Setting::get('business_nit'))->toBe('901.234.567-8');
});

it('stores an uploaded logo on the public disk', function () {
    $this->actingAs($this->admin)
        ->patch(route('settings.update'), settingsPayload([
            'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
        ]))->assertRedirect();

    $path = Setting::get('business_logo_path');

    expect($path)->toStartWith('branding/');
    Storage::disk('public')->assertExists($path);
});

it('deletes the old logo when it is replaced', function () {
    $this->actingAs($this->admin)
        ->patch(route('settings.update'), settingsPayload(['logo' => UploadedFile::fake()->image('uno.png')]));

    $first = Setting::get('business_logo_path');
    (new ReflectionProperty(Setting::class, 'memo'))->setValue(null, null);

    $this->actingAs($this->admin)
        ->patch(route('settings.update'), settingsPayload(['logo' => UploadedFile::fake()->image('dos.png')]));

    Storage::disk('public')->assertMissing($first);
    Storage::disk('public')->assertExists(Setting::get('business_logo_path'));
});

it('removes the logo when asked', function () {
    $this->actingAs($this->admin)
        ->patch(route('settings.update'), settingsPayload(['logo' => UploadedFile::fake()->image('logo.png')]));

    $path = Setting::get('business_logo_path');
    (new ReflectionProperty(Setting::class, 'memo'))->setValue(null, null);

    $this->actingAs($this->admin)
        ->patch(route('settings.update'), settingsPayload(['remove_logo' => true]));

    Storage::disk('public')->assertMissing($path);
    expect(Setting::get('business_logo_path'))->toBeNull();
});

it('rejects a webp logo', function () {
    // Ni dompdf ni PhpSpreadsheet leen webp: aceptarlo dejaria un hueco en
    // el desprendible sin explicacion visible.
    $this->actingAs($this->admin)
        ->patch(route('settings.update'), settingsPayload([
            'logo' => UploadedFile::fake()->image('logo.webp'),
        ]))->assertSessionHasErrors('logo');
});

it('saves the global earnings widget switch', function () {
    $this->actingAs($this->admin)
        ->patch(route('settings.update'), settingsPayload(['show_earnings_widget' => false]))
        ->assertRedirect();

    expect(Setting::get('show_earnings_widget'))->toBe('0');
});

it('returns the logo as a data uri', function () {
    $this->actingAs($this->admin)
        ->patch(route('settings.update'), settingsPayload([
            'business_name' => 'Perfumería Aroma',
            'logo' => UploadedFile::fake()->image('logo.png'),
        ]));

    (new ReflectionProperty(Setting::class, 'memo'))->setValue(null, null);
    $branding = Branding::current();

    expect($branding['name'])->toBe('Perfumería Aroma')
        ->and($branding['logo'])->toStartWith('data:image/png;base64,');
});

it('falls back when nothing has been configured', function () {
    $branding = Branding::current();

    expect($branding['name'])->toBe('Aroma')
        ->and($branding['nit'])->toBeNull()
        ->and($branding['logo'])->toBeNull();
});
```

- [x] **Step 2: Corre la prueba y verifica que falla**

Run: `php artisan test --filter=BusinessSettingsTest`
Expected: FAIL — los ajustes nuevos no se guardan y `App\Support\Branding` no existe.

- [x] **Step 3: Escribe `Branding`**

`app/Support/Branding.php`:

```php
<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;

/**
 * Los datos del negocio que van en los documentos que salen del sistema.
 *
 * No se congelan en cada pago, a diferencia del desglose: si cambia el NIT
 * o el logo, reimprimir un desprendible viejo con los datos nuevos es lo
 * correcto. Sigue siendo el mismo negocio, y lo que tiene que quedar fijo
 * es la plata, no el membrete.
 */
class Branding
{
    /** @return array{name: string, nit: ?string, logo: ?string} */
    public static function current(): array
    {
        return [
            'name' => Setting::get('business_name') ?: 'Aroma',
            'nit' => Setting::get('business_nit') ?: null,
            'logo' => self::logoDataUri(),
        ];
    }

    /**
     * El logo incrustado en base64, leido del disco.
     *
     * dompdf no descarga imagenes remotas a menos que se le habilite
     * isRemoteEnabled, y habilitarlo convertiria cualquier <img> de una
     * plantilla en una peticion saliente del servidor. Leer el archivo
     * evita esa superficie por completo y ademas funciona sin red.
     */
    private static function logoDataUri(): ?string
    {
        $path = Setting::get('business_logo_path');

        if ($path === null || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        $mime = Storage::disk('public')->mimeType($path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode(Storage::disk('public')->get($path));
    }
}
```

- [x] **Step 4: Amplía el Form Request**

En `app/Http/Requests/UpdateSettingRequest.php`, agrega estas reglas al arreglo que devuelve `rules()`:

```php
            'business_name' => ['nullable', 'string', 'max:100'],
            'business_nit' => ['nullable', 'string', 'max:30'],
            // Sin webp: ni dompdf ni PhpSpreadsheet lo leen, y aceptarlo
            // dejaria un hueco en el desprendible sin explicacion visible.
            // El limite es de 1 MB y no de 2 como en insumos porque este
            // archivo se incrusta en cada PDF que se genere.
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:1024'],
            'remove_logo' => ['boolean'],
            'show_earnings_widget' => ['boolean'],
```

- [x] **Step 5: Amplía el controlador de ajustes**

En `app/Http/Controllers/SettingController.php` suma `use App\Support\Branding;`, `use Illuminate\Support\Facades\Storage;` y `use Illuminate\Http\Request;` si falta.

En `edit()`, agrega estas claves al arreglo `'settings'`:

```php
                'business_name' => Setting::get('business_name', ''),
                'business_nit' => Setting::get('business_nit', ''),
                'show_earnings_widget' => Setting::get('show_earnings_widget', '1') === '1',
```

Y agrega esta prop al `Inertia::render`, junto a `alcoholOptions`:

```php
            'logoUrl' => Setting::get('business_logo_path') === null
                ? null
                : Storage::disk('public')->url(Setting::get('business_logo_path')),
```

En `update()`, después de las tres líneas de `Setting::set` que ya existen:

```php
        Setting::set('business_name', trim((string) ($data['business_name'] ?? '')) ?: null);
        Setting::set('business_nit', trim((string) ($data['business_nit'] ?? '')) ?: null);
        Setting::set('show_earnings_widget', ($data['show_earnings_widget'] ?? true) ? '1' : '0');

        $this->saveLogo($request);
```

Y agrega el método privado al final de la clase:

```php
    /**
     * Guarda, reemplaza o quita el logo del negocio.
     *
     * Reemplazarlo borra el archivo anterior, igual que hace
     * SupplyController con las imagenes de insumos: dejarlo en el disco
     * acumula archivos que ya nadie referencia.
     */
    private function saveLogo(Request $request): void
    {
        $current = Setting::get('business_logo_path');

        if ($request->boolean('remove_logo')) {
            if ($current !== null) {
                Storage::disk('public')->delete($current);
            }

            Setting::set('business_logo_path', null);

            return;
        }

        if (! $request->hasFile('logo')) {
            return;
        }

        if ($current !== null) {
            Storage::disk('public')->delete($current);
        }

        Setting::set('business_logo_path', $request->file('logo')->store('branding', 'public'));
    }
```

La firma de `update()` no cambia: `UpdateSettingRequest` extiende `FormRequest`, que extiende `Request`, así que `$this->saveLogo($request)` recibe lo que necesita tal cual.

- [x] **Step 6: Amplía la pantalla de Ajustes**

En `resources/js/Pages/Settings/Edit.jsx`:

1. Suma a los imports `import { Switch } from '@/Components/ui/switch';` y `import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';` (reemplaza el import de `Card` existente).
2. Cambia la firma y el estado del formulario:

```jsx
export default function Edit({ settings, alcoholOptions, pheromoneOptions, logoUrl }) {
    const form = useForm({
        pheromone_price_per_drop: settings.pheromone_price_per_drop ?? '0',
        alcohol_supply_id: settings.alcohol_supply_id ?? '',
        pheromone_supply_id: settings.pheromone_supply_id ?? '',
        business_name: settings.business_name ?? '',
        business_nit: settings.business_nit ?? '',
        show_earnings_widget: settings.show_earnings_widget ?? true,
        logo: null,
        remove_logo: false,
    });
```

3. Cambia `submit` para enviar multipart. PHP no descompone el cuerpo de un `PATCH`, así que el envío va por `POST` con `_method` suplantado, que es como Inertia resuelve esto:

```jsx
    const submit = (e) => {
        e.preventDefault();
        form.transform((payload) => ({ ...payload, _method: 'patch' }))
            .post(route('settings.update'), { preserveScroll: true, forceFormData: true });
    };
```

4. Envuelve el formulario actual en una segunda tarjeta y agrega la de datos del negocio **antes** de ella, dentro del mismo `<form>`. La tarjeta nueva va primero en la página:

```jsx
                    <Card className="rounded-lg">
                        <CardHeader><CardTitle>Datos del negocio</CardTitle></CardHeader>
                        <CardContent className="space-y-6">
                            <Field
                                id="business_name"
                                label="Nombre del negocio"
                                error={errors.business_name}
                                hint="Encabeza los desprendibles de pago y los informes."
                            >
                                <Input
                                    id="business_name"
                                    value={data.business_name}
                                    maxLength={100}
                                    onChange={(e) => setData('business_name', e.target.value)}
                                />
                            </Field>

                            <Field id="business_nit" label="NIT" error={errors.business_nit}>
                                <Input
                                    id="business_nit"
                                    value={data.business_nit}
                                    maxLength={30}
                                    onChange={(e) => setData('business_nit', e.target.value)}
                                />
                            </Field>

                            <Field
                                id="logo"
                                label="Logo"
                                error={errors.logo}
                                hint="JPG o PNG, máximo 1 MB. No se admite WebP porque el generador de PDF no sabe leerlo."
                            >
                                <div className="flex flex-wrap items-center gap-3">
                                    {logoUrl && !data.remove_logo && (
                                        <img src={logoUrl} alt="Logo del negocio" className="size-14 rounded border object-contain" />
                                    )}
                                    <Input
                                        id="logo"
                                        type="file"
                                        accept="image/jpeg,image/png"
                                        className="max-w-xs"
                                        onChange={(e) => setData('logo', e.target.files[0] ?? null)}
                                    />
                                    {logoUrl && (
                                        <label className="flex items-center gap-2 text-sm text-muted-foreground">
                                            <input
                                                type="checkbox"
                                                checked={data.remove_logo}
                                                onChange={(e) => setData('remove_logo', e.target.checked)}
                                            />
                                            Quitar logo
                                        </label>
                                    )}
                                </div>
                            </Field>

                            <div className="flex items-center justify-between gap-4 rounded-lg border p-4">
                                <div className="space-y-1">
                                    <Label htmlFor="show_earnings_widget">Mostrar el widget de ganancias a los vendedores</Label>
                                    <p className="text-xs text-muted-foreground">
                                        Apagarlo lo oculta para todos. Cada vendedor tiene además su propio
                                        interruptor en su esquema de pago. El historial de pagos recibidos se
                                        les sigue mostrando siempre.
                                    </p>
                                </div>
                                <Switch
                                    id="show_earnings_widget"
                                    checked={data.show_earnings_widget}
                                    onCheckedChange={(checked) => setData('show_earnings_widget', checked)}
                                />
                            </div>
                        </CardContent>
                    </Card>
```

- [x] **Step 7: Corre las pruebas**

Run: `php artisan test --filter="BusinessSettingsTest|SettingControllerTest"`
Expected: PASS. Las pruebas viejas de `SettingControllerTest` deben seguir pasando: los campos nuevos son opcionales.

- [x] **Step 8: Commit**

```bash
git add app/Support/Branding.php app/Http/Controllers/SettingController.php app/Http/Requests/UpdateSettingRequest.php resources/js/Pages/Settings/Edit.jsx tests/Feature/BusinessSettingsTest.php
git commit -m "feat: agrega los datos del negocio a Ajustes

El logo se lee del disco y se entrega como data URI: habilitar
isRemoteEnabled en dompdf convertiria cualquier <img> de una plantilla
en una peticion saliente del servidor. Sin webp, que ni dompdf ni
PhpSpreadsheet saben leer.

Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>"
```

---

## Task 12: Desprendible en PDF

**Files:**
- Create: `app/Http/Controllers/PayStubController.php`
- Create: `resources/views/pdf/pay-stub.blade.php`
- Modify: `routes/web.php`, `resources/js/Pages/PayrollPayments/Index.jsx`, `resources/js/Pages/Payroll/Index.jsx`, `composer.json`
- Test: `tests/Feature/PayStubTest.php`

**Interfaces:**
- Consumes: `PayrollPayment`, `Branding::current()`, `PayCycle::label()`, `PayrollPaymentPolicy::view`.
- Produces: ruta `payroll-payments.stub` (`GET /pagos/{payrollPayment}/desprendible`), respuesta `application/pdf`.

- [x] **Step 1: Instala dompdf**

```bash
composer require barryvdh/laravel-dompdf
```

Es PHP puro y no necesita nada instalado en el servidor. La alternativa de mejor tipografía (Browsershot) exige Node y Chromium en producción, un costo de despliegue que un desprendible de nómina no justifica. Se autodescubre: no hay que registrar el service provider.

- [x] **Step 2: Escribe la prueba**

`tests/Feature/PayStubTest.php`:

```php
<?php

use App\Enums\Role;
use App\Models\PayrollPayment;
use App\Models\Setting;
use App\Models\User;

afterEach(function (): void {
    (new ReflectionProperty(Setting::class, 'memo'))->setValue(null, null);
});

beforeEach(function (): void {
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->seller = User::factory()->create(['role' => Role::Vendedor]);
    $this->payment = PayrollPayment::factory()->create(['user_id' => $this->seller->id]);
});

it('serves the stub as a pdf', function () {
    $response = $this->actingAs($this->admin)->get(route('payroll-payments.stub', $this->payment));

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf');
});

it('names the file after the folio', function () {
    $this->actingAs($this->admin)->get(route('payroll-payments.stub', $this->payment))
        ->assertHeader('content-disposition', "inline; filename=desprendible-{$this->payment->folio()}.pdf");
});

it('lets a seller download their own stub', function () {
    $this->actingAs($this->seller)->get(route('payroll-payments.stub', $this->payment))->assertOk();
});

it('forbids a seller from downloading someone else stub', function () {
    $other = User::factory()->create(['role' => Role::Vendedor]);

    $this->actingAs($other)->get(route('payroll-payments.stub', $this->payment))->assertForbidden();
});

it('still serves a voided stub', function () {
    // El papel viejo ya circulo: hay que poder mostrar que quedo sin efecto.
    $voided = PayrollPayment::factory()->voided('Monto equivocado')->create(['user_id' => $this->seller->id]);

    $this->actingAs($this->admin)->get(route('payroll-payments.stub', $voided))->assertOk();
});

it('renders the frozen breakdown and not a fresh calculation', function () {
    $payment = PayrollPayment::factory()->create([
        'user_id' => $this->seller->id,
        'breakdown' => [['concepto' => 'Concepto congelado', 'detalle' => 'De marzo', 'monto' => 123456.0]],
        'calculated_amount' => 123456,
        'paid_amount' => 123456,
    ]);

    // Se comprueba sobre la vista, no sobre el binario del PDF: extraer
    // texto de un PDF en una prueba es fragil y no aporta nada.
    $html = view('pdf.pay-stub', [
        'payment' => $payment->load('user', 'paidBy'),
        'branding' => App\Support\Branding::current(),
        'cycleLabel' => 'Marzo 2026',
    ])->render();

    expect($html)->toContain('Concepto congelado')
        ->and($html)->toContain('De marzo');
});
```

- [x] **Step 3: Corre la prueba y verifica que falla**

Run: `php artisan test --filter=PayStubTest`
Expected: FAIL con `Route [payroll-payments.stub] not defined`.

- [x] **Step 4: Escribe la vista**

`resources/views/pdf/pay-stub.blade.php`. dompdf no entiende flexbox ni grid: se maqueta con tablas y estilos en línea, que es lo natural para este documento.

```blade
@php
    $difference = $payment->difference();
    $money = fn (float $value): string => '$ '.number_format($value, 0, ',', '.');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Desprendible {{ $payment->folio() }}</title>
    <style>
        @page { margin: 1.5cm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; }
        table { width: 100%; border-collapse: collapse; }
        .head td { vertical-align: top; padding-bottom: 12px; }
        .brand { font-size: 18px; font-weight: bold; }
        .doc { text-align: right; }
        .doc .kind { font-size: 12px; letter-spacing: 1px; color: #6b7280; }
        .doc .folio { font-size: 16px; font-weight: bold; font-family: DejaVu Sans Mono, monospace; }
        .rule { border-top: 2px solid #1f2937; height: 1px; }
        .meta td { padding: 3px 0; }
        .meta .k { color: #6b7280; width: 22%; }
        .lines th { text-align: left; font-size: 9px; letter-spacing: 1px; color: #6b7280;
                    border-bottom: 1px solid #d1d5db; padding: 6px 0; }
        .lines td { padding: 5px 0; border-bottom: 1px solid #f3f4f6; }
        .lines .amount { text-align: right; font-family: DejaVu Sans Mono, monospace; }
        .lines .detail { display: block; font-size: 9px; color: #6b7280; }
        .total td { padding-top: 10px; font-size: 15px; font-weight: bold; border-top: 2px solid #1f2937; }
        .sign { margin-top: 50px; }
        .sign td { padding-top: 26px; border-top: 1px solid #9ca3af; text-align: center;
                   font-size: 9px; color: #6b7280; }
        .foot { margin-top: 18px; font-size: 9px; color: #6b7280; }
        .voided { position: absolute; top: 38%; left: 12%; font-size: 76px; font-weight: bold;
                  color: #dc2626; opacity: 0.16; letter-spacing: 8px; }
        .voided-note { margin-top: 10px; padding: 8px; border: 1px solid #dc2626;
                       color: #dc2626; font-size: 10px; }
    </style>
</head>
<body>
    @if ($payment->isVoided())
        {{-- Marca de agua sin rotar: dompdf no aplica transform de forma fiable. --}}
        <div class="voided">ANULADO</div>
    @endif

    <table class="head">
        <tr>
            <td>
                @if ($branding['logo'])
                    <img src="{{ $branding['logo'] }}" alt="" style="height: 42px; margin-bottom: 6px;">
                @endif
                <div class="brand">{{ $branding['name'] }}</div>
                @if ($branding['nit'])
                    <div style="color: #6b7280;">NIT {{ $branding['nit'] }}</div>
                @endif
            </td>
            <td class="doc">
                <div class="kind">DESPRENDIBLE DE PAGO</div>
                <div class="folio">{{ $payment->folio() }}</div>
            </td>
        </tr>
    </table>

    <div class="rule"></div>

    <table class="meta">
        <tr>
            <td class="k">Empleado</td><td>{{ $payment->user->name }}</td>
            <td class="k">Ciclo</td><td>{{ $cycleLabel }}</td>
        </tr>
        <tr>
            <td class="k">Esquema</td><td>{{ $payment->compensation_type->label() }}</td>
            <td class="k">Pagado</td><td>{{ $payment->paid_at->timezone(config('aroma.timezone'))->format('d/m/Y') }}</td>
        </tr>
    </table>

    <table class="lines" style="margin-top: 14px;">
        <thead>
            <tr><th>CONCEPTO</th><th style="text-align: right;">VALOR</th></tr>
        </thead>
        <tbody>
            @foreach ($payment->breakdown as $line)
                <tr>
                    <td>
                        {{ $line['concepto'] }}
                        @if ($line['detalle'])
                            <span class="detail">{{ $line['detalle'] }}</span>
                        @endif
                    </td>
                    <td class="amount">{{ $money((float) $line['monto']) }}</td>
                </tr>
            @endforeach
            <tr>
                <td style="text-align: right; font-weight: bold;">Calculado</td>
                <td class="amount" style="font-weight: bold;">{{ $money((float) $payment->calculated_amount) }}</td>
            </tr>
            @if ($difference != 0.0)
                <tr>
                    <td>
                        Ajuste
                        @if ($payment->note)
                            <span class="detail">{{ $payment->note }}</span>
                        @endif
                    </td>
                    <td class="amount">{{ ($difference < 0 ? '− ' : '+ ').$money(abs($difference)) }}</td>
                </tr>
            @endif
        </tbody>
    </table>

    <table class="total">
        <tr>
            <td>TOTAL PAGADO</td>
            <td class="amount" style="text-align: right; font-family: DejaVu Sans Mono, monospace;">
                {{ $money((float) $payment->paid_amount) }}
            </td>
        </tr>
    </table>

    <div class="foot">
        Ventas del ciclo {{ $money((float) $payment->sales_total) }}
        @if ($payment->paidBy)
            · Registró: {{ $payment->paidBy->name }}
        @endif
    </div>

    @if ($payment->isVoided())
        <div class="voided-note">
            <strong>Este desprendible quedó sin efecto.</strong>
            Motivo: {{ $payment->void_reason }}.
            Anulado el {{ $payment->voided_at->timezone(config('aroma.timezone'))->format('d/m/Y') }}.
        </div>
    @else
        <table class="sign">
            <tr><td style="width: 55%;">Firma del empleado</td><td style="width: 8%;"></td><td>Documento</td></tr>
        </table>
    @endif
</body>
</html>
```

- [x] **Step 5: Escribe el controlador y la ruta**

`app/Http/Controllers/PayStubController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Models\PayrollPayment;
use App\Support\Branding;
use App\Support\PayCycle;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class PayStubController extends Controller
{
    public function show(PayrollPayment $payrollPayment): Response
    {
        $this->authorize('view', $payrollPayment);

        // Se arma con el desglose congelado, no recalculando: reimprimir el
        // desprendible de marzo en diciembre tiene que dar el mismo papel.
        $pdf = Pdf::loadView('pdf.pay-stub', [
            'payment' => $payrollPayment->load('user', 'paidBy'),
            'branding' => Branding::current(),
            'cycleLabel' => PayCycle::label($payrollPayment->cycle),
        ]);

        return $pdf->stream("desprendible-{$payrollPayment->folio()}.pdf");
    }
}
```

En `routes/web.php` agrega el import `use App\Http\Controllers\PayStubController;` y la ruta **antes** de la de anulación:

```php
    Route::get('/pagos/{payrollPayment}/desprendible', [PayStubController::class, 'show'])->name('payroll-payments.stub');
```

- [x] **Step 6: Agrega los enlaces de descarga**

En `resources/js/Pages/PayrollPayments/Index.jsx`:

1. Suma `FileDown` a los iconos y `import { Button } from '@/Components/ui/button';`.
2. Agrega una columna al final del `<TableHeader>`:

```jsx
                                        <TableHead className="w-12"><span className="sr-only">Desprendible</span></TableHead>
```

3. Y su celda al final de cada `<TableRow>`:

```jsx
                                            <TableCell>
                                                <Button variant="ghost" size="icon" asChild aria-label={`Descargar el desprendible ${payment.folio}`}>
                                                    <a href={route('payroll-payments.stub', payment.id)} target="_blank" rel="noopener">
                                                        <FileDown className="size-4" />
                                                    </a>
                                                </Button>
                                            </TableCell>
```

En `resources/js/Pages/Payroll/Index.jsx`, suma `FileDown` a los iconos y agrega en la celda de acciones, antes de *Anular*:

```jsx
                                            {row.status === 'pagado' && (
                                                <Button variant="ghost" size="sm" asChild>
                                                    <a href={route('payroll-payments.stub', row.payment.id)} target="_blank" rel="noopener">
                                                        <FileDown className="size-4" />Desprendible
                                                    </a>
                                                </Button>
                                            )}
```

- [x] **Step 7: Corre la prueba**

Run: `php artisan test --filter=PayStubTest`
Expected: PASS (6 pruebas).

- [x] **Step 8: Commit**

```bash
git add composer.json composer.lock app/Http/Controllers/PayStubController.php resources/views/pdf routes/web.php resources/js/Pages tests/Feature/PayStubTest.php
git commit -m "feat: genera el desprendible de pago en PDF

dompdf en vez de Browsershot: es PHP puro y no exige Node ni Chromium
en el servidor. El papel se arma con el desglose congelado, asi que
reimprimir el de marzo en diciembre da el mismo documento.

Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>"
```

---

## Task 13: Informe en Excel

**Files:**
- Create: `app/Exports/PayrollReportExport.php`, `app/Exports/PayrollSummarySheet.php`, `app/Exports/PayrollDetailSheet.php`, `app/Exports/SheetStyle.php`
- Create: `app/Http/Controllers/PayrollExportController.php`
- Modify: `routes/web.php`, `resources/js/Pages/PayrollPayments/Index.jsx`, `composer.json`
- Test: `tests/Feature/PayrollExportTest.php`

**Interfaces:**
- Consumes: `PayrollPayment`, `Branding::current()`, `PayCycle::label()`, `PayrollPaymentPolicy::export`.
- Produces: ruta `payroll-payments.export` (`GET /pagos/exportar`), descarga `.xlsx` con los mismos filtros del historial.

- [x] **Step 1: Instala maatwebsite/excel**

```bash
composer require maatwebsite/excel
```

Arrastra PhpSpreadsheet, que exige las extensiones `ext-zip` y `ext-xml`. Vienen habilitadas en las instalaciones estándar de PHP 8.3; si `composer` se queja, habilítalas en `php.ini` antes de seguir.

Es lo que permite cumplir el requisito de fondo —que el archivo no sea una tabla cruda— porque da anchos de columna, formato de moneda, celdas combinadas, filas alternadas, panel congelado y configuración de impresión.

- [x] **Step 2: Escribe la prueba**

`tests/Feature/PayrollExportTest.php`:

```php
<?php

use App\Enums\Role;
use App\Exports\PayrollReportExport;
use App\Models\PayrollPayment;
use App\Models\User;
use Maatwebsite\Excel\Facades\Excel;

beforeEach(function (): void {
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->ana = User::factory()->create(['role' => Role::Vendedor, 'name' => 'Ana']);
});

it('downloads an xlsx file', function () {
    PayrollPayment::factory()->create(['user_id' => $this->ana->id]);

    Excel::fake();

    $this->actingAs($this->admin)->get(route('payroll-payments.export'))->assertOk();

    Excel::assertDownloaded('nomina.xlsx', fn (PayrollReportExport $export): bool => count($export->sheets()) === 2);
});

it('names the file after the filtered range', function () {
    Excel::fake();

    $this->actingAs($this->admin)
        ->get(route('payroll-payments.export', ['from' => '2026-01', 'to' => '2026-07']))
        ->assertOk();

    Excel::assertDownloaded('nomina-2026-01_2026-07.xlsx');
});

it('respects the filters of the history screen', function () {
    $juan = User::factory()->create(['role' => Role::Vendedor, 'name' => 'Juan']);
    PayrollPayment::factory()->create(['user_id' => $this->ana->id, 'cycle' => '2026-07']);
    PayrollPayment::factory()->create(['user_id' => $juan->id, 'cycle' => '2026-07']);

    $export = new PayrollReportExport(
        PayrollPayment::query()->live()->where('user_id', $this->ana->id)->with('user', 'paidBy')->get(),
        ['range' => 'Todos los ciclos', 'generatedBy' => 'Admin', 'generatedAt' => '28/07/2026'],
    );

    // La hoja Detalle lleva un encabezado antes de las filas: una sola fila
    // de datos significa una fila mas que el encabezado.
    $detail = $export->sheets()[1]->array();

    expect(collect($detail)->filter(fn (array $row): bool => ($row[1] ?? null) === 'Ana'))->toHaveCount(1)
        ->and(collect($detail)->filter(fn (array $row): bool => ($row[1] ?? null) === 'Juan'))->toHaveCount(0);
});

it('forbids a seller from exporting', function () {
    $this->actingAs($this->ana)->get(route('payroll-payments.export'))->assertForbidden();
});
```

- [x] **Step 3: Corre la prueba y verifica que falla**

Run: `php artisan test --filter=PayrollExportTest`
Expected: FAIL con `Route [payroll-payments.export] not defined`.

- [x] **Step 4: Escribe las hojas**

`app/Exports/PayrollReportExport.php`:

```php
<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class PayrollReportExport implements WithMultipleSheets
{
    /**
     * @param  Collection<int, \App\Models\PayrollPayment>  $payments
     * @param  array{range: string, generatedBy: string, generatedAt: string}  $meta
     */
    public function __construct(
        private readonly Collection $payments,
        private readonly array $meta,
    ) {}

    /** @return array<int, object> */
    public function sheets(): array
    {
        return [
            new PayrollSummarySheet($this->payments, $this->meta),
            new PayrollDetailSheet($this->payments, $this->meta),
        ];
    }
}
```

`app/Exports/PayrollSummarySheet.php`:

```php
<?php

namespace App\Exports;

use App\Models\PayrollPayment;
use App\Support\Branding;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

class PayrollSummarySheet implements FromArray, WithColumnWidths, WithEvents, WithTitle
{
    /** Fila en la que arranca el encabezado de la tabla; arriba va la portada. */
    private const HEADER_ROW = 6;

    /**
     * @param  Collection<int, PayrollPayment>  $payments
     * @param  array{range: string, generatedBy: string, generatedAt: string}  $meta
     */
    public function __construct(
        private readonly Collection $payments,
        private readonly array $meta,
    ) {}

    public function title(): string
    {
        return 'Resumen';
    }

    public function array(): array
    {
        $branding = Branding::current();

        $rows = [
            [$branding['name'], null, null, null, null, null, null],
            [$branding['nit'] ? 'NIT '.$branding['nit'] : null, null, null, null, null, null, null],
            ['Informe de nómina · '.$this->meta['range'], null, null, null, null, null, null],
            ['Generado por '.$this->meta['generatedBy'].' el '.$this->meta['generatedAt'], null, null, null, null, null, null],
            [null, null, null, null, null, null, null],
            ['Vendedor', 'Ciclos pagados', 'Ventas', 'Salario base', 'Comisiones', 'Pagado', 'Diferencia'],
        ];

        $totals = [0, 0.0, 0.0, 0.0, 0.0, 0.0];

        foreach ($this->payments->groupBy(fn (PayrollPayment $p): string => $p->user->name) as $name => $group) {
            $row = [
                $name,
                $group->count(),
                (float) $group->sum('sales_total'),
                (float) $group->sum('base_salary'),
                (float) $group->sum('commission_total'),
                (float) $group->sum('paid_amount'),
                round($group->sum(fn (PayrollPayment $p): float => $p->difference()), 2),
            ];

            $rows[] = $row;

            foreach ([1, 2, 3, 4, 5, 6] as $i) {
                $totals[$i - 1] += $row[$i];
            }
        }

        $rows[] = ['Total', ...$totals];

        return $rows;
    }

    public function columnWidths(): array
    {
        return ['A' => 30, 'B' => 15, 'C' => 18, 'D' => 16, 'E' => 16, 'F' => 16, 'G' => 15];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $last = $sheet->getHighestRow();

                SheetStyle::apply($sheet, self::HEADER_ROW, $last, 'G', 'C');

                // Portada.
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16);
                $sheet->getStyle('A3')->getFont()->setBold(true);
                $sheet->getStyle('A2:A4')->getFont()->getColor()->setRGB('6B7280');

                // Fila de totales: negrita con borde superior.
                $sheet->getStyle("A{$last}:G{$last}")->getFont()->setBold(true);
                $sheet->getStyle("A{$last}:G{$last}")->getBorders()->getTop()->setBorderStyle('thin');
                $sheet->getStyle("A{$last}:G{$last}")->getFill()
                    ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F3F4F6');

                $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
            },
        ];
    }
}
```

`app/Exports/PayrollDetailSheet.php`:

```php
<?php

namespace App\Exports;

use App\Models\PayrollPayment;
use App\Support\PayCycle;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

class PayrollDetailSheet implements FromArray, WithColumnWidths, WithEvents, WithTitle
{
    private const HEADER_ROW = 1;

    /**
     * @param  Collection<int, PayrollPayment>  $payments
     * @param  array{range: string, generatedBy: string, generatedAt: string}  $meta
     */
    public function __construct(
        private readonly Collection $payments,
        private readonly array $meta,
    ) {}

    public function title(): string
    {
        return 'Detalle';
    }

    public function array(): array
    {
        $rows = [[
            'Folio', 'Vendedor', 'Ciclo', 'Esquema', 'Ventas', 'Base', 'Comisión',
            'Calculado', 'Pagado', 'Diferencia', 'Justificación', 'Estado', 'Registró', 'Fecha',
        ]];

        foreach ($this->payments as $payment) {
            $rows[] = [
                $payment->folio(),
                $payment->user->name,
                PayCycle::label($payment->cycle),
                $payment->compensation_type->label(),
                (float) $payment->sales_total,
                (float) $payment->base_salary,
                (float) $payment->commission_total,
                (float) $payment->calculated_amount,
                (float) $payment->paid_amount,
                $payment->difference(),
                $payment->note,
                $payment->isVoided() ? 'Anulado: '.$payment->void_reason : 'Vigente',
                $payment->paidBy?->name,
                $payment->paid_at->timezone(config('aroma.timezone'))->format('d/m/Y'),
            ];
        }

        return $rows;
    }

    public function columnWidths(): array
    {
        return [
            'A' => 12, 'B' => 22, 'C' => 16, 'D' => 14, 'E' => 16, 'F' => 14, 'G' => 14,
            'H' => 16, 'I' => 16, 'J' => 14, 'K' => 30, 'L' => 24, 'M' => 20, 'N' => 12,
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();

                SheetStyle::apply($sheet, self::HEADER_ROW, $sheet->getHighestRow(), 'N', 'E');
                $sheet->setAutoFilter('A1:N1');
            },
        ];
    }
}
```

`app/Exports/SheetStyle.php` — el estilo compartido, para no repetirlo en las dos hojas:

```php
<?php

namespace App\Exports;

use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Lo que separa este archivo de una tabla cruda.
 *
 * El bloque de impresion es el que decide si el informe se comparte tal
 * cual o hay que arreglarlo antes de imprimirlo.
 */
class SheetStyle
{
    private const HEADER_BG = '1F2937';
    private const STRIPE_BG = 'F9FAFB';

    /** Moneda colombiana sin centavos: los pesos no se manejan en fracciones. */
    private const MONEY = '"$" #,##0';

    /**
     * @param  string  $lastColumn      ultima columna con datos, p. ej. 'N'
     * @param  string  $firstMoneyColumn primera columna de montos, p. ej. 'E'
     */
    public static function apply(Worksheet $sheet, int $headerRow, int $lastRow, string $lastColumn, string $firstMoneyColumn): void
    {
        $sheet->getStyle("A{$headerRow}:{$lastColumn}{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::HEADER_BG]],
        ]);

        $sheet->getStyle("{$firstMoneyColumn}".($headerRow + 1).":{$lastColumn}{$lastRow}")
            ->getNumberFormat()->setFormatCode(self::MONEY);

        for ($row = $headerRow + 1; $row <= $lastRow; $row++) {
            if ($row % 2 === 0) {
                $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->getFill()
                    ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::STRIPE_BG);
            }
        }

        // El panel se congela debajo del encabezado: al bajar por 200 pagos
        // hay que seguir sabiendo que columna se esta mirando.
        $sheet->freezePane('A'.($headerRow + 1));

        $setup = $sheet->getPageSetup();
        $setup->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $setup->setFitToWidth(1);
        $setup->setFitToHeight(0);
        // El encabezado se repite en cada pagina impresa.
        $setup->setRowsToRepeatAtTopByStartAndEnd($headerRow, $headerRow);

        $margins = $sheet->getPageMargins();
        $margins->setTop(0.4)->setBottom(0.4)->setLeft(0.4)->setRight(0.4);

        $sheet->getHeaderFooter()->setOddFooter('&R Página &P de &N');
    }
}
```

> El color `1F2937` del encabezado es un gris oscuro neutro. Si quieres el color de marca del sistema, cambia la constante `HEADER_BG` — está en un solo sitio a propósito.

- [x] **Step 5: Escribe el controlador y la ruta**

`app/Http/Controllers/PayrollExportController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Exports\PayrollReportExport;
use App\Models\PayrollPayment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PayrollExportController extends Controller
{
    public function show(Request $request): BinaryFileResponse
    {
        $this->authorize('export', PayrollPayment::class);

        // Los mismos filtros que el historial: dos formularios de filtros son
        // dos formularios que pueden discrepar.
        $filters = $request->validate([
            'seller' => ['nullable', 'integer'],
            'from' => ['nullable', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            // after_or_equal y no gte: para valores no numericos gte compara
            // longitud de cadena, y todo ciclo 'YYYY-MM' mide 7 caracteres,
            // asi que nunca rechazaria nada. after_or_equal interpreta ambos
            // lados como fecha ('2026-07' -> 2026-07-01) y ordena de verdad.
            'to' => ['nullable', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/', 'after_or_equal:from'],
            'voided' => ['nullable', 'boolean'],
        ]);

        $payments = PayrollPayment::query()
            ->with(['user:id,name', 'paidBy:id,name'])
            ->when(isset($filters['seller']), fn (Builder $query) => $query->where('user_id', $filters['seller']))
            ->when(isset($filters['from']), fn (Builder $query) => $query->where('cycle', '>=', $filters['from']))
            ->when(isset($filters['to']), fn (Builder $query) => $query->where('cycle', '<=', $filters['to']))
            ->unless($filters['voided'] ?? false, fn (Builder $query) => $query->live())
            ->orderBy('cycle')
            ->orderBy('user_id')
            ->get();

        $export = new PayrollReportExport($payments, [
            'range' => $this->rangeLabel($filters),
            'generatedBy' => $request->user()->name,
            'generatedAt' => Carbon::now(config('aroma.timezone'))->format('d/m/Y'),
        ]);

        return Excel::download($export, $this->filename($filters, $payments->first()?->user->name));
    }

    /** @param array<string, mixed> $filters */
    private function rangeLabel(array $filters): string
    {
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;

        return match (true) {
            $from !== null && $to !== null => "Ciclos {$from} a {$to}",
            $from !== null => "Desde {$from}",
            $to !== null => "Hasta {$to}",
            default => 'Todos los ciclos',
        };
    }

    /** @param array<string, mixed> $filters */
    private function filename(array $filters, ?string $sellerName): string
    {
        $parts = ['nomina'];

        if (isset($filters['seller']) && $sellerName !== null) {
            $parts[] = str($sellerName)->slug()->value();
        }

        if (isset($filters['from']) && isset($filters['to'])) {
            $parts[] = $filters['from'].'_'.$filters['to'];
        } elseif (isset($filters['from'])) {
            $parts[] = $filters['from'];
        } elseif (isset($filters['to'])) {
            $parts[] = $filters['to'];
        }

        return implode('-', $parts).'.xlsx';
    }
}
```

En `routes/web.php` agrega el import `use App\Http\Controllers\PayrollExportController;` y la ruta. Va **antes** de las rutas con parámetro: hoy no chocan, pero el orden deja el archivo a salvo de que alguien agregue después un `/pagos/{payrollPayment}`.

```php
    Route::get('/pagos/exportar', [PayrollExportController::class, 'show'])->name('payroll-payments.export');
```

- [x] **Step 6: Agrega el botón**

En `resources/js/Pages/PayrollPayments/Index.jsx`, suma `Sheet` a los iconos y pasa el botón al `PageHeader`:

```jsx
            <PageHeader
                title={isManager ? 'Pagos' : 'Mis pagos'}
                description={isManager
                    ? 'Todo lo que se le ha pagado a cada vendedor.'
                    : 'Lo que has recibido, ciclo por ciclo.'}
                action={isManager ? (
                    <Button variant="outline" asChild>
                        <a href={route('payroll-payments.export', filters)}>
                            <Sheet className="size-4" />Exportar Excel
                        </a>
                    </Button>
                ) : null}
            />
```

- [x] **Step 7: Corre la prueba**

Run: `php artisan test --filter=PayrollExportTest`
Expected: PASS (4 pruebas).

- [x] **Step 8: Commit**

```bash
git add composer.json composer.lock app/Exports app/Http/Controllers/PayrollExportController.php routes/web.php resources/js/Pages/PayrollPayments/Index.jsx tests/Feature/PayrollExportTest.php
git commit -m "feat: exporta el informe de nomina a Excel

Dos hojas con encabezado de marca, panel congelado, moneda formateada y
configuracion de impresion: horizontal, ajustado a una pagina de ancho
y con el encabezado repitiendose en cada hoja. Toma los filtros que ya
esten puestos en el historial.

Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>"
```

---

## Task 14: Widget del vendedor en el Dashboard

**Files:**
- Modify: `app/Http/Controllers/DashboardController.php`
- Create: `resources/js/Components/EarningsWidget.jsx`
- Modify: `resources/js/Pages/Dashboard.jsx`
- Test: `tests/Feature/EarningsWidgetTest.php`

**Interfaces:**
- Consumes: `Earnings`, `PayCycle`, `Sale::subtotalsByUser`, `Setting`, `CompensationProfile`, `PayrollPayment`.
- Produces: prop `earnings` del Dashboard — `null`, o `{cycle_label, type, sales_total, base_salary, commission_total, total, breakdown, next_tier, pending}`.

- [x] **Step 1: Escribe la prueba**

`tests/Feature/EarningsWidgetTest.php`:

```php
<?php

use App\Enums\CommissionType;
use App\Enums\Role;
use App\Models\CommissionTier;
use App\Models\CompensationProfile;
use App\Models\PayrollPayment;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\User;

afterEach(function (): void {
    (new ReflectionProperty(Setting::class, 'memo'))->setValue(null, null);
});

beforeEach(function (): void {
    $this->travelTo('2026-08-05 15:00:00');
    $this->seller = User::factory()->create(['role' => Role::Vendedor]);
});

it('shows the seller what they have earned so far this cycle', function () {
    CompensationProfile::factory()->commission(3)->for($this->seller)->create();
    Sale::factory()->create(['user_id' => $this->seller->id, 'subtotal' => 5000000, 'created_at' => '2026-08-03 15:00:00']);

    $this->actingAs($this->seller)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->where('earnings.cycle_label', 'Agosto 2026')
            ->where('earnings.sales_total', money(5000000))
            ->where('earnings.total', money(150000)));
});

it('sends null when the global switch is off', function () {
    Setting::set('show_earnings_widget', '0');
    CompensationProfile::factory()->commission()->for($this->seller)->create();

    $this->actingAs($this->seller)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('earnings', null));
});

it('sends null when the seller switch is off', function () {
    CompensationProfile::factory()->commission()->hidden()->for($this->seller)->create();

    // No manda los datos con una bandera de ocultar: lo que no se envia no
    // se puede inspeccionar en las herramientas del navegador.
    $this->actingAs($this->seller)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('earnings', null));
});

it('sends null for a seller with no scheme and for a manager', function () {
    $this->actingAs($this->seller)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('earnings', null));

    $admin = User::factory()->create(['role' => Role::Admin]);
    $this->actingAs($admin)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('earnings', null));
});

it('measures progress from the previous tier, not from zero', function () {
    $profile = CompensationProfile::factory()->fixed(1400000, CommissionType::Fixed)->for($this->seller)->create();
    CommissionTier::factory()->for($profile, 'profile')->create(['threshold_amount' => 10000000, 'reward_value' => 100000]);
    CommissionTier::factory()->for($profile, 'profile')->create(['threshold_amount' => 20000000, 'reward_value' => 200000]);

    Sale::factory()->create(['user_id' => $this->seller->id, 'subtotal' => 15000000, 'created_at' => '2026-08-03 15:00:00']);

    // Va en 15M: alcanzo el tope de 10M y esta a mitad de camino del de 20M.
    $this->actingAs($this->seller)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->where('earnings.next_tier.threshold', money(20000000))
            ->where('earnings.next_tier.progress', 0.5));
});

it('has no next tier once every tier is reached', function () {
    $profile = CompensationProfile::factory()->fixed(1400000, CommissionType::Fixed)->for($this->seller)->create();
    CommissionTier::factory()->for($profile, 'profile')->create(['threshold_amount' => 1000000, 'reward_value' => 50000]);

    Sale::factory()->create(['user_id' => $this->seller->id, 'subtotal' => 5000000, 'created_at' => '2026-08-03 15:00:00']);

    $this->actingAs($this->seller)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('earnings.next_tier', null));
});

it('lists the closed cycles the seller is still owed', function () {
    $profile = CompensationProfile::factory()->commission(3)->for($this->seller)->create();
    $profile->forceFill(['created_at' => '2026-06-01 12:00:00'])->save();

    Sale::factory()->create(['user_id' => $this->seller->id, 'subtotal' => 1000000, 'created_at' => '2026-07-10 15:00:00']);
    PayrollPayment::factory()->create(['user_id' => $this->seller->id, 'cycle' => '2026-06']);

    $this->actingAs($this->seller)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->has('earnings.pending', 1)
            ->where('earnings.pending.0.cycle_label', 'Julio 2026')
            ->where('earnings.pending.0.total', money(30000)));
});
```

- [x] **Step 2: Corre la prueba y verifica que falla**

Run: `php artisan test --filter=EarningsWidgetTest`
Expected: FAIL — el Dashboard todavía no manda la prop `earnings`.

- [x] **Step 3: Amplía `DashboardController`**

Suma los imports:

```php
use App\Models\CompensationProfile;
use App\Models\PayrollPayment;
use App\Models\Sale;
use App\Models\Setting;
use App\Support\Earnings;
use App\Support\PayCycle;
```

Agrega la prop en `index()`:

```php
            'earnings' => $this->earnings($request->user()),
```

Y estos métodos privados al final de la clase:

```php
    /**
     * Lo que el vendedor lleva ganado en el ciclo en curso.
     *
     * Se calcula al renderizar la pagina: no hay refresco automatico.
     *
     * Devuelve null cuando no corresponde mostrarlo, en vez de mandar los
     * datos con una bandera de ocultar: lo que no se envia no se puede
     * inspeccionar en las herramientas del navegador.
     *
     * @return array<string, mixed>|null
     */
    private function earnings(User $user): ?array
    {
        if ($user->role !== Role::Vendedor || Setting::get('show_earnings_widget', '1') !== '1') {
            return null;
        }

        $profile = $user->compensationProfile()->with('tiers')->first();

        if ($profile === null || ! $profile->shows_widget) {
            return null;
        }

        $cycle = PayCycle::current();
        $salesTotal = (float) (Sale::subtotalsByUser($cycle, $user->id)->get($user->id) ?? 0);

        return [
            ...Earnings::for($profile, $salesTotal),
            'cycle_label' => PayCycle::label($cycle),
            'type' => $profile->type->value,
            'next_tier' => $this->nextTier($profile, $salesTotal),
            'pending' => $this->pendingForSeller($user, $profile),
        ];
    }

    /**
     * El proximo tope sin alcanzar y que tan cerca esta.
     *
     * El progreso se mide entre el tope anterior y el siguiente, no desde
     * cero, para que la barra refleje lo que falta y no lo que ya se cobro.
     *
     * @return array{threshold: float, reward: float, progress: float}|null
     */
    private function nextTier(CompensationProfile $profile, float $salesTotal): ?array
    {
        $previous = 0.0;

        foreach ($profile->tiers as $tier) {
            $threshold = (float) $tier->threshold_amount;

            if ($salesTotal < $threshold) {
                $span = $threshold - $previous;

                return [
                    'threshold' => $threshold,
                    'reward' => (float) $tier->reward_value,
                    'progress' => $span <= 0 ? 1.0 : round(min(1, max(0, ($salesTotal - $previous) / $span)), 4),
                ];
            }

            $previous = $threshold;
        }

        return null;
    }

    /**
     * Ciclos cerrados que el vendedor todavia tiene sin cobrar, maximo tres.
     *
     * El monto es una estimacion con el esquema vigente: la cifra
     * autoritativa es la que se congela al liquidar.
     *
     * @return array<int, array{cycle_label: string, total: float}>
     */
    private function pendingForSeller(User $user, CompensationProfile $profile): array
    {
        $lastClosed = PayCycle::lastClosed();
        $from = max(
            PayCycle::shift($lastClosed, -11),
            $profile->created_at->setTimezone(config('aroma.timezone'))->format(PayCycle::FORMAT),
        );

        $paid = PayrollPayment::query()->live()->where('user_id', $user->id)->pluck('cycle')->flip();

        return collect(PayCycle::range($from, $lastClosed))
            ->reverse()
            ->reject(fn (string $cycle): bool => $paid->has($cycle))
            ->take(3)
            ->map(fn (string $cycle): array => [
                'cycle_label' => PayCycle::label($cycle),
                'total' => Earnings::for(
                    $profile,
                    (float) (Sale::subtotalsByUser($cycle, $user->id)->get($user->id) ?? 0),
                )['total'],
            ])
            ->values()
            ->all();
    }
```

- [x] **Step 4: Escribe el widget**

`resources/js/Components/EarningsWidget.jsx`:

```jsx
import { Link } from '@inertiajs/react';
import { Check, ReceiptText, TrendingUp } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { formatCurrency } from '@/lib/format';

export default function EarningsWidget({ earnings, userName }) {
    const { next_tier: nextTier, pending } = earnings;

    return (
        <Card className="rounded-lg">
            <CardHeader className="flex-row items-center justify-between gap-4">
                <div>
                    <CardTitle>Hola, {userName}</CardTitle>
                    <p className="text-sm text-muted-foreground">Lo que llevas ganado en {earnings.cycle_label}.</p>
                </div>
                <TrendingUp className="size-5 text-primary" aria-hidden="true" />
            </CardHeader>

            <CardContent className="space-y-6">
                <div className="@container">
                    <div className="grid gap-4 @md:grid-cols-3">
                        <div>
                            <p className="text-xs text-muted-foreground">Ventas del mes</p>
                            <p className="text-lg font-semibold tabular-nums">{formatCurrency(earnings.sales_total)}</p>
                        </div>
                        <div>
                            <p className="text-xs text-muted-foreground">
                                {earnings.type === 'comision' ? 'Comisión acumulada' : 'Salario base'}
                            </p>
                            <p className="text-lg font-semibold tabular-nums">
                                {formatCurrency(earnings.type === 'comision' ? earnings.commission_total : earnings.base_salary)}
                            </p>
                        </div>
                        <div>
                            <p className="text-xs text-muted-foreground">Vas ganando</p>
                            <p className="text-lg font-semibold tabular-nums text-primary">{formatCurrency(earnings.total)}</p>
                        </div>
                    </div>
                </div>

                {earnings.breakdown.length > 0 && (
                    <ul className="space-y-1.5 text-sm">
                        {earnings.breakdown.map((line, index) => (
                            <li key={index} className="flex items-center justify-between gap-4">
                                <span className="flex items-center gap-2 text-muted-foreground">
                                    {line.concepto === 'Tope alcanzado' && <Check className="size-4 text-success" aria-hidden="true" />}
                                    {line.concepto}
                                    {line.detalle && <span className="text-xs">· {line.detalle}</span>}
                                </span>
                                <span className="tabular-nums">{formatCurrency(line.monto)}</span>
                            </li>
                        ))}
                    </ul>
                )}

                {nextTier && (
                    <div className="space-y-2">
                        <div className="flex items-center justify-between gap-4 text-sm">
                            <span className="text-muted-foreground">
                                Siguiente tope: {formatCurrency(nextTier.threshold)} → {formatCurrency(nextTier.reward)}
                            </span>
                            <span className="tabular-nums">{Math.round(nextTier.progress * 100)}%</span>
                        </div>
                        <div
                            className="h-2 overflow-hidden rounded-full bg-muted"
                            role="progressbar"
                            aria-valuenow={Math.round(nextTier.progress * 100)}
                            aria-valuemin={0}
                            aria-valuemax={100}
                            aria-label="Avance hacia el siguiente tope"
                        >
                            <div className="h-full rounded-full bg-primary" style={{ width: `${nextTier.progress * 100}%` }} />
                        </div>
                    </div>
                )}

                {pending.length > 0 && (
                    <div className="space-y-1.5 rounded-lg border border-warning/40 bg-warning-soft p-3 text-sm text-warning">
                        {pending.map((cycle) => (
                            <p key={cycle.cycle_label}>
                                {cycle.cycle_label} · {formatCurrency(cycle.total)} · pendiente
                            </p>
                        ))}
                    </div>
                )}

                <Button variant="outline" size="sm" asChild>
                    <Link href={route('payroll-payments.index')}>
                        <ReceiptText className="size-4" />Ver mis pagos
                    </Link>
                </Button>
            </CardContent>
        </Card>
    );
}
```

- [x] **Step 5: Enchúfalo en el Dashboard**

En `resources/js/Pages/Dashboard.jsx`, agrega `earnings` a las props del componente, importa el widget y reemplaza **todo** el bloque `if (stats === null) { … }` —la tarjeta que hoy dice que los módulos todavía no están disponibles— por:

```jsx
    // Un Vendedor recibe null en cada metrica global: no hay datos parciales
    // que malinterpretar. Lo que si ve es lo suyo.
    if (stats === null) {
        return (
            <AppLayout title="Dashboard">
                {earnings ? (
                    <EarningsWidget earnings={earnings} userName={auth.user.name} />
                ) : (
                    <Card className="rounded-lg">
                        <CardContent className="space-y-3 p-8">
                            <h2 className="text-lg font-semibold">Hola, {auth.user.name}</h2>
                            <p className="text-sm text-muted-foreground">
                                Aquí verás tu resumen cuando tu administrador configure tu esquema de pago.
                                Mientras tanto puedes consultar los pagos que ya recibiste.
                            </p>
                            <Button variant="outline" size="sm" asChild>
                                <Link href={route('payroll-payments.index')}>
                                    <ReceiptText className="size-4" />Ver mis pagos
                                </Link>
                            </Button>
                        </CardContent>
                    </Card>
                )}
            </AppLayout>
        );
    }
```

Asegúrate de que el archivo importe `Link` de `@inertiajs/react`, `ReceiptText` de `lucide-react`, `Button` de `@/Components/ui/button` y `EarningsWidget` de `@/Components/EarningsWidget`.

- [x] **Step 6: Corre las pruebas**

Run: `php artisan test --filter="EarningsWidgetTest|DashboardTest"`
Expected: PASS. `DashboardTest` no debe romperse: para un Admin `earnings` sigue siendo `null`.

- [x] **Step 7: Commit**

```bash
git add app/Http/Controllers/DashboardController.php resources/js/Components/EarningsWidget.jsx resources/js/Pages/Dashboard.jsx tests/Feature/EarningsWidgetTest.php
git commit -m "feat: muestra al vendedor lo que lleva ganado en el mes

Se calcula al renderizar la pagina, sin refresco automatico. Cuando no
corresponde mostrarlo manda null en vez de los datos con una bandera de
ocultar: lo que no se envia no se puede inspeccionar en el navegador.

Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>"
```

---

## Task 15: Cierre

**Files:**
- Modify: los que haga falta según lo que salga.

- [x] **Step 1: Corre toda la suite**

Run: `php artisan test`
Expected: PASS. Presta atención a `SharedPropsTest`, `DashboardTest`, `SettingControllerTest` y `DemoSeederTest`, que son las que más probablemente se vean afectadas por los cambios de esta fase. Arregla lo que falle antes de seguir.

- [x] **Step 2: Pasa Pint**

```bash
./vendor/bin/pint
git diff --stat
```

Revisa que los cambios sean solo de formato.

- [x] **Step 3: Compila el frontend**

```bash
npm run build
```

Expected: build sin errores. Si Vite se queja de un import que no existe, revisa los componentes nuevos (`PayrollPayDialog`, `PayrollVoidDialog`, `EarningsWidget`) y los iconos agregados a `AppSidebar`.

- [ ] **Step 4: Repaso a mano** — pendiente, lo hace el usuario.

Con `composer dev` corriendo, entra como Admin y comprueba:

1. **Ajustes** — guarda nombre, NIT y logo; el logo se ve al recargar; *Quitar logo* lo borra.
2. **Nómina** — abre en el último ciclo cerrado; cambia de ciclo; el mes en curso no ofrece *Pagar*.
3. **Configurar** — crea un esquema de comisión y otro de salario fijo con dos topes; agrega y quita topes.
4. **Pagar** — el monto arranca en el calculado; cámbialo y comprueba que exige justificación; confirma.
5. **Desprendible** — ábrelo; revisa que el logo, el nombre y el NIT salgan, y que el desglose coincida.
6. **Anular** — anula el pago; el ciclo vuelve a *Pendiente*; el desprendible ahora sale marcado.
7. **Excel** — expórtalo con y sin filtros; ábrelo y mira la vista previa de impresión.
8. **Widget** — entra como Vendedor con esquema configurado; apaga el interruptor global en Ajustes y comprueba que desaparece, pero *Mis pagos* sigue accesible.

- [ ] **Step 5: Commit final**

```bash
git add -A
git commit -m "chore: cierra la Fase 5

Suite completa en verde, Pint aplicado y build de produccion generado.

Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>"
```

---

## Auto-revisión del plan

Contrastado contra el spec, sección por sección:

| Sección del spec | Tarea |
|---|---|
| Decisiones 1-6 (esquemas y topes) | 1, 3, 6 |
| Decisión 7-8 (ciclo y corte) | 1, 8 |
| Decisión 9-10 (un pago por ciclo, adelantos) | 8, 9 |
| Decisión 11-13 (servidor calcula, congela, no guarda la diferencia) | 2, 8 |
| Decisión 14 + costura Fase 6 (desglose como lista) | 2, 3 |
| Decisión 15 (solo Vendedores) | 6, 8, 14 |
| Decisión 16-17 (visibilidad doble, historial siempre) | 10, 11, 14 |
| Decisión 18 (folio) | 2, 12 |
| Decisión 19 (Excel toma los filtros del historial) | 13 |
| Decisión 20 (datos del negocio) | 11 |
| Modelo de datos | 2 |
| Enums | 1 |
| Cálculo | 3, 4 |
| Interfaz: nómina, configurar, pago, historial, widget | 6, 7, 8, 9, 10, 14 |
| Exportables | 12, 13 |
| Rutas | 6, 7, 8, 9, 10, 12, 13 |
| Validación | 6, 8, 9 |
| Permisos | 5 |
| Pruebas | todas |
| Dependencias nuevas | 12, 13 |

Sin huecos. Los nombres de método usados en tareas posteriores coinciden con los definidos antes: `PayCycle::{bounds, current, lastClosed, isClosed, label, shift, range}`, `Earnings::for`, `Sale::subtotalsByUser`, `PayrollPayment::{folio, difference, isVoided, live}`, `Branding::current`, `CompensationProfile::tiers`, `User::compensationProfile`.



