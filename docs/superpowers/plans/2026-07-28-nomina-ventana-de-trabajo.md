# Ventana de trabajo en Nómina — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Que la nómina solo reclame los meses en que el vendedor realmente trabajó, y que el aviso de mora y la tabla nunca puedan contradecirse.

**Architecture:** Un `App\Support\WorkTrail` nuevo responde cuál fue el primer y el último ciclo con ventas o turnos de cada vendedor. `Arrears` lo usa para acotar la deuda por arriba y por abajo, y expone sus dos límites —`floor()` y `schemeFloor()`— para que el selector de meses y las insignias de la tabla los compartan en vez de recalcularlos. `PayrollController` deja de decidir el estado de la fila por su cuenta y lee la misma lista de deuda que ya alimenta el aviso amarillo.

**Tech Stack:** Laravel 13, Inertia 2, React 19 (JSX), Tailwind, shadcn/ui, Pest 4. PostgreSQL en la aplicación, SQLite en memoria en las pruebas.

**Spec:** `docs/superpowers/specs/2026-07-28-nomina-ventana-de-trabajo-design.md`

## Global Constraints

- El copy visible lleva tildes; los comentarios del código van en español **sin** tildes. Es la convención de todo el repositorio.
- Español de Colombia, tuteo, nunca voseo.
- Ninguna consulta por vendedor. Todo lo que se pregunte de un conjunto de vendedores se resuelve en consultas agregadas de cantidad fija.
- Nada de funciones de fecha de SQL. La aplicación corre sobre PostgreSQL y las pruebas sobre SQLite; las suyas no coinciden. Los ciclos se calculan en PHP con `PayCycle`.
- Un ciclo es `'YYYY-MM'` acotado en `America/Bogota` (`config('aroma.timezone')`) y almacenado en UTC. Comparar dos ciclos es comparar dos cadenas: están rellenadas con ceros y ordenan bien.
- Los casts `decimal:2` de Eloquent devuelven **cadenas**. Todo monto que salga hacia Inertia necesita un `(float)` explícito.
- `RegisterPayrollPayment` no gana validaciones nuevas. Se avisa, no se prohíbe.
- `vendor/bin/pint` tiene que pasar limpio antes de cada commit.
- En las rejillas, container queries; nunca `sm:`/`lg:` de viewport. El sidebar de 17rem hace que mientan. (Esta tarea no cambia rejillas, pero la regla rige igual.)

---

### Task 1: `App\Support\WorkTrail` y los ayudantes de prueba compartidos

**Files:**
- Create: `app/Support/WorkTrail.php`
- Create: `tests/Feature/WorkTrailTest.php`
- Modify: `tests/Pest.php` (agregar dos funciones al bloque de *Functions*, al final del archivo)
- Modify: `tests/Feature/PayrollScreenTest.php:18-34` (quitar la función local `sellerSale()`, que se muda a `tests/Pest.php`)

**Interfaces:**
- Consumes: `App\Support\PayCycle::FORMAT`, `App\Models\Sale` (columnas `user_id`, `created_at`), `App\Models\Shift` (columnas `user_id`, `opened_at`).
- Produces:
  - `WorkTrail::spans(Illuminate\Support\Collection $sellers): Illuminate\Support\Collection` — indexado por id de vendedor, con valores `array{first: string, last: string}` de ciclos `'YYYY-MM'`. Los vendedores sin rastro **no aparecen en el resultado**.
  - `WorkTrail::firstCycle(): ?string` — el ciclo del rastro más antiguo del sistema entero, sin filtrar por vendedor. `null` si no hay ni una venta ni un turno.
  - Funciones globales de prueba `sellerSale(User $seller, float $subtotal, string $createdAt): void` y `workedIn(User $seller, string $cycle): void`.

- [ ] **Step 1: Mudar `sellerSale()` a `tests/Pest.php` y agregar `workedIn()`**

Agrega esto al final de `tests/Pest.php`, después de `money()`. Necesita tres `use` nuevos al principio del archivo: `App\Models\Sale`, `App\Models\Shift` y `App\Models\User`.

```php
/**
 * Una venta del vendedor en la fecha dada.
 *
 * Fija el turno al mismo vendedor a proposito: SaleFactory crea un
 * Shift::factory() propio y UserFactory nace con rol Vendedor, asi que
 * dejarlo por defecto sembraria un vendedor fantasma que despues aparece
 * en la nomina y corre las filas de sitio.
 *
 * El turno nace cerrado porque shifts tiene un indice unico parcial que
 * admite un solo turno abierto por vendedor, y una prueba que siembre dos
 * ventas de la misma persona reventaria contra el.
 */
function sellerSale(User $seller, float $subtotal, string $createdAt): void
{
    Sale::factory()->create([
        'user_id' => $seller->id,
        'shift_id' => Shift::factory()->closed()->for($seller),
        'subtotal' => $subtotal,
        'created_at' => $createdAt,
    ]);
}

/**
 * Rastro de trabajo del vendedor en el ciclo dado, sin importar el monto.
 *
 * Desde que la nomina solo reclama meses con rastro, casi toda prueba que
 * espere una deuda necesita sembrar uno, y el monto rara vez importa. La
 * fecha cae a mitad de mes para que ningun huso la corra de ciclo.
 */
function workedIn(User $seller, string $cycle): void
{
    sellerSale($seller, 100000, "{$cycle}-15 15:00:00");
}
```

