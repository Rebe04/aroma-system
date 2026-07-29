# Corrección de Fase 5 — Un ciclo pagado se lee, no se recalcula: Plan de Implementación

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Que la tabla de Nómina de un ciclo ya pagado muestre lo que dice el pago congelado —monto, esquema y ventas— en vez de recalcularlo con el esquema vigente, y que la pantalla de configurar avise antes de un cambio que sí movería plata.

**Architecture:** Cuando el ciclo seleccionado tiene un pago sin anular, `PayrollController::index()` arma la fila desde `payroll_payments` y no llama a `Earnings::for()`. La lógica de «qué ciclos debe este vendedor», hoy privada en el controlador, se extrae a `App\Support\Arrears` porque la necesitan dos pantallas. No hay migraciones ni cambios de esquema.

**Tech Stack:** Laravel 13 · PHP 8.3 · Inertia 2 · React 19 (JSX, no TSX) · Tailwind · shadcn/ui · Pest 4.

**Spec:** `docs/superpowers/specs/2026-07-28-nomina-ciclo-congelado-design.md`

## Global Constraints

Estas reglas aplican a **todas** las tareas. No se repiten en cada una.

- **Español de Colombia, tuteo, nunca voseo.** Todo el copy visible.
- **Los comentarios del código van en español sin tildes**, como el resto del proyecto (`// Un ciclo de nomina es un mes calendario...`). El copy visible **sí** lleva tildes. Son dos reglas distintas y ambas se respetan.
- **JSX, no TSX.** El proyecto no usa TypeScript en el frontend.
- **Rejillas con container queries, nunca con viewport.** No aparece ninguna rejilla nueva en este plan, pero si la agregas, `@container` + `@md:`, nunca `sm:`/`lg:`.
- **Sin migraciones.** Este plan no toca la base de datos. Si te ves escribiendo una, algo se salió del alcance.
- **El servidor calcula el dinero.** Ningún monto autoritativo llega desde el navegador.
- **Zona horaria:** `config('aroma.timezone')` = `America/Bogota`. La app sigue en UTC; nunca la cambies.
- **Pruebas con Pest.** `tests/Feature` para lo que toca base de datos o HTTP.
- **Correr una prueba:** `php artisan test --filter="texto del it"`. Toda la suite: `php artisan test`.
- **Antes de correr la suite, verifica que no haya config cacheado:** si `bootstrap/cache/config.php` existe, corre `php artisan config:clear`. `tests/TestCase.php` tiene una guarda que aborta si las pruebas no apuntan a SQLite en memoria — si la ves dispararse, ese es el motivo.
- **Formato:** `./vendor/bin/pint` antes de cada commit.
- **Commits en español**, uno por tarea, con `Co-Authored-By: Claude Opus 5 <noreply@anthropic.com>` al final.

## Estructura de archivos

| Archivo | Responsabilidad |
| --- | --- |
| `app/Support/Arrears.php` **(nuevo)** | Única fuente de «qué ciclos cerrados le quedan sin liquidar a un vendedor». |
| `app/Http/Controllers/PayrollController.php` | Arma la fila desde el pago congelado o desde el esquema vigente, según haya pago. Pierde `pendingCycles()`. |
| `app/Http/Controllers/CompensationProfileController.php` | Manda a la pantalla los ciclos en mora y el ciclo de regreso; redirige conservándolo. |
| `resources/js/Pages/Payroll/Index.jsx` | El enlace de *Configurar* lleva el ciclo seleccionado. |
| `resources/js/Pages/Payroll/Compensation.jsx` | Aviso de ciclos en mora, nota fija sobre la vigencia, y el ciclo de regreso en el envío. |
| `tests/Feature/ArrearsTest.php` **(nuevo)** | Las reglas de la mora, sueltas de cualquier pantalla. |
| `tests/Feature/PayrollScreenTest.php` | Que un ciclo pagado no se mueva. |
| `tests/Feature/CompensationProfileTest.php` | Que el aviso llegue y que el redirect vuelva al mes correcto. |

---

### Task 1: `App\Support\Arrears`

Extrae la lógica de mora del controlador sin cambiar su comportamiento. Al terminar esta tarea la pantalla de Nómina se ve exactamente igual; lo que cambia es dónde vive el cálculo.

