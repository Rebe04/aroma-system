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
- **Rejillas con container queries, nunca con viewport.** Envuelve en `<div className="@container">` y usa `@md:`/`@2xl:`, no `sm:`/`lg:`. El sidebar de 17rem hace que los breakpoints de viewport mientan sobre el ancho real y recorten los montos. Mira `resources/js/pages/Shifts/Show.jsx` para el patrón ya aplicado.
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
| `resources/js/pages/Payroll/Compensation.jsx` | Formulario del esquema | 6 |
| `resources/js/pages/Payroll/Index.jsx` | Nómina del ciclo | 7 |
| `resources/js/Components/PayrollPayDialog.jsx` | Diálogo de pago con ajuste | 8 |
| `resources/js/pages/PayrollPayments/Index.jsx` | Historial | 10 |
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

- [ ] **Step 1: Escribe las pruebas de los enums**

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

- [ ] **Step 2: Corre las pruebas y verifica que fallan**

Run: `php artisan test --filter=CompensationEnumsTest`
Expected: FAIL con `Class "App\Enums\CompensationType" not found`.

- [ ] **Step 3: Escribe los dos enums**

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

- [ ] **Step 4: Corre las pruebas de los enums**

Run: `php artisan test --filter=CompensationEnumsTest`
Expected: PASS (4 pruebas).

- [ ] **Step 5: Escribe la prueba de `PayCycle`**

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

- [ ] **Step 6: Corre la prueba y verifica que falla**

Run: `php artisan test --filter=PayCycleTest`
Expected: FAIL con `Class "App\Support\PayCycle" not found`.

- [ ] **Step 7: Escribe `PayCycle`**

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

- [ ] **Step 8: Corre la prueba de `PayCycle`**

Run: `php artisan test --filter=PayCycleTest`
Expected: PASS (8 pruebas).

- [ ] **Step 9: Commit**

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

- [ ] **Step 1: Escribe la prueba de los modelos**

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

- [ ] **Step 2: Corre la prueba y verifica que falla**

Run: `php artisan test --filter=PayrollModelTest`
Expected: FAIL con `Class "App\Models\PayrollPayment" not found`.

- [ ] **Step 3: Escribe las tres migraciones**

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

- [ ] **Step 4: Escribe los tres modelos y la relación en `User`**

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

- [ ] **Step 5: Escribe las tres factories**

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

- [ ] **Step 6: Corre las migraciones y la prueba**

```bash
php artisan migrate
php artisan test --filter=PayrollModelTest
```

Expected: las migraciones corren sin error y las 7 pruebas pasan.

- [ ] **Step 7: Commit**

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

- [ ] **Step 1: Escribe la prueba del cálculo**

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

- [ ] **Step 2: Corre la prueba y verifica que falla**

Run: `php artisan test --filter=EarningsTest`
Expected: FAIL con `Class "App\Support\Earnings" not found`.

- [ ] **Step 3: Escribe `Earnings`**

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

- [ ] **Step 4: Corre la prueba**

Run: `php artisan test --filter=EarningsTest`
Expected: PASS (9 pruebas).

- [ ] **Step 5: Commit**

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

- [ ] **Step 1: Escribe la prueba**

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

- [ ] **Step 2: Corre la prueba y verifica que falla**

Run: `php artisan test --filter=PayrollSalesTest`
Expected: FAIL con `Call to undefined method App\Models\Sale::subtotalsByUser()`.

- [ ] **Step 3: Agrega el método a `Sale`**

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

- [ ] **Step 4: Corre la prueba**

Run: `php artisan test --filter=PayrollSalesTest`
Expected: PASS (6 pruebas).

- [ ] **Step 5: Commit**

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

- [ ] **Step 1: Escribe la prueba de las políticas**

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

- [ ] **Step 2: Corre la prueba y verifica que falla**

Run: `php artisan test --filter=PayrollPolicyTest`
Expected: FAIL — sin política, `can('viewAny', CompensationProfile::class)` devuelve `false` para el Admin.

- [ ] **Step 3: Escribe las dos políticas**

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

- [ ] **Step 4: Agrega las claves compartidas**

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

- [ ] **Step 5: Revisa que `SharedPropsTest` siga pasando**

Run: `php artisan test --filter=SharedPropsTest`

Si falla porque afirma la lista completa de claves de `can` (por ejemplo con un `toHaveKeys` exhaustivo o comparando un arreglo entero), agrega `viewPayroll` y `viewPayrollPayments` a esa lista. Si pasa, no toques nada.

- [ ] **Step 6: Corre la prueba de políticas**

Run: `php artisan test --filter=PayrollPolicyTest`
Expected: PASS (5 pruebas).

- [ ] **Step 7: Commit**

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
- Create: `resources/js/pages/Payroll/Compensation.jsx`
- Modify: `routes/web.php`
- Test: `tests/Feature/CompensationProfileTest.php`