Y borra el bloque de `tests/Feature/PayrollScreenTest.php:18-34` —el docblock y la función `sellerSale()`— porque quedaría declarada dos veces y PHP aborta con *Cannot redeclare*. Borra también sus dos `use App\Models\Sale;` y `use App\Models\Shift;`: eran de esa función y ahora no los usa nadie más en el archivo, así que Pint los quitaría de todos modos. La Tarea 4 vuelve a agregar el de `Shift` cuando lo necesite.

- [ ] **Step 2: Correr la suite para confirmar que la mudanza no rompió nada**

Run: `vendor/bin/pest`
Expected: PASS, el mismo total que antes de empezar.

- [ ] **Step 3: Escribir las pruebas que fallan**

Crea `tests/Feature/WorkTrailTest.php`:

```php
<?php

use App\Models\Sale;
use App\Models\Shift;
use App\Models\User;
use App\Support\WorkTrail;

beforeEach(function (): void {
    $this->travelTo('2026-08-05 15:00:00');
});

it('spans from the first sale to the last', function () {
    $seller = User::factory()->create();
    workedIn($seller, '2026-03');
    workedIn($seller, '2026-06');

    expect(WorkTrail::spans(collect([$seller]))->get($seller->id))
        ->toBe(['first' => '2026-03', 'last' => '2026-06']);
});

it('counts a shift with no sales as work', function () {
    $seller = User::factory()->create();
    Shift::factory()->closed()->for($seller)->create(['opened_at' => '2026-04-10 15:00:00']);

    expect(WorkTrail::spans(collect([$seller]))->get($seller->id))
        ->toBe(['first' => '2026-04', 'last' => '2026-04']);
});

it('takes the outer edges of sales and shifts together', function () {
    $seller = User::factory()->create();
    Shift::factory()->closed()->for($seller)->create(['opened_at' => '2026-02-10 15:00:00']);
    workedIn($seller, '2026-05');
    Shift::factory()->closed()->for($seller)->create(['opened_at' => '2026-07-10 15:00:00']);

    expect(WorkTrail::spans(collect([$seller]))->get($seller->id))
        ->toBe(['first' => '2026-02', 'last' => '2026-07']);
});

it('leaves out a seller who never worked', function () {
    $seller = User::factory()->create();

    expect(WorkTrail::spans(collect([$seller]))->has($seller->id))->toBeFalse();
});

it('keeps each seller trail separate', function () {
    $ana = User::factory()->create();
    $beto = User::factory()->create();
    workedIn($ana, '2026-03');
    workedIn($beto, '2026-06');

    $spans = WorkTrail::spans(collect([$ana, $beto]));

    expect($spans->get($ana->id))->toBe(['first' => '2026-03', 'last' => '2026-03'])
        ->and($spans->get($beto->id))->toBe(['first' => '2026-06', 'last' => '2026-06']);
});

it('reads the edges in Bogota time, not UTC', function () {
    // Las 11:50 p.m. del 31 de julio en Bogota se guardan como 2026-08-01
    // 04:50 UTC. Ese rastro es de julio, no de agosto.
    $seller = User::factory()->create();
    workedIn($seller, '2026-06');
    Sale::factory()->create([
        'user_id' => $seller->id,
        'shift_id' => Shift::factory()->closed()->for($seller),
        'created_at' => '2026-08-01 04:50:00',
    ]);

    expect(WorkTrail::spans(collect([$seller]))->get($seller->id))
        ->toBe(['first' => '2026-06', 'last' => '2026-07']);
});

it('finds the first cycle the business has any trail in', function () {
    $ana = User::factory()->create();
    $beto = User::factory()->create();
    workedIn($ana, '2026-05');
    Shift::factory()->for($beto)->create(['opened_at' => '2026-01-10 15:00:00']);

    expect(WorkTrail::firstCycle())->toBe('2026-01');
});

it('has no first cycle when nothing was ever recorded', function () {
    expect(WorkTrail::firstCycle())->toBeNull();
});
```

- [ ] **Step 4: Correr las pruebas y ver que fallan**

Run: `vendor/bin/pest tests/Feature/WorkTrailTest.php`
Expected: FAIL con `Class "App\Support\WorkTrail" not found`.

- [ ] **Step 5: Escribir `WorkTrail`**

Crea `app/Support/WorkTrail.php`:

```php
<?php

namespace App\Support;

use App\Models\Sale;
use App\Models\Shift;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * El rastro de trabajo de cada vendedor: el primer y el ultimo ciclo en que
 * vendio o abrio un turno.
 *
 * Un turno sin ventas cuenta igual, porque abrir la caja es trabajar.
 *
 * Vive aparte porque lo preguntan dos cosas con alcances distintos: la mora,
 * por vendedor, para saber desde y hasta cuando reclamarle; y el selector de
 * meses de la nomina, global, para no ofrecer meses anteriores al negocio.
 */
class WorkTrail
{
    /**
     * Indexado por id de vendedor. Quien no dejo rastro no aparece: no tiene
     * ventana, y no aparecer es la respuesta.
     *
     * Dos consultas agregadas, una por tabla, sin importar cuantos vendedores
     * lleguen.
     *
     * @param  Collection<int, User>  $sellers
     * @return Collection<int, array{first: string, last: string}>
     */
    public static function spans(Collection $sellers): Collection
    {
        $ids = $sellers->pluck('id');
        $trail = collect();

        foreach ([[Sale::query(), 'created_at'], [Shift::query(), 'opened_at']] as [$query, $column]) {
            $edges = $query
                ->selectRaw("user_id, MIN({$column}) as first_at, MAX({$column}) as last_at")
                ->whereIn('user_id', $ids)
                ->groupBy('user_id')
                ->get();

            foreach ($edges as $edge) {
                $first = self::cycleOf($edge->first_at);
                $last = self::cycleOf($edge->last_at);
                $known = $trail->get($edge->user_id);

                $trail[$edge->user_id] = $known === null
                    ? ['first' => $first, 'last' => $last]
                    : ['first' => min($known['first'], $first), 'last' => max($known['last'], $last)];
            }
        }

        return $trail;
    }

    /**
     * El ciclo del rastro mas antiguo del negocio entero, o null si no hay ni
     * una venta ni un turno.
     *
     * No filtra por vendedor a proposito: de aqui sale el piso del selector de
     * meses, que es una sola lista para todos.
     */
    public static function firstCycle(): ?string
    {
        return collect([Sale::query()->min('created_at'), Shift::query()->min('opened_at')])
            ->filter()
            ->map(fn (string $at): string => self::cycleOf($at))
            ->min();
    }

    /**
     * El ciclo al que pertenece un instante guardado.
     *
     * La conversion de huso se hace aqui y no en SQL: la aplicacion corre
     * sobre PostgreSQL y las pruebas sobre SQLite, y sus funciones de fecha no
     * coinciden. Son dos valores por vendedor y por tabla; convertirlos en PHP
     * no cuesta nada.
     */
    private static function cycleOf(string $at): string
    {
        return CarbonImmutable::parse($at, 'UTC')
            ->setTimezone(config('aroma.timezone'))
            ->format(PayCycle::FORMAT);
    }
}
```

- [ ] **Step 6: Correr las pruebas y ver que pasan**

Run: `vendor/bin/pest tests/Feature/WorkTrailTest.php`
Expected: PASS, 8 pruebas.

- [ ] **Step 7: Correr la suite entera y Pint**

Run: `vendor/bin/pest && vendor/bin/pint`
Expected: PASS. `WorkTrail` todavía no lo usa nadie, así que ninguna prueba existente puede cambiar de resultado.

- [ ] **Step 8: Commit**

```bash
git add app/Support/WorkTrail.php tests/Feature/WorkTrailTest.php tests/Pest.php tests/Feature/PayrollScreenTest.php
git commit -m "feat: WorkTrail responde desde y hasta cuando trabajo cada vendedor

Co-Authored-By: Claude Opus 5 <noreply@anthropic.com>"
```

---

### Task 2: La ventana de trabajo en `Arrears`

**Files:**
- Modify: `app/Support/Arrears.php` (el archivo entero)
- Modify: `tests/Feature/ArrearsTest.php`
- Modify: `tests/Feature/CompensationProfileTest.php:173-199`
- Modify: `tests/Feature/PayrollScreenTest.php` (la prueba `lists every closed cycle the seller still has unpaid`)

**Interfaces:**
- Consumes: `WorkTrail::spans(Collection $sellers): Collection` con valores `array{first: string, last: string}`; la función global de prueba `workedIn(User $seller, string $cycle): void`.
- Produces:
  - `Arrears::floor(): string` — el ciclo más viejo que la nómina puede reclamar. Lo usa `PayrollController::cycleOptions()` en la Tarea 4.
  - `Arrears::schemeFloor(CompensationProfile $profile): string` — desde qué ciclo rige un esquema. Lo usa `PayrollController::openRow()` en la Tarea 3.
  - `Arrears::forSeller()` y `Arrears::forSellers()` conservan sus firmas y sus formas de retorno.
  - `LOOKBACK` **sigue siendo `public`**. `PayrollController::cycleOptions()` todavía la lee, y ese último uso de afuera se reemplaza en la Tarea 4; volverla privada aquí es un error fatal de PHP que tumba dieciséis pruebas. La Tarea 4 la vuelve `private` cuando el cambio ya sea correcto.

- [ ] **Step 1: Escribir las pruebas que fallan**

Reemplaza el ayudante de `tests/Feature/ArrearsTest.php:15-28` por este, que además siembra rastro:

```php
/**
 * Un vendedor con esquema escrito en el ciclo indicado y rastro de trabajo
 * desde $trailFrom —o desde ese mismo ciclo— hasta julio, el ultimo cerrado.
 *
 * El rastro pesa tanto como la fecha del perfil: Arrears solo reclama meses
 * en que el vendedor vendio o abrio caja.
 */
function sellerConfiguredSince(string $cycle, ?string $trailFrom = null): User
{
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    $profile = CompensationProfile::factory()->commission()->for($seller)->create();
    $profile->forceFill(['created_at' => "{$cycle}-01 12:00:00"])->save();

    workedIn($seller, $trailFrom ?? $cycle);
    workedIn($seller, '2026-07');

    return $seller;
}
```