**Files:**
- Create: `app/Support/Arrears.php`
- Create: `tests/Feature/ArrearsTest.php`
- Modify: `app/Http/Controllers/PayrollController.php` (borra `pendingCycles()` en las líneas 127-172 y la constante `LOOKBACK` de la línea 21)

**Interfaces:**
- Consumes: `App\Support\PayCycle::{lastClosed, shift, range, FORMAT}`, `App\Models\PayrollPayment::scopeLive()`, `App\Models\User::compensationProfile()`.
- Produces:
  - `Arrears::LOOKBACK` — `int`, vale `11`.
  - `Arrears::forSeller(User $seller): array<int, string>` — ciclos `'YYYY-MM'`, del más reciente al más viejo.
  - `Arrears::forSellers(Collection $sellers): Collection<int, array<int, string>>` — lo mismo, indexado por id de usuario, con una sola consulta de pagos.

- [ ] **Step 1: Escribe la prueba que falla**

Crea `tests/Feature/ArrearsTest.php`:

```php
<?php

use App\Enums\Role;
use App\Models\CompensationProfile;
use App\Models\PayrollPayment;
use App\Models\User;
use App\Support\Arrears;

beforeEach(function (): void {
    // Con hoy = 5 de agosto, el ultimo ciclo cerrado es julio y el piso de
    // doce meses cae en agosto de 2025.
    $this->travelTo('2026-08-05 15:00:00');
});

/**
 * Un vendedor con esquema creado en el ciclo indicado.
 *
 * La fecha del perfil importa: Arrears no cobra meses anteriores a que el
 * vendedor tuviera esquema, porque antes de eso no habia nada que pagarle.
 */
function sellerConfiguredSince(string $cycle): User
{
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    $profile = CompensationProfile::factory()->commission()->for($seller)->create();
    $profile->forceFill(['created_at' => "{$cycle}-01 12:00:00"])->save();

    return $seller;
}

it('lists closed cycles with no live payment, newest first', function () {
    $seller = sellerConfiguredSince('2026-05');
    PayrollPayment::factory()->create(['user_id' => $seller->id, 'cycle' => '2026-06']);

    expect(Arrears::forSeller($seller))->toBe(['2026-07', '2026-05']);
});

it('ignores cycles from before the scheme existed', function () {
    $seller = sellerConfiguredSince('2026-07');

    expect(Arrears::forSeller($seller))->toBe(['2026-07']);
});

it('owes nothing to a seller with no scheme', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);

    expect(Arrears::forSeller($seller))->toBe([]);
});

it('counts a voided payment as still owed', function () {
    $seller = sellerConfiguredSince('2026-07');
    PayrollPayment::factory()->voided()->create(['user_id' => $seller->id, 'cycle' => '2026-07']);

    expect(Arrears::forSeller($seller))->toBe(['2026-07']);
});

it('never counts the cycle in progress', function () {
    $seller = sellerConfiguredSince('2026-05');

    // Agosto esta corriendo: todavia no se debe.
    expect(Arrears::forSeller($seller))->not->toContain('2026-08');
});

it('stops twelve cycles back', function () {
    $seller = sellerConfiguredSince('2024-01');

    expect(Arrears::forSeller($seller))
        ->toHaveCount(12)
        ->toContain('2025-08')
        ->not->toContain('2025-07');
});

it('answers the same for many sellers as for one', function () {
    $ana = sellerConfiguredSince('2026-05');
    $beto = sellerConfiguredSince('2026-06');
    PayrollPayment::factory()->create(['user_id' => $ana->id, 'cycle' => '2026-06']);

    $many = Arrears::forSellers(
        User::where('role', Role::Vendedor)->with('compensationProfile')->get()
    );

    expect($many->get($ana->id))->toBe(Arrears::forSeller($ana))
        ->and($many->get($beto->id))->toBe(Arrears::forSeller($beto));
});
```

- [ ] **Step 2: Corre la prueba para verificar que falla**

Run: `php artisan test --filter=ArrearsTest`
Expected: FAIL — `Class "App\Support\Arrears" not found`.

- [ ] **Step 3: Escribe `Arrears`**

Crea `app/Support/Arrears.php`:

```php
<?php

namespace App\Support;

use App\Models\PayrollPayment;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Que ciclos cerrados le quedan sin liquidar a un vendedor.
 *
 * Vive aparte del controlador porque lo preguntan dos pantallas: la nomina,
 * para el aviso de ciclos atrasados, y la de configurar el esquema, para
 * advertir que cambiarlo ahora mueve la plata de esos meses.
 */
class Arrears
{
    /** Hasta doce ciclos atras: mas alla no hay nomina que cobrar. */
    public const LOOKBACK = 11;

    /** @return array<int, string> */
    public static function forSeller(User $seller): array
    {
        return self::forSellers(collect([$seller]))->get($seller->id, []);
    }

    /**
     * Indexado por id de vendedor. Resuelve todos los pagos en una consulta;
     * el perfil sale de la relacion, asi que conviene llegar con
     * with('compensationProfile') ya cargado.
     *
     * @param  Collection<int, User>  $sellers
     * @return Collection<int, array<int, string>>
     */
    public static function forSellers(Collection $sellers): Collection
    {
        $lastClosed = PayCycle::lastClosed();
        $floor = PayCycle::shift($lastClosed, -self::LOOKBACK);

        $paid = PayrollPayment::query()->live()
            ->whereIn('user_id', $sellers->pluck('id'))
            ->get(['user_id', 'cycle'])
            ->map(fn (PayrollPayment $payment): string => "{$payment->user_id}:{$payment->cycle}")
            ->flip();

        return $sellers->mapWithKeys(function (User $seller) use ($paid, $floor, $lastClosed): array {
            $profile = $seller->compensationProfile;

            if ($profile === null) {
                return [$seller->id => []];
            }

            // Cuenta desde el mes en que el vendedor quedo configurado: antes
            // de eso no habia nada que pagarle.
            $from = max($floor, $profile->created_at
                ->setTimezone(config('aroma.timezone'))
                ->format(PayCycle::FORMAT));

            $owed = array_filter(
                PayCycle::range($from, $lastClosed),
                fn (string $cycle): bool => ! $paid->has("{$seller->id}:{$cycle}"),
            );

            return [$seller->id => array_reverse(array_values($owed))];
        });
    }
}
```

- [ ] **Step 4: Corre la prueba para verificar que pasa**

Run: `php artisan test --filter=ArrearsTest`
Expected: PASS, 7 pruebas.

- [ ] **Step 5: Reemplaza `pendingCycles()` en el controlador**

En `app/Http/Controllers/PayrollController.php`:

Borra la constante `LOOKBACK` (línea 21) y el método privado `pendingCycles()` completo (líneas 127-172). Quita el import de `Illuminate\Support\Collection` si ya no queda ningún uso, y agrega `use App\Support\Arrears;`.

En `cycleOptions()`, cambia `self::LOOKBACK` por `Arrears::LOOKBACK`:

```php
$floor = PayCycle::shift($current, -Arrears::LOOKBACK);
```

El ancla se queda en `$current` a propósito: el selector muestra el mes en curso porque se puede mirar, mientras que `Arrears` cuenta desde el último cerrado porque un mes corriendo todavía no se debe. Es la misma profundidad, distinto punto de partida.

Reemplaza la prop `pendingCycles` al final de `index()`:

```php
'pendingCycles' => Arrears::forSellers($sellers)
    ->flatten()
    ->unique()
    ->sortDesc()
    ->values()
    ->all(),
```

- [ ] **Step 6: Corre las pruebas de la pantalla para verificar que nada se movió**

Run: `php artisan test --filter=PayrollScreenTest`
Expected: PASS, 11 pruebas. En particular `lists every closed cycle the seller still has unpaid` sigue esperando `['2026-07', '2026-05']`.

- [ ] **Step 7: Commit**

```bash
./vendor/bin/pint
git add app/Support/Arrears.php app/Http/Controllers/PayrollController.php tests/Feature/ArrearsTest.php
git commit -m "$(cat <<'EOF'
refactor: saca la mora de nomina del controlador a App\Support\Arrears

La pantalla de configurar el esquema necesita la misma pregunta que el aviso
de ciclos atrasados. Duplicarla era dejar que una de las dos se quedara vieja.

Co-Authored-By: Claude Opus 5 <noreply@anthropic.com>
EOF
)"
```