**Interfaces:**
- Consumes: `SaveCompensationProfile`, `CompensationProfilePolicy`, `CompensationType`, `CommissionType`, `Earnings` no se usa aquí.
- Produces:
  - Rutas `compensation.edit` (`GET /nomina/{user}/configuracion`) y `compensation.update` (`PUT /nomina/{user}/configuracion`).
  - `SaveCompensationProfile::handle(User $seller, array $data): CompensationProfile`.
  - Página Inertia `Payroll/Compensation` con props `seller`, `profile`, `typeOptions`, `tierTypeOptions`, `widgetGloballyOn`.

> **Nota:** este formulario redirige a `payroll.index`, que existe hasta la Tarea 7. Hasta entonces la prueba afirma el `redirect()` sin seguirlo; no agregues el enlace del sidebar todavía.

- [ ] **Step 1: Escribe la prueba**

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

- [ ] **Step 2: Corre la prueba y verifica que falla**

Run: `php artisan test --filter=CompensationProfileTest`
Expected: FAIL con `Route [compensation.update] not defined`.

- [ ] **Step 3: Escribe el Form Request**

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

- [ ] **Step 4: Escribe la Action**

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

- [ ] **Step 5: Escribe el controlador y las rutas**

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

- [ ] **Step 6: Escribe la pantalla**

`resources/js/pages/Payroll/Compensation.jsx`:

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

- [ ] **Step 7: Corre la prueba**

Run: `php artisan test --filter=CompensationProfileTest`
Expected: PASS (12 pruebas).

> Si `it('renders the form with the saved scheme')` falla con un error de Ziggy sobre `payroll.index`, es porque el breadcrumb la referencia y esa ruta llega en la Tarea 7. Deja el breadcrumb sin `href` (`{ label: 'Nómina' }`) hasta terminar la Tarea 7 y vuelve a ponerlo entonces.

- [ ] **Step 8: Commit**

```bash
git add app/Http/Requests/UpdateCompensationProfileRequest.php app/Actions/SaveCompensationProfile.php app/Http/Controllers/CompensationProfileController.php resources/js/pages/Payroll/Compensation.jsx routes/web.php tests/Feature/CompensationProfileTest.php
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
- Create: `resources/js/pages/Payroll/Index.jsx`
- Modify: `routes/web.php`, `resources/js/Components/AppSidebar.jsx`
- Test: `tests/Feature/PayrollScreenTest.php`

**Interfaces:**
- Consumes: `PayCycle`, `Earnings`, `Sale::subtotalsByUser`, `CompensationProfile`, `PayrollPayment`.
- Produces:
  - Ruta `payroll.index` (`GET /nomina`), con el ciclo en `?cycle=YYYY-MM`.
  - Página Inertia `Payroll/Index` con props `cycle` (`{value, label, is_open}`), `cycleOptions`, `rows`, `pendingCycles`.
  - Cada fila de `rows`: `{id, name, branch, is_active, scheme, scheme_tone, sales_total, calculated, breakdown, status, payment}`. `status` es `'en_curso' | 'pendiente' | 'pagado' | 'sin_configurar'`.

- [ ] **Step 1: Escribe la prueba**

`tests/Feature/PayrollScreenTest.php`:

```php
<?php

use App\Enums\CommissionType;
use App\Enums\Role;
use App\Models\CommissionTier;
use App\Models\CompensationProfile;
use App\Models\PayrollPayment;
use App\Models\Sale;
use App\Models\User;

beforeEach(function (): void {
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->travelTo('2026-08-05 15:00:00');
});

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

    Sale::factory()->create(['user_id' => $seller->id, 'subtotal' => 15000000, 'created_at' => '2026-07-15 15:00:00']);

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.sales_total', 15000000.0)
            ->where('rows.0.calculated', 1650000.0)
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

- [ ] **Step 2: Corre la prueba y verifica que falla**

Run: `php artisan test --filter=PayrollScreenTest`
Expected: FAIL con `Route [payroll.index] not defined`.

- [ ] **Step 3: Escribe el controlador**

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

- [ ] **Step 4: Escribe la pantalla**

`resources/js/pages/Payroll/Index.jsx`:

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

- [ ] **Step 5: Agrega la entrada al sidebar**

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

- [ ] **Step 6: Restaura el breadcrumb de la Tarea 6**

Si en la Tarea 6 dejaste el breadcrumb de `Payroll/Compensation.jsx` sin `href`, vuelve a ponerlo ahora que `payroll.index` existe:

```jsx
breadcrumbs={[{ label: 'Finanzas' }, { label: 'Nómina', href: route('payroll.index') }, { label: seller.name }]}
```

- [ ] **Step 7: Corre las pruebas**

Run: `php artisan test --filter="PayrollScreenTest|CompensationProfileTest"`
Expected: PASS (11 + 12 pruebas).

- [ ] **Step 8: Commit**

```bash
git add app/Http/Controllers/PayrollController.php resources/js/pages/Payroll routes/web.php resources/js/Components/AppSidebar.jsx tests/Feature/PayrollScreenTest.php
git commit -m "feat: agrega la pantalla de nomina por ciclo

Abre en el ultimo ciclo cerrado y no en el mes en curso: si hoy es 5 de
agosto, lo que hay por pagar es julio. Avisa de los ciclos atrasados
porque el pago se demora y la pantalla no puede depender de que el
dueno recuerde cuales faltan.

Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>"
```

---

<!-- PARTE 5 -->