Reemplaza la prueba `it('ignores cycles from before the scheme existed', ...)` de `tests/Feature/ArrearsTest.php:37-41` por esta, que ahora sí aísla el piso del esquema:

```php
it('reaches one cycle back from the day the scheme was written, and no further', function () {
    // Rastro desde marzo, esquema escrito el 1 de agosto: se le debe julio
    // —el mes que tenias en la mano al configurarlo— y nada anterior.
    $seller = sellerConfiguredSince('2026-08', '2026-03');

    expect(Arrears::forSeller($seller))->toBe(['2026-07']);
});
```

Y agrega estas cinco al final del archivo:

```php
it('ignores cycles from before the seller ever worked', function () {
    // Configurado desde enero, pero su primera venta fue en junio.
    $seller = sellerConfiguredSince('2026-01', '2026-06');

    expect(Arrears::forSeller($seller))->toBe(['2026-07', '2026-06']);
});

it('still owes a month with no work inside the window', function () {
    // Junio de vacaciones: cero ventas, cero turnos, y el sueldo se paga.
    $seller = sellerConfiguredSince('2026-04');

    expect(Arrears::forSeller($seller))->toBe(['2026-07', '2026-06', '2026-05', '2026-04']);
});

it('stops an inactive seller at their last month of work', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor, 'is_active' => false]);
    $profile = CompensationProfile::factory()->commission()->for($seller)->create();
    $profile->forceFill(['created_at' => '2026-04-01 12:00:00'])->save();

    workedIn($seller, '2026-04');
    workedIn($seller, '2026-05');

    // Se fue en mayo: junio y julio ya no son suyos.
    expect(Arrears::forSeller($seller))->toBe(['2026-05', '2026-04']);
});

it('keeps owing an active seller past their last month of work', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    $profile = CompensationProfile::factory()->commission()->for($seller)->create();
    $profile->forceFill(['created_at' => '2026-04-01 12:00:00'])->save();

    workedIn($seller, '2026-04');
    workedIn($seller, '2026-05');

    // Sigue contratado: junio y julio de incapacidad se le deben igual.
    expect(Arrears::forSeller($seller))->toBe(['2026-07', '2026-06', '2026-05', '2026-04']);
});

it('owes nothing to a seller who never worked', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->commission()->for($seller)->create();

    expect(Arrears::forSeller($seller))->toBe([]);
});
```

- [ ] **Step 2: Correr las pruebas y ver cuáles fallan**

Run: `vendor/bin/pest tests/Feature/ArrearsTest.php`
Expected: FAIL. Fallan las cinco nuevas y `reaches one cycle back…`, porque `Arrears` todavía no conoce ni el rastro ni el techo. Las viejas ya deberían pasar: el ayudante nuevo les sembró rastro y la lógica vieja lo ignora.

- [ ] **Step 3: Escribir la ventana en `Arrears`**

Reemplaza `app/Support/Arrears.php` completo:

```php
<?php

namespace App\Support;

use App\Models\CompensationProfile;
use App\Models\PayrollPayment;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Que ciclos cerrados le quedan sin liquidar a un vendedor.
 *
 * Vive aparte del controlador porque lo preguntan dos pantallas: la nomina,
 * para el aviso de ciclos atrasados y para el estado de cada fila, y la de
 * configurar el esquema, para advertir que cambiarlo ahora mueve la plata de
 * esos meses.
 *
 * La deuda de un vendedor vive dentro de una ventana. Por abajo, el mas alto
 * de tres pisos; por arriba, el ultimo ciclo cerrado, salvo que el vendedor ya
 * no trabaje aqui. Fuera de esa ventana no se le reclama nada.
 */
class Arrears
{
    /**
     * Hasta doce ciclos atras: mas alla no hay nomina que cobrar.
     *
     * Sigue publica solo hasta que PayrollController::cycleOptions() deje de
     * leerla, en la Tarea 4. Ahi pasa a privada.
     */
    public const LOOKBACK = 11;

    /**
     * El ciclo mas viejo que la nomina puede reclamarle a nadie.
     *
     * Publico porque el selector de meses tiene que llegar por lo menos hasta
     * aqui: si ofreciera menos, el aviso de mora podria nombrar un mes que la
     * pantalla no sabe abrir. Se comparte el piso ya calculado y no la
     * constante suelta, que es como los dos se separaron la vez pasada.
     */
    public static function floor(): string
    {
        return PayCycle::shift(PayCycle::lastClosed(), -self::LOOKBACK);
    }

    /**
     * Desde que ciclo rige un esquema.
     *
     * created_at dice cuando se escribio el esquema, no desde cuando rige, y
     * uno configura a alguien justamente para liquidarle el mes que tiene en
     * la mano. Por eso el piso es el ultimo ciclo cerrado de aquel momento y
     * no el mes en que se guardo.
     */
    public static function schemeFloor(CompensationProfile $profile): string
    {
        return PayCycle::shift(
            $profile->created_at->setTimezone(config('aroma.timezone'))->format(PayCycle::FORMAT),
            -1,
        );
    }

    /** @return array<int, string> */
    public static function forSeller(User $seller): array
    {
        return self::forSellers(collect([$seller]))->get($seller->id, []);
    }

    /**
     * Indexado por id de vendedor. Resuelve los pagos en una consulta y los
     * rastros en dos; el perfil sale de la relacion, asi que conviene llegar
     * con with('compensationProfile') ya cargado.
     *
     * @param  Collection<int, User>  $sellers
     * @return Collection<int, array<int, string>>
     */
    public static function forSellers(Collection $sellers): Collection
    {
        $lastClosed = PayCycle::lastClosed();
        $floor = self::floor();

        $paid = PayrollPayment::query()->live()
            ->whereIn('user_id', $sellers->pluck('id'))
            ->get(['user_id', 'cycle'])
            ->map(fn (PayrollPayment $payment): string => "{$payment->user_id}:{$payment->cycle}")
            ->flip();

        $trails = WorkTrail::spans($sellers);

        return $sellers->mapWithKeys(function (User $seller) use ($paid, $trails, $floor, $lastClosed): array {
            $profile = $seller->compensationProfile;
            $trail = $trails->get($seller->id);

            // Sin esquema no hay con que liquidarlo, y sin rastro no trabajo
            // aqui. Cualquiera de las dos cosas basta para no deberle nada.
            if ($profile === null || $trail === null) {
                return [$seller->id => []];
            }

            $from = max($floor, self::schemeFloor($profile), $trail['first']);

            // Al que sigue trabajando no se le baja el techo: unas vacaciones
            // no lo sacan de la nomina. Al que ya no esta, la mora se le
            // detiene en su ultimo mes trabajado. is_active no tiene fecha,
            // asi que dice si el vendedor se fue y el rastro dice cuando.
            $to = $seller->is_active ? $lastClosed : min($lastClosed, $trail['last']);

            // range() devuelve vacio cuando los extremos vienen al reves, que
            // es justo lo que pasa si el piso supera al techo.
            $owed = array_filter(
                PayCycle::range($from, $to),
                fn (string $cycle): bool => ! $paid->has("{$seller->id}:{$cycle}"),
            );

            return [$seller->id => array_reverse(array_values($owed))];
        });
    }
}
```

- [ ] **Step 4: Correr las pruebas y ver que pasan**

Run: `vendor/bin/pest tests/Feature/ArrearsTest.php`
Expected: PASS, 12 pruebas.

- [ ] **Step 5: Correr la suite entera y ver qué más se movió**

Run: `vendor/bin/pest`
Expected: FAIL en dos pruebas conocidas, las dos por la misma razón —siembran un vendedor con esquema y sin una sola venta ni turno, y ahora eso significa que no se le debe nada:

- `PayrollScreenTest › lists every closed cycle the seller still has unpaid`
- `CompensationProfileTest › warns about the cycles the seller still has unpaid`

Las de `PayrollScreenTest` que miran `rows.0.status` **no** deberían fallar todavía: la fila aún no consulta a `Arrears`, eso llega en la Tarea 3. Si falla alguna otra, para y repórtalo antes de seguir: el plan no la esperaba.

- [ ] **Step 6: Sembrarles rastro a las pruebas que fallan**

En `tests/Feature/PayrollScreenTest.php`, dentro de `it('lists every closed cycle the seller still has unpaid', ...)`, después del `forceFill` del perfil:

```php
    workedIn($seller, '2026-05');
    workedIn($seller, '2026-07');
```

En `tests/Feature/CompensationProfileTest.php`, dentro de `it('warns about the cycles the seller still has unpaid', ...)`, después del `forceFill`:

```php
    workedIn($this->seller, '2026-06');
    workedIn($this->seller, '2026-07');
```

Y en `it('warns about nothing when the seller is up to date', ...)`, después del `forceFill` y antes del `PayrollPayment::factory()`:

```php
    workedIn($this->seller, '2026-07');
```

Esta última hoy pasa igual, pero pasaría por no tener rastro y no por estar al día. Con rastro, el cero vuelve a significar lo que la prueba dice.

- [ ] **Step 7: Correr la suite entera y Pint**

Run: `vendor/bin/pest && vendor/bin/pint`
Expected: PASS, todo verde.

- [ ] **Step 8: Commit**

```bash
git add app/Support/Arrears.php tests/Feature/ArrearsTest.php tests/Feature/PayrollScreenTest.php tests/Feature/CompensationProfileTest.php
git commit -m "fix: la mora solo cubre los meses en que el vendedor trabajo

Co-Authored-By: Claude Opus 5 <noreply@anthropic.com>"
```

---

### Task 3: La fila lee la misma lista que el aviso

**Files:**
- Modify: `app/Http/Controllers/PayrollController.php:51-76` (el `map` de filas y `pendingCycles`), `:87-102` (`frozenRow`), `:104-130` (`openRow`)
- Modify: `tests/Feature/PayrollScreenTest.php`

**Interfaces:**
- Consumes: `Arrears::forSellers(Collection $sellers): Collection` indexada por id con listas de ciclos; `Arrears::schemeFloor(CompensationProfile $profile): string`.
- Produces: cada fila de la prop `rows` gana `can_pay: bool`, y `status` gana dos valores nuevos, `'sin_esquema'` y `'sin_actividad'`. La Tarea 5 los consume desde el JSX.