---

### Task 2: La fila de un ciclo pagado sale del pago

El corazón de la corrección.

**Files:**
- Modify: `app/Http/Controllers/PayrollController.php:51-79` (el `map` de `index()`)
- Test: `tests/Feature/PayrollScreenTest.php`

**Interfaces:**
- Consumes: `Arrears::forSellers()` de la Tarea 1. `App\Models\PayrollPayment::{compensation_type, sales_total, calculated_amount, paid_amount, breakdown, folio()}`, `App\Enums\CompensationType::{label(), tone()}`.
- Produces: las props de fila no cambian de nombre ni de forma — `scheme`, `scheme_tone`, `sales_total`, `calculated`, `breakdown`, `status`, `payment`. Solo cambia de dónde salen. `resources/js/Pages/Payroll/Index.jsx` no necesita tocarse en esta tarea.

- [ ] **Step 1: Escribe las pruebas que fallan**

Agrega al final de `tests/Feature/PayrollScreenTest.php`. Necesita un import nuevo arriba: `use App\Enums\CompensationType;`.

```php
it('keeps a paid cycle showing the amount it was paid with', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->fixed(1200000, null)->for($seller)->create();

    PayrollPayment::factory()->create([
        'user_id' => $seller->id,
        'cycle' => '2026-07',
        'compensation_type' => CompensationType::Fixed,
        'sales_total' => 7100000,
        'base_salary' => 1200000,
        'commission_total' => 0,
        'calculated_amount' => 1200000,
        'paid_amount' => 1200000,
        'breakdown' => [['concepto' => 'Salario base', 'detalle' => null, 'monto' => 1200000.0]],
    ]);

    // Le suben el sueldo en agosto. Julio ya se pago y el desprendible que
    // recibio dice 1.200.000: la tabla tiene que decir lo mismo.
    $seller->compensationProfile->update(['base_salary' => 1500000]);

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.calculated', money(1200000))
            ->has('rows.0.breakdown', 1));
});

it('keeps a paid cycle showing the scheme it was paid under', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->commission()->for($seller)->create();

    PayrollPayment::factory()->create([
        'user_id' => $seller->id,
        'cycle' => '2026-07',
        'compensation_type' => CompensationType::Commission,
    ]);

    // Lo pasan a salario fijo en agosto: julio se liquido por comision.
    $seller->compensationProfile->update(['type' => CompensationType::Fixed]);

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.scheme', 'Comisión')
            ->where('rows.0.scheme_tone', 'info'));
});

it('shows the calculated amount of a paid cycle, not what was handed over', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->fixed(1300000, null)->for($seller)->create();

    // Se le adelantaron 105.000 a mitad de mes y se descontaron al liquidar.
    PayrollPayment::factory()->create([
        'user_id' => $seller->id,
        'cycle' => '2026-07',
        'calculated_amount' => 1405000,
        'paid_amount' => 1300000,
        'note' => 'Adelanto entregado el 15 en efectivo.',
    ]);

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.calculated', money(1405000))
            ->where('rows.0.payment.paid_amount', money(1300000)));
});

it('takes the sales of a paid cycle from the payment', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->commission()->for($seller)->create();

    PayrollPayment::factory()->create([
        'user_id' => $seller->id,
        'cycle' => '2026-07',
        'sales_total' => 8900000,
    ]);

    // Una venta que aparece despues de liquidar no puede mover el ciclo ya
    // pagado: se cobrara en el siguiente.
    sellerSale($seller, 500000, '2026-07-20 15:00:00');

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page->where('rows.0.sales_total', money(8900000)));
});

it('goes back to recalculating once the payment is voided', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->fixed(1500000, null)->for($seller)->create();

    PayrollPayment::factory()->voided()->create([
        'user_id' => $seller->id,
        'cycle' => '2026-07',
        'calculated_amount' => 1200000,
    ]);

    // Anulado es como si no existiera: vuelve a valer el esquema vigente.
    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.status', 'pendiente')
            ->where('rows.0.calculated', money(1500000)));
});
```

> El caso «un ciclo cerrado **sin** pagar sigue calculándose con el esquema vigente» ya lo cubre la prueba existente `calculates each seller row with their scheme`, que espera `calculated = 1.650.000` sobre un perfil vivo. No la dupliques; tiene que seguir pasando.

- [ ] **Step 2: Corre las pruebas para verificar que fallan**

Run: `php artisan test --filter=PayrollScreenTest`
Expected: FAIL en las cuatro primeras nuevas. `keeps a paid cycle showing the amount it was paid with` falla con `1500000` donde espera `1200000` — ese es exactamente el defecto que se reportó. `goes back to recalculating once the payment is voided` ya pasa: es la guarda de que no rompimos la anulación.

- [ ] **Step 3: Parte la fila en dos según haya pago**

En `app/Http/Controllers/PayrollController.php`, reemplaza el `map` de `index()` (líneas 51-79) por:

```php
'rows' => $sellers->map(function (User $seller) use ($sales, $payments, $isOpen): array {
    $payment = $payments->get($seller->id);

    return [
        'id' => $seller->id,
        'name' => $seller->name,
        'branch' => $seller->branch?->name,
        'is_active' => $seller->is_active,
        ...($payment !== null
            ? $this->frozenRow($payment)
            : $this->openRow(
                $seller->compensationProfile,
                (float) ($sales->get($seller->id) ?? 0),
                $isOpen,
            )),
    ];
})->all(),
```

Y agrega los dos métodos privados debajo de `index()`:

```php
/**
 * Lo que dice el pago, no lo que diria el esquema de hoy.
 *
 * El esquema pudo cambiar tres veces desde que se liquido, y el
 * desprendible que ya circulo sigue diciendo lo de aquel dia. Recalcular
 * aqui es contradecirlo en pantalla: por eso Earnings ni se llama.
 *
 * @return array<string, mixed>
 */
private function frozenRow(PayrollPayment $payment): array
{
    return [
        'scheme' => $payment->compensation_type->label(),
        'scheme_tone' => $payment->compensation_type->tone(),
        'sales_total' => (float) $payment->sales_total,
        'calculated' => (float) $payment->calculated_amount,
        'breakdown' => $payment->breakdown,
        'status' => 'pagado',
        'payment' => [
            'id' => $payment->id,
            'folio' => $payment->folio(),
            'paid_amount' => (float) $payment->paid_amount,
        ],
    ];
}

/**
 * Lo que se le debe segun el esquema vigente.
 *
 * Sin pago no hay nada congelado, asi que el esquema de hoy es lo unico
 * que el sistema sabe del ciclo. Un pago anulado no llega hasta aqui
 * porque la consulta de index() ya lo filtro con live().
 *
 * @return array<string, mixed>
 */
private function openRow(?CompensationProfile $profile, float $salesTotal, bool $isOpen): array
{
    $earnings = $profile === null ? null : Earnings::for($profile, $salesTotal);

    return [
        'scheme' => $profile?->type->label(),
        'scheme_tone' => $profile?->type->tone(),
        'sales_total' => $salesTotal,
        'calculated' => $earnings['total'] ?? null,
        'breakdown' => $earnings['breakdown'] ?? null,
        'status' => match (true) {
            $profile === null => 'sin_configurar',
            $isOpen => 'en_curso',
            default => 'pendiente',
        },
        'payment' => null,
    ];
}
```

El `match` de estado ya no necesita preguntar por el pago: si hay pago no se llega a `openRow()`. Eso es la inversión de orden que pedía el spec — el pago manda, y ahora el código lo dice con su estructura en vez de con el orden de un `match`.

- [ ] **Step 4: Corre las pruebas para verificar que pasan**

Run: `php artisan test --filter=PayrollScreenTest`
Expected: PASS, 16 pruebas.

- [ ] **Step 5: Commit**

```bash
./vendor/bin/pint
git add app/Http/Controllers/PayrollController.php tests/Feature/PayrollScreenTest.php
git commit -m "$(cat <<'EOF'
fix: la nomina de un ciclo pagado se lee del pago, no se recalcula

La tabla calculaba siempre con el esquema vigente, asi que subirle el sueldo
a un vendedor en julio reescribia lo que decia abril y contradecia el
desprendible que ya habia recibido.

Co-Authored-By: Claude Opus 5 <noreply@anthropic.com>
EOF
)"
```

---

### Task 3: Avisar antes de un cambio que sí mueve plata