- [ ] **Step 1: Escribir las pruebas que fallan**

Agrega al final de `tests/Feature/PayrollScreenTest.php`:

```php
it('shows a month from before the scheme as out of its reach', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->commission()->for($seller)->create();

    // Vendio en marzo, pero el esquema se escribio hoy, 5 de agosto: marzo
    // nunca estuvo cubierto.
    sellerSale($seller, 900000, '2026-03-15 15:00:00');

    $this->actingAs($this->admin)->get(route('payroll.index', ['cycle' => '2026-03']))
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.status', 'sin_esquema')
            ->where('rows.0.sales_total', money(900000))
            ->where('rows.0.can_pay', true));
});

it('shows a month with no work as without activity', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor, 'is_active' => false]);
    $profile = CompensationProfile::factory()->commission()->for($seller)->create();
    $profile->forceFill(['created_at' => '2026-05-01 12:00:00'])->save();

    // Se fue en mayo: julio ya no es suyo. Pero el boton sigue ahi, porque se
    // avisa y no se prohibe.
    workedIn($seller, '2026-05');

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.status', 'sin_actividad')
            ->where('rows.0.can_pay', true));
});

it('offers no payment on a cycle already paid', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->commission()->for($seller)->create();
    PayrollPayment::factory()->create(['user_id' => $seller->id, 'cycle' => '2026-07']);

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page->where('rows.0.can_pay', false));
});

it('offers no payment on a month still in progress', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    CompensationProfile::factory()->commission()->for($seller)->create();
    workedIn($seller, '2026-07');

    $this->actingAs($this->admin)->get(route('payroll.index', ['cycle' => '2026-08']))
        ->assertInertia(fn ($page) => $page->where('rows.0.can_pay', false));
});
```

Siembra rastro en las dos pruebas que van a romperse en cuanto la fila consulte a `Arrears`. En `it('treats a voided payment as still pending', ...)` y en `it('goes back to recalculating once the payment is voided', ...)`, justo después de crear el perfil:

```php
    workedIn($seller, '2026-07');
```

Y reemplaza `it('keeps an inactive seller on the payroll', ...)` de `tests/Feature/PayrollScreenTest.php:124-131` entera. Hoy solo mira el conteo de filas, así que el techo por inactividad la dejaría en cero sin que ella lo notara. Con rastro pasa a probar de verdad lo que su nombre promete:

```php
it('keeps an inactive seller on the payroll for the month they worked', function () {
    // A alguien que desactivaste el 20 le sigues debiendo el mes.
    $seller = User::factory()->create(['role' => Role::Vendedor, 'is_active' => false]);
    CompensationProfile::factory()->commission()->for($seller)->create();
    workedIn($seller, '2026-07');

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page
            ->has('rows', 1)
            ->where('rows.0.is_active', false)
            ->where('rows.0.status', 'pendiente'));
});
```

- [ ] **Step 2: Correr las pruebas y ver que fallan**

Run: `vendor/bin/pest tests/Feature/PayrollScreenTest.php`
Expected: FAIL. Las cuatro que miran `can_pay` fallan porque la prop no existe; `shows a month from before the scheme…` y `shows a month with no work…` fallan porque hoy el estado sale `'pendiente'`.

- [ ] **Step 3: Calcular la mora una sola vez y pasársela a la fila**

En `app/Http/Controllers/PayrollController.php`, después del `$payments = …->keyBy('user_id');` de la línea 42, agrega:

```php
        // Una sola lista de deuda para las dos mitades de la pantalla: el
        // aviso de arriba y el estado de cada fila. Que salgan de la misma
        // fuente es lo que les impide contradecirse.
        $owed = Arrears::forSellers($sellers);
```

Reemplaza el `map` de `rows` y el `pendingCycles` del `Inertia::render()`:

```php
            'rows' => $sellers->map(function (User $seller) use ($sales, $payments, $owed, $cycle, $isOpen): array {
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
                            $cycle,
                            $isOpen,
                            in_array($cycle, $owed->get($seller->id, []), true),
                        )),
                ];
            })->all(),
            'pendingCycles' => $owed
                ->flatten()
                ->unique()
                ->sortDesc()
                ->values()
                ->map(fn (string $cycle): array => ['value' => $cycle, 'label' => PayCycle::label($cycle)])
                ->all(),
```

- [ ] **Step 4: Agregar `can_pay` a la fila congelada**

En `frozenRow()`, junto a `'status' => 'pagado',`:

```php
            'can_pay' => false,
```

- [ ] **Step 5: Reescribir `openRow()`**

Reemplaza el método entero, docblock incluido:

```php
    /**
     * Lo que se le debe segun el esquema vigente.
     *
     * Sin pago no hay nada congelado, asi que el esquema de hoy es lo unico
     * que el sistema sabe del ciclo. Un pago anulado no llega hasta aqui
     * porque la consulta de index() ya lo filtro con live().
     *
     * El estado no lo decide esta funcion: lo decide $isOwed, que sale de la
     * misma lista que alimenta el aviso de ciclos atrasados. Cuando el ciclo
     * queda fuera de esa lista hay que decir por que, y una sola etiqueta
     * mentiria: "Sin actividad" con ochocientos mil pesos en la columna de
     * ventas es falso. Por eso el mes anterior al esquema se separa, y va
     * primero: cuando las dos razones coinciden, esa es la que el empleador
     * puede corregir.
     *
     * @return array<string, mixed>
     */
    private function openRow(
        ?CompensationProfile $profile,
        float $salesTotal,
        string $cycle,
        bool $isOpen,
        bool $isOwed,
    ): array {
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
                $isOwed => 'pendiente',
                $cycle < Arrears::schemeFloor($profile) => 'sin_esquema',
                default => 'sin_actividad',
            },
            // Se avisa, no se prohibe: el estado dice que piensa el sistema
            // del mes, y esto dice que se puede hacer. Un mes fuera de la
            // ventana se puede liquidar igual, que es como se pagan unas
            // vacaciones o una incapacidad.
            'can_pay' => $profile !== null && ! $isOpen,
            'payment' => null,
        ];
    }
```

- [ ] **Step 6: Correr las pruebas y ver que pasan**

Run: `vendor/bin/pest tests/Feature/PayrollScreenTest.php`
Expected: PASS.

- [ ] **Step 7: Correr la suite entera y Pint**

Run: `vendor/bin/pest && vendor/bin/pint`
Expected: PASS, todo verde.

- [ ] **Step 8: Commit**

```bash
git add app/Http/Controllers/PayrollController.php tests/Feature/PayrollScreenTest.php
git commit -m "fix: la fila de nomina y el aviso de mora leen la misma lista

Co-Authored-By: Claude Opus 5 <noreply@anthropic.com>"
```

---

### Task 4: El selector alcanza todo lo que la mora nombra

**Files:**
- Modify: `app/Http/Controllers/PayrollController.php:147-173` (`cycleOptions()`) y los `use` del archivo
- Modify: `tests/Feature/PayrollScreenTest.php`

**Interfaces:**
- Consumes: `Arrears::floor(): string` y `WorkTrail::firstCycle(): ?string`.
- Produces: la prop `cycleOptions` pasa de doce entradas a trece —los doce ciclos cerrados que la mora alcanza más el mes en curso— cuando hay rastro suficiente.

- [ ] **Step 1: Escribir las pruebas que fallan**

Agrega al final de `tests/Feature/PayrollScreenTest.php`:

```php
it('offers every cycle the arrears warning can name', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    $profile = CompensationProfile::factory()->commission()->for($seller)->create();
    $profile->forceFill(['created_at' => '2024-01-01 12:00:00'])->save();

    // Rastro desde mucho antes del piso de doce meses: la mora llega hasta
    // agosto de 2025 y el selector tiene que llegar igual de lejos.
    workedIn($seller, '2024-06');
    workedIn($seller, '2026-07');

    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page
            ->has('pendingCycles', 12)
            ->where('pendingCycles.11.value', '2025-08')
            ->has('cycleOptions', 13)
            ->where('cycleOptions.0.value', '2026-08')
            ->where('cycleOptions.12.value', '2025-08'));
});

it('reaches a month that only ever had shifts', function () {
    $seller = User::factory()->create(['role' => Role::Vendedor]);
    Shift::factory()->closed()->for($seller)->create(['opened_at' => '2026-02-10 15:00:00']);

    // Febrero no tuvo ni una venta, pero alguien abrio la caja: es un mes
    // trabajado y la pantalla tiene que poder abrirlo.
    $this->actingAs($this->admin)->get(route('payroll.index'))
        ->assertInertia(fn ($page) => $page
            ->has('cycleOptions', 7)
            ->where('cycleOptions.6.value', '2026-02'));
});
```

- [ ] **Step 2: Correr las pruebas y ver que fallan**

Run: `vendor/bin/pest tests/Feature/PayrollScreenTest.php`
Expected: FAIL. `offers every cycle…` falla porque hoy el selector arranca en `2025-09` y trae doce entradas; `reaches a month that only ever had shifts` falla porque el piso sale de la primera venta, y no hay ninguna, así que el selector vuelve a arrancar en `2025-09` con doce.

- [ ] **Step 3: Reescribir `cycleOptions()`**

Reemplaza el método entero, docblock incluido:

```php
    /**
     * Los ciclos que la pantalla puede abrir, del mas nuevo al mas viejo: los
     * doce cerrados que la mora alcanza, mas el mes en curso.
     *
     * El piso lo pone Arrears y no una constante propia. Las dos
     * profundidades tienen que ser la misma o el aviso de mora termina
     * nombrando un mes que el selector no ofrece, que es exactamente lo que
     * pasaba cuando cada uno contaba desde su propia ancla.
     *
     * Y no baja del primer mes con rastro de trabajo: antes de eso el negocio
     * no habia vendido ni abierto caja.
     *
     * @return array<int, array{value: string, label: string}>
     */
    private function cycleOptions(): array
    {
        $current = PayCycle::current();
        $floor = Arrears::floor();
        $first = WorkTrail::firstCycle();

        if ($first !== null) {
            $floor = max($floor, $first);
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
```

Arriba del archivo agrega `use App\Support\WorkTrail;` y borra `use Carbon\CarbonImmutable;`, que queda sin usar. Deja `use App\Models\Sale;`: `subtotalsByUser()` lo sigue necesitando.