**Files:**
- Modify: `app/Http/Controllers/CompensationProfileController.php:20-48` (`edit()`)
- Modify: `resources/js/Pages/Payroll/Compensation.jsx`
- Test: `tests/Feature/CompensationProfileTest.php`

**Interfaces:**
- Consumes: `Arrears::forSeller(User): array<int, string>` de la Tarea 1, `PayCycle::label(string): string`.
- Produces: prop nueva `arrears` en `Payroll/Compensation`, de tipo `array<int, array{value: string, label: string}>`, ordenada del ciclo más reciente al más viejo y vacía cuando el vendedor está al día.

- [ ] **Step 1: Escribe las pruebas que fallan**

Agrega a `tests/Feature/CompensationProfileTest.php`. Necesita un import nuevo arriba: `use App\Models\PayrollPayment;`.

```php
it('warns about the cycles the seller still has unpaid', function () {
    $this->travelTo('2026-08-05 15:00:00');

    $profile = CompensationProfile::factory()->commission()->for($this->seller)->create();
    $profile->forceFill(['created_at' => '2026-06-01 12:00:00'])->save();

    $this->actingAs($this->admin)
        ->get(route('compensation.edit', $this->seller))
        ->assertInertia(fn ($page) => $page
            ->has('arrears', 2)
            ->where('arrears.0.value', '2026-07')
            ->where('arrears.0.label', 'Julio 2026')
            ->where('arrears.1.value', '2026-06'));
});

it('warns about nothing when the seller is up to date', function () {
    $this->travelTo('2026-08-05 15:00:00');

    $profile = CompensationProfile::factory()->commission()->for($this->seller)->create();
    $profile->forceFill(['created_at' => '2026-07-01 12:00:00'])->save();
    PayrollPayment::factory()->create(['user_id' => $this->seller->id, 'cycle' => '2026-07']);

    $this->actingAs($this->admin)
        ->get(route('compensation.edit', $this->seller))
        ->assertInertia(fn ($page) => $page->has('arrears', 0));
});
```

- [ ] **Step 2: Corre las pruebas para verificar que fallan**

Run: `php artisan test --filter=CompensationProfileTest`
Expected: FAIL — `Inertia property [arrears] does not exist`.

- [ ] **Step 3: Manda los ciclos en mora a la pantalla**

En `app/Http/Controllers/CompensationProfileController.php`, agrega los imports `use App\Support\Arrears;` y `use App\Support\PayCycle;`, y suma la prop dentro del `Inertia::render` de `edit()`, después de `'profile' => ...`:

```php
// Cambiar el esquema ahora reescribe lo que se le debe por estos meses:
// no se prohibe, pero tiene que estar a la vista antes de guardar.
'arrears' => collect(Arrears::forSeller($user))
    ->map(fn (string $cycle): array => ['value' => $cycle, 'label' => PayCycle::label($cycle)])
    ->all(),
```

- [ ] **Step 4: Corre las pruebas para verificar que pasan**

Run: `php artisan test --filter=CompensationProfileTest`
Expected: PASS, 14 pruebas.

- [ ] **Step 5: Muestra el aviso y la nota en la pantalla**

En `resources/js/Pages/Payroll/Compensation.jsx`:

Agrega `AlertTriangle` al import de `lucide-react` (línea 2):

```jsx
import { AlertTriangle, Loader2, Plus, Trash2 } from 'lucide-react';
```

Agrega el ayudante junto a las constantes de arriba, después de `EMPTY_TIER` (línea 15):

```jsx
// "mayo 2026 y junio 2026"; con tres o mas, "mayo 2026, junio 2026 y julio 2026".
const joinLabels = (labels) =>
    labels.length < 2 ? labels.join('') : `${labels.slice(0, -1).join(', ')} y ${labels.at(-1)}`;
```

Recibe la prop nueva en la firma del componente (línea 28):

```jsx
export default function Compensation({ seller, profile, arrears, typeOptions, tierTypeOptions, widgetGloballyOn }) {
```

Inserta el aviso entre `<PageHeader ... />` y `<Card className="rounded-lg">` (después de la línea 81). Mismo tratamiento visual que el aviso de ciclos atrasados de `Payroll/Index.jsx`:

```jsx
{arrears.length > 0 && (
    <div className="mb-4 flex items-start gap-3 rounded-lg border border-warning/40 bg-warning-soft p-4 text-sm text-warning">
        <AlertTriangle className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
        <p>
            <strong>
                {seller.name} tiene {arrears.length === 1 ? '1 ciclo' : `${arrears.length} ciclos`} sin liquidar
            </strong>
            : {joinLabels(arrears.map((month) => month.label.toLowerCase()))}. Si cambias el esquema
            ahora, {arrears.length === 1 ? 'ese mes se va' : 'esos meses se van'} a liquidar con el
            esquema nuevo.
        </p>
    </div>
)}
```

Y reemplaza el botón de guardar suelto (líneas 233-236) por el botón con su nota:

```jsx
<div className="space-y-3">
    <Button type="submit" disabled={processing}>
        {processing && <Loader2 className="size-4 animate-spin" />}
        Guardar esquema
    </Button>
    <p className="text-xs text-muted-foreground">
        Lo que guardes rige de aquí en adelante. Los meses ya pagados conservan el esquema con
        el que se liquidaron.
    </p>
</div>
```

- [ ] **Step 6: Verifica que compila**

Run: `npm run build`
Expected: build sin errores.

- [ ] **Step 7: Commit**

```bash
./vendor/bin/pint
git add app/Http/Controllers/CompensationProfileController.php resources/js/Pages/Payroll/Compensation.jsx tests/Feature/CompensationProfileTest.php
git commit -m "$(cat <<'EOF'
feat: avisa que cambiar el esquema mueve la plata de los meses sin liquidar

Un ciclo cerrado sin pagar se calcula con el esquema vigente. Cambiarlo antes
de liquidar los meses que se deben es legitimo, pero tiene que verse venir.

Co-Authored-By: Claude Opus 5 <noreply@anthropic.com>
EOF
)"
```

---

### Task 4: Volver al mes desde el que entraste

**Files:**
- Modify: `app/Http/Controllers/CompensationProfileController.php` (`edit()` y `update()`)
- Modify: `resources/js/Pages/Payroll/Index.jsx:149` (el `Link` de *Configurar*)
- Modify: `resources/js/Pages/Payroll/Compensation.jsx` (la firma y `submit()`)
- Test: `tests/Feature/CompensationProfileTest.php`

**Interfaces:**
- Consumes: la prop `arrears` y los cambios de la Tarea 3 en los mismos dos archivos.
- Produces: prop nueva `cycle` en `Payroll/Compensation`, de tipo `?string` con formato `'YYYY-MM'` (o `null` si se entró directo por URL).

- [ ] **Step 1: Escribe las pruebas que fallan**

Agrega a `tests/Feature/CompensationProfileTest.php`:

```php
it('carries the cycle you came from into the form', function () {
    $this->actingAs($this->admin)
        ->get(route('compensation.edit', ['user' => $this->seller, 'cycle' => '2026-04']))
        ->assertInertia(fn ($page) => $page->where('cycle', '2026-04'));
});

it('returns to the cycle you came from after saving', function () {
    $this->actingAs($this->admin)
        ->put(route('compensation.update', ['user' => $this->seller, 'cycle' => '2026-04']), [
            'type' => CompensationType::Commission->value,
            'commission_rate' => '5',
            'shows_widget' => true,
        ])->assertRedirect(route('payroll.index', ['cycle' => '2026-04']));
});

it('returns to the default cycle when it came from nowhere', function () {
    // Sin ciclo la URL no puede quedar con un "?cycle=" vacio colgando.
    $this->actingAs($this->admin)
        ->put(route('compensation.update', $this->seller), [
            'type' => CompensationType::Commission->value,
            'commission_rate' => '5',
            'shows_widget' => true,
        ])->assertRedirect(route('payroll.index'));
});
```

- [ ] **Step 2: Corre las pruebas para verificar que fallan**

Run: `php artisan test --filter=CompensationProfileTest`
Expected: FAIL — `Inertia property [cycle] does not exist` en la primera, y redirect a `/nomina` en vez de `/nomina?cycle=2026-04` en la segunda.

- [ ] **Step 3: Lee y devuelve el ciclo en el controlador**

En `app/Http/Controllers/CompensationProfileController.php`, agrega `use Illuminate\Http\Request;` e inyecta el request en `edit()`:

```php
public function edit(Request $request, User $user): Response
```

Suma la prop dentro del `Inertia::render`, junto a `arrears`:

```php
// El mes desde el que se entro, para poder volver a el al guardar.
'cycle' => $request->query('cycle'),
```

Y en `update()`, reemplaza el redirect:

```php
// Quien estaba revisando abril quiere seguir en abril, no aterrizar en el
// ciclo por defecto. Sin ciclo se omite el parametro: una URL con
// "?cycle=" vacio no la escribiria nadie a mano.
$cycle = $request->query('cycle');

return redirect()
    ->route('payroll.index', $cycle === null ? [] : ['cycle' => $cycle])
    ->with('success', 'Esquema de pago guardado.');
```

No hace falta validar el formato: `PayrollController::resolveCycle()` ya descarta cualquier cosa que no sea un `YYYY-MM` real y no futuro, y cae al último ciclo cerrado.

- [ ] **Step 4: Corre las pruebas para verificar que pasan**

Run: `php artisan test --filter=CompensationProfileTest`
Expected: PASS, 17 pruebas.

- [ ] **Step 5: Lleva el ciclo en el enlace y en el envío**

En `resources/js/Pages/Payroll/Index.jsx`, línea 149:

```jsx
<Link href={route('compensation.edit', { user: row.id, cycle: cycle.value })}>
```

En `resources/js/Pages/Payroll/Compensation.jsx`, agrega `cycle` a la firma:

```jsx
export default function Compensation({ seller, profile, arrears, cycle, typeOptions, tierTypeOptions, widgetGloballyOn }) {
```

Y en `submit()`, cambia solo la línea del `put` (deja el `transform()` como está):

```jsx
form.put(route('compensation.update', { user: seller.id, cycle }), { preserveScroll: true });
```

No hace falta condicionar por `cycle`: Ziggy arma la cadena de consulta con `skipNulls: true`, así que un `cycle` nulo no aparece en la URL.

- [ ] **Step 6: Verifica que compila**

Run: `npm run build`
Expected: build sin errores.

- [ ] **Step 7: Corre la suite completa**

Run: `php artisan test`
Expected: PASS, todas. Si ves la excepción de `tests/TestCase.php` sobre la base de datos, corre `php artisan config:clear` y repite.

- [ ] **Step 8: Commit**

```bash
./vendor/bin/pint
git add app/Http/Controllers/CompensationProfileController.php resources/js/Pages/Payroll/Index.jsx resources/js/Pages/Payroll/Compensation.jsx tests/Feature/CompensationProfileTest.php
git commit -m "$(cat <<'EOF'
feat: configurar el esquema te devuelve al mes desde el que entraste

Revisando abril, guardar el esquema te dejaba en el ciclo por defecto y
tocaba volver a buscar el mes a mano.

Co-Authored-By: Claude Opus 5 <noreply@anthropic.com>
EOF
)"
```

---

## Repaso a mano

Con el seeder de nómina sembrado (`php artisan db:seed --class=PayrollDemoSeeder`), entra como `admin@aroma.test` / `password`:

1. **El defecto original.** Ve a Nómina, elige abril, mira el *Calculado* de Andrés Molina ($1.500.000). Entra a *Configurar*, cámbiale el salario base a $1.900.000, guarda. Abril tiene que seguir diciendo $1.500.000 y coincidir con su desprendible. Julio, que está en curso, sí muestra el nuevo.
2. **El esquema congelado.** Cámbiale a Daniela Pérez el esquema de comisión a salario fijo. En los meses que ya tiene pagados, la insignia sigue diciendo «Comisión».
3. **El aviso de mora.** Entra a *Configurar* de Mateo Ríos, que debe mayo y junio. Arriba tiene que salir el aviso amarillo nombrando los dos meses.
4. **Sin mora, sin aviso.** Entra a *Configurar* de Camila Rojas, que está al día. No debe salir aviso.
5. **Volver al mes.** Parado en abril, entra a *Configurar* de cualquiera y guarda. Tienes que aterrizar de vuelta en abril.
6. **La anulación.** Anula el pago de junio de Daniela. Junio vuelve a *Pendiente* y su *Calculado* vuelve a moverse con el esquema vigente.