Y ahora sí, en `app/Support/Arrears.php`, vuelve `LOOKBACK` privada y quítale del docblock la nota sobre `cycleOptions()`:

```php
    /** Hasta doce ciclos atras: mas alla no hay nomina que cobrar. */
    private const LOOKBACK = 11;
```

Esta línea que acabas de reemplazar era su último lector de afuera. Antes de cambiarla, confirma con `grep -rn "LOOKBACK" app/` que solo queda la propia `Arrears`.

Y en `tests/Feature/PayrollScreenTest.php` vuelve a agregar `use App\Models\Shift;`, que la Tarea 1 quitó y la prueba de los turnos necesita.

- [ ] **Step 4: Correr las pruebas y ver que pasan**

Run: `vendor/bin/pest tests/Feature/PayrollScreenTest.php`
Expected: PASS.

- [ ] **Step 5: Correr la suite entera y Pint**

Run: `vendor/bin/pest && vendor/bin/pint`
Expected: PASS, todo verde. Si alguna prueba de otro archivo contaba las opciones del selector, ahora hay una más de las que espera: repórtalo en vez de aflojar la aserción.

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/PayrollController.php tests/Feature/PayrollScreenTest.php
git commit -m "fix: el selector de meses alcanza todo lo que la mora reclama

Co-Authored-By: Claude Opus 5 <noreply@anthropic.com>"
```

---

### Task 5: Las dos insignias y el botón en la pantalla

**Files:**
- Modify: `resources/js/Pages/Payroll/Index.jsx:16-21` (el mapa `STATUS`) y `:124-128` (la condición del botón *Pagar*)

**Interfaces:**
- Consumes: de la prop `rows`, los valores `'sin_actividad'` y `'sin_esquema'` de `row.status`, y el booleano `row.can_pay`, todos producidos en la Tarea 3.
- Produces: nada que consuma otra tarea. Es la última.

- [ ] **Step 1: Agregar los dos estados al mapa**

En `resources/js/Pages/Payroll/Index.jsx`, el mapa `STATUS` queda así. Los dos nuevos comparten el gris apagado de *Sin configurar*: no son problemas, son meses que no le tocan a esa persona.

```jsx
const STATUS = {
    en_curso: { label: 'En curso', className: 'bg-info-soft text-info' },
    pendiente: { label: 'Pendiente', className: 'bg-warning-soft text-warning' },
    pagado: { label: 'Pagado', className: 'bg-success-soft text-success' },
    sin_actividad: { label: 'Sin actividad', className: 'bg-muted text-muted-foreground' },
    sin_esquema: { label: 'Antes del esquema', className: 'bg-muted text-muted-foreground' },
    sin_configurar: { label: 'Sin configurar', className: 'bg-muted text-muted-foreground' },
};
```

- [ ] **Step 2: Colgar el botón *Pagar* de `can_pay`**

Reemplaza la condición del botón:

```jsx
                                            {row.can_pay && (
                                                <Button variant="ghost" size="sm" onClick={() => setPaying(row)}>
                                                    <Wallet className="size-4" />Pagar
                                                </Button>
                                            )}
```

El resto de la celda de acciones no cambia. La regla de cuándo se puede pagar quedó escrita en PHP en la Tarea 3; aquí solo se obedece.

- [ ] **Step 3: Compilar el frontend**

Run: `npm run build`
Expected: build exitoso, sin errores de sintaxis.

- [ ] **Step 4: Correr la suite entera y Pint**

Run: `vendor/bin/pest && vendor/bin/pint`
Expected: PASS, todo verde.

- [ ] **Step 5: Commit**

```bash
git add resources/js/Pages/Payroll/Index.jsx
git commit -m "feat: la nomina distingue un mes sin trabajo de uno por pagar

Co-Authored-By: Claude Opus 5 <noreply@anthropic.com>"
```

---

## Repaso a mano

Con `php artisan db:seed --class=PayrollDemoSeeder` sembrado, en el navegador:

1. **El defecto original.** Elige un mes anterior al esquema de algún vendedor. Su fila dice *Antes del esquema* en gris, no *Pendiente* en amarillo, y el aviso de arriba no lo nombra.
2. **El botón sigue vivo.** En esa misma fila, *Pagar* está disponible. Ábrelo: el diálogo calcula normal y puedes liquidar el mes justificando el monto.
3. **La coherencia.** Cualquier mes que el aviso amarillo nombre tiene que estar en el selector. Ábrelos uno por uno.
4. **El vendedor que se fue.** Marca a un vendedor como inactivo en Usuarios y vuelve a la nómina: los meses posteriores a su última venta pasan a *Sin actividad* y el aviso deja de contarlos. Reactívalo y vuelven.
5. **Configurar y pagar el mes pasado.** Crea un vendedor sin esquema, regístrale una venta del mes pasado, configúrale un sueldo hoy y vuelve al mes pasado: tiene que decir *Pendiente*, no *Antes del esquema*. Es el flujo normal de contratar a alguien.
6. **Los turnos cuentan.** Un vendedor con turno abierto y sin ventas en un mes deja ese mes disponible en el selector.
