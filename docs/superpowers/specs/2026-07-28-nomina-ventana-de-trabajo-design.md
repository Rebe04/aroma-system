# Nómina — La ventana de trabajo de cada vendedor

**Fecha:** 2026-07-28
**Estado:** Aprobado en brainstorming
**Corrige:** Los dos huecos que quedaron declarados sin decidir en `2026-07-28-nomina-ciclo-congelado-design.md`, heredados de la Fase 5.

## Los defectos

### 1. La pantalla se contradice a sí misma

La tabla de Nómina decide el estado de cada fila sin ningún piso:

```php
// PayrollController::openRow()
'status' => match (true) {
    $profile === null => 'sin_configurar',
    $isOpen => 'en_curso',
    default => 'pendiente',
},
```

Ese `default` alcanza a cualquier mes cerrado. Si el esquema de un vendedor se creó en marzo y eliges enero, enero está cerrado y el vendedor tiene esquema: la fila sale **Pendiente** con el botón *Pagar* vivo, y `RegisterPayrollPayment` liquida el mes sin protestar, usando el esquema de marzo.

El aviso amarillo usa `Arrears`, que empieza a contar desde el mes en que se creó el perfil. Así que el aviso no menciona enero.

Misma pantalla, dos respuestas: el aviso dice que no debes nada, la fila dice «Pendiente, paga aquí».

Y no es un caso raro. El POS es de la Fase 3 y la nómina de la Fase 5: **todo mes anterior a que configures a un vendedor va a tener ventas suyas sin esquema que las explique.** Es el estado normal de los primeros meses de uso.

### 2. Un ciclo que se debe puede quedar fuera de alcance

El aviso puede nombrar un mes que el selector no abre. Son dos causas distintas:

**a) Las anclas no coinciden.** Las dos profundidades comparten la constante `Arrears::LOOKBACK` pero cuentan desde meses distintos, a propósito: la mora desde `lastClosed` porque un mes en curso no se debe todavía, el selector desde `current` porque el mes en curso sí se puede mirar. El efecto no buscado es un mes de desfase:

```
mora:     lastClosed - 11  →  2025-07
selector: current    - 11  →  2025-08
```

El mes más viejo que la mora puede reclamar es exactamente el que el selector no ofrece.

**b) El piso del selector ignora los turnos.** `cycleOptions()` no baja del mes de la primera venta registrada. Un mes con turnos abiertos y sin ventas queda fuera, aunque sea un mes trabajado.

## Decisiones de diseño (confirmadas en brainstorming)

1. **La nómina reclama una ventana, no todos los meses.** Un vendedor entra en la nómina desde su primer rastro de trabajo y sale cuando deja de trabajar. Fuera de esa ventana no se le reclama nada.

2. **Un mes vacío dentro de la ventana sí se reclama.** Se evaluó la regla mes a mes —«sin ventas ni turnos ese mes, no se le debe»— y se descartó. Un mes vacío en medio de la vida laboral de alguien casi siempre son vacaciones o una incapacidad, y esas se pagan completas. La regla mes a mes acierta en los bordes y falla justo en el caso más frecuente del medio.

3. **El techo lo pone `is_active`, la fecha la ponen los datos.** `users.is_active` es un booleano sin historia: no puede decir desde cuándo alguien está inactivo, así que no sirve para juzgar un mes pasado por sí solo. Se usa solo como interruptor —«ya no trabaja aquí»— y la fecha del corte sale del último rastro real. Un vendedor activo nunca ve bajar su techo: unas vacaciones no lo sacan de la nómina.

4. **La inactividad total de un mes no necesita código propio.** Si el vendedor estuvo inactivo todo el mes no pudo entrar al sistema, así que no tiene ventas ni turnos: el piso y el techo de la ventana ya lo excluyen. Y la inactividad parcial tampoco: tiene rastro, se le reclama, y el empleador paga menos justificando la diferencia, que es lo que el diálogo de pago ya hace.

5. **Se avisa, no se prohíbe.** Un mes fuera de la ventana cambia de insignia y desaparece del aviso amarillo, pero el botón *Pagar* sigue disponible. Vacaciones, incapacidades y cualquier caso que el sistema no puede ver se liquidan igual. Es la misma postura de la corrección anterior: dejar al empleador sin manera de pagar algo que sí debe es peor que el riesgo que se evita.

6. **Dos razones, dos insignias.** Un mes cerrado fuera de la ventana necesita decir por qué, y una sola etiqueta mentiría: *Sin actividad* con $800.000 en la columna de ventas es falso. Se separan en *Sin actividad* y *Antes del esquema*.

7. **El aviso y la fila leen la misma lista.** El controlador ya calcula `Arrears::forSellers()` para el aviso; la fila pasa a leer ese mismo arreglo en vez de decidir por su cuenta. Las dos mitades de la pantalla dejan de poder contradecirse porque no tienen dos fuentes.

8. **«Actividad» se define en un solo lugar.** Hoy la noción de rastro de trabajo la necesitan la mora (por vendedor) y el selector (global). Se extrae en `App\Support\WorkTrail` en vez de escribirla dos veces.

9. **El esquema rige desde un ciclo antes de haberlo escrito.** El piso por perfil que existe hoy usa `created_at`, que dice cuándo se escribió el esquema, no desde cuándo rige. Mientras la fila no consultaba a `Arrears` eso solo hacía que el aviso reportara de menos. En cuanto la fila lee la misma lista, rompe el flujo más común que hay: es 5 de agosto, toca liquidar julio, el vendedor no tenía esquema, lo configuras — y julio queda marcado *Antes del esquema*. Configurar a alguien es precisamente el acto de habilitarlo para el mes que tienes en la mano, así que el piso baja al último ciclo cerrado al momento de configurarlo. La protección original se conserva entera: si usabas el POS desde enero y estrenas la nómina en agosto, el piso queda en julio y no te reclama los seis meses anteriores. Y el mes que quede por debajo sigue siendo pagable, por la decisión 5.

## El invariante

Todo ciclo que el aviso amarillo puede nombrar, el selector de meses lo puede abrir.

Se sostiene así: la mora solo nombra un ciclo `C` si `C ≥ primer rastro del vendedor` y `C ≥ Arrears::floor()`. El selector abarca desde `max(Arrears::floor(), primer rastro del negocio)` hasta el mes en curso. Como el primer rastro del negocio es anterior o igual al de cualquier vendedor, y `C ≤ lastClosed < current`, `C` siempre cae dentro.

## Componentes

### `App\Support\WorkTrail` (nuevo)

Responde una sola pregunta: qué rastro de trabajo dejó cada vendedor. Actividad es **una venta o un turno**; un turno sin ventas cuenta, porque abrir la caja es trabajar.

```php
/** @return Collection<int, array{first: string, last: string}> */
WorkTrail::spans(Collection $sellers): Collection  // [7 => ['first' => '2026-03', 'last' => '2026-06']]

/** El ciclo del rastro más antiguo del negocio entero, o null si no hay ninguno. */
WorkTrail::firstCycle(): ?string
```

Reglas:

- `spans()` solo mira a los vendedores que recibe, y omite del resultado a los que no dejaron rastro: no tienen ventana. Quien no aparece no debe nada.
- `firstCycle()`, en cambio, no filtra por nadie: es el primer rastro del negocio, y de ahí sale el piso del selector, que es una sola lista para todos.
- Dos consultas agregadas —`MIN`/`MAX` agrupados por `user_id`, una sobre `sales.created_at` y otra sobre `shifts.opened_at`— sin importar cuántos vendedores lleguen. Nunca una consulta por vendedor.
- Los extremos se convierten a ciclo con `->setTimezone(config('aroma.timezone'))->format(PayCycle::FORMAT)` **antes** de combinarse, y la combinación es un `min`/`max` de cadenas `'YYYY-MM'`, que ordenan bien por estar rellenadas con ceros. Convertir primero evita comparar instantes de dos husos distintos.
- La conversión de huso no se delega a SQL: la aplicación corre sobre PostgreSQL y las pruebas sobre SQLite, y las funciones de fecha de los dos no coinciden. Los extremos son dos valores por vendedor y por tabla; convertirlos en PHP no cuesta nada.
- `firstCycle()` devuelve `null` cuando no hay ni una venta ni un turno en todo el sistema.

### `App\Support\Arrears`

`forSellers()` gana la ventana. El piso se vuelve el más alto de tres:

| Piso | De dónde sale | Por qué |
| --- | --- | --- |
| `Arrears::floor()` | `PayCycle::shift(PayCycle::lastClosed(), -LOOKBACK)` | Más allá de doce meses no hay nómina que cobrar |
| `Arrears::schemeFloor($profile)` | Un ciclo antes del mes de `$profile->created_at` en huso de Bogotá | Configurar a alguien es habilitarlo para el mes que tienes en la mano |
| Primer rastro | `WorkTrail::spans()` | Antes de su primera venta o turno no trabajó aquí |

Y gana un techo:

- Vendedor **activo**: `PayCycle::lastClosed()`. El último rastro no corta nada.
- Vendedor **inactivo**: el menor entre `lastClosed` y su último rastro. El que se fue deja de aparecer todos los meses para siempre.

Un vendedor sin perfil o sin rastro devuelve lista vacía. Si el piso queda por encima del techo, `PayCycle::range()` ya devuelve vacío por sí solo; no hace falta guarda aparte.

Lo demás no cambia: un pago anulado deja el ciclo en la lista, el orden sigue siendo del más reciente al más viejo, y los pagos se resuelven en una sola consulta.

`LOOKBACK` pasa de `public` a `private` y en su lugar se expone `Arrears::floor(): string`. Compartir el piso ya calculado —y no la constante suelta— es lo que cierra el desfase de un mes: hoy el selector hereda el número y elige su propia ancla.

`Arrears::schemeFloor(CompensationProfile $profile): string` también queda público, porque el controlador lo necesita para elegir entre las dos insignias nuevas. Escribirlo dos veces sería reabrir el mismo hueco que este cambio cierra: dos lugares calculando el mismo límite y separándose con el tiempo.

### `PayrollController::index()`

`Arrears::forSellers($sellers)` se calcula una vez y alimenta dos cosas: el aviso, como hoy, y el estado de cada fila.

`openRow()` recibe dos datos nuevos —si el ciclo está en la lista de deuda del vendedor y cuál es el ciclo seleccionado— y su `match` queda:

```php
'status' => match (true) {
    $profile === null => 'sin_configurar',
    $isOpen => 'en_curso',
    $isOwed => 'pendiente',
    $cycle < Arrears::schemeFloor($profile) => 'sin_esquema',
    default => 'sin_actividad',
},
```

El orden de las dos últimas ramas es deliberado: un mes puede estar fuera de la ventana por las dos razones a la vez —anterior al esquema *y* sin ventas— y ahí manda *Antes del esquema*, que es la razón que el empleador puede corregir.

El `default` cubre dos casos y en los dos dice la verdad: el mes posterior al último rastro de un vendedor inactivo, y el mes anterior al primer rastro de alguien que ya tenía esquema. Un mes sin rastro **dentro** de la ventana no llega hasta aquí: por la decisión 2 sigue siendo `pendiente`.

Un mes por debajo del piso tampoco llega: `resolveCycle()` lo descarta y cae al ciclo por omisión, con el mismo piso que arma el selector. La protección es del controlador y no del selector — que el `<Select>` no ofrezca la opción no impide que alguien escriba `?cycle=` a mano.

Ambas filas —congelada y abierta— ganan `can_pay`:

- `frozenRow()`: siempre `false`. Ya hay un pago vigente.
- `openRow()`: `$profile !== null && ! $isOpen`.

Así la regla del botón queda escrita una vez, en PHP: **el ciclo está cerrado, el vendedor tiene esquema y no hay pago vigente.** El estado deja de decidir qué se puede hacer y pasa a decir solo qué piensa el sistema de ese mes.

### `PayrollController::cycleOptions()`

```php
$floor = Arrears::floor();
$first = WorkTrail::firstCycle();

if ($first !== null) {
    $floor = max($floor, $first);
}
```

El rango va de ahí hasta `PayCycle::current()`. Son trece opciones —los doce ciclos cerrados que la mora alcanza, más el mes en curso— en vez de doce. El docblock cambia en consecuencia.

Ese piso vive en un método privado propio, no dentro de `cycleOptions()`: `resolveCycle()` lo necesita igual, y calcularlo dos veces por su cuenta es reabrir el mismo desfase que este cambio cierra.

`Sale::query()->min('created_at')` sale del método: `WorkTrail::firstCycle()` cubre lo mismo y además los turnos.

### `resources/js/Pages/Payroll/Index.jsx`

El mapa `STATUS` gana dos entradas, con el mismo tratamiento apagado de *Sin configurar*:

```js
sin_actividad: { label: 'Sin actividad', className: 'bg-muted text-muted-foreground' },
sin_esquema: { label: 'Antes del esquema', className: 'bg-muted text-muted-foreground' },
```

El botón *Pagar* pasa a colgar de `row.can_pay` en vez de `row.status === 'pendiente'`. Nada más cambia en la pantalla: el diálogo de pago recibe la fila igual que hoy, y una fila con esquema siempre trae `breakdown` como arreglo, así que el diálogo no necesita defensas nuevas.

## Pruebas que hoy pasan y van a fallar

No son daños colaterales: son pruebas que sembraban un vendedor con esquema y **sin una sola venta ni turno**, y hoy pasaban porque nadie preguntaba si esa persona había trabajado. Sembrarles rastro es lo que las vuelve a hacer verdaderas.

| Archivo | Prueba | Qué le falta |
| --- | --- | --- |
| `ArrearsTest` | Las seis que usan `sellerConfiguredSince()` | El ayudante siembra el perfil y ningún rastro |
| `PayrollScreenTest` | `treats a voided payment as still pending` | Ventas en julio |
| `PayrollScreenTest` | `goes back to recalculating once the payment is voided` | Ventas en julio |
| `PayrollScreenTest` | `lists every closed cycle the seller still has unpaid` | Ventas en mayo y en julio |
| `CompensationProfileTest` | `warns about the cycles the seller still has unpaid` | Ventas en junio y en julio |

Y dos que van a seguir pasando diciendo algo que ya no prueban, así que se corrigen igual:

- `PayrollScreenTest › keeps an inactive seller on the payroll` — sin rastro, el techo por inactividad la dejaría en cero y la prueba no lo notaría porque solo mira el conteo de filas. Con ventas en julio pasa a probar la decisión 3 de verdad: al inactivo que trabajó en julio se le sigue debiendo julio.
- `CompensationProfileTest › warns about nothing when the seller is up to date` — espera cero avisos y los obtendría por no tener rastro, no por estar al día. Con rastro, el cero vuelve a significar lo que dice.

## Pruebas

**`tests/Feature/WorkTrailTest.php`** (nuevo):

- Devuelve el primer y el último ciclo con ventas.
- Un turno sin ventas también deja rastro.
- Toma el extremo más antiguo entre la venta y el turno, y el más reciente de los dos.
- Un vendedor sin ventas ni turnos no aparece en el resultado.
- Una venta de las 11:50 p.m. del 31 de julio en Bogotá cae en el ciclo de julio, no en el de agosto. El mismo borde que ya cuida `PayCycle::bounds()`.
- `firstCycle()` devuelve el más antiguo entre todas las ventas y todos los turnos, y `null` cuando no hay ninguno.

**`tests/Feature/ArrearsTest.php`** (se extiende):

- No cuenta meses anteriores al primer rastro del vendedor.
- Alcanza el último ciclo cerrado al momento de configurar el esquema —el que estabas a punto de liquidar— y ni uno más atrás. Es la decisión 9 hecha prueba: un vendedor con rastro desde marzo y esquema escrito el 5 de agosto debe julio, y nada de marzo a junio.
- Un mes sin actividad **dentro** de la ventana sí se cuenta. Es el caso de vacaciones y es la decisión 2 hecha prueba.
- Un vendedor inactivo no acumula mora después de su último mes con rastro.
- Un vendedor activo sí la acumula después de su último rastro.
- Un vendedor con perfil y sin ningún rastro no debe nada.

**`tests/Feature/PayrollScreenTest.php`** (se extiende):

- Un mes anterior al esquema, con ventas registradas, sale `sin_esquema` y no `pendiente`. *Esta es la prueba que hoy falla.*
- Un mes dentro del alcance del esquema y sin rastro sale `sin_actividad`.
- Los dos traen `can_pay` en `true`: se avisa, no se prohíbe.
- Un ciclo pagado trae `can_pay` en `false`.
- El invariante: el ciclo más viejo que la mora puede nombrar aparece entre las opciones del selector.
- Un mes con turnos y sin ventas aparece en el selector.

## Fuera de alcance

- **Bloquear `RegisterPayrollPayment`.** Decisión 5. La acción conserva sus tres validaciones de hoy —ciclo cerrado, esquema configurado, sin pago vigente— y no gana ninguna.
- **Guardar historia de activación.** *Esta decisión duró un día: ver «Corrección: la ausencia» al final.* Se declaró fuera de alcance porque el rastro parecía cubrir el caso, y no lo cubría.
- **Prorratear el sueldo por días trabajados.** Es la Fase 7. Aquí el ajuste sigue siendo manual y justificado.
- **La pantalla de configurar el esquema.** Su aviso de ciclos en mora lee de `Arrears`, así que hereda la ventana sin tocarla.

## Corrección: la ausencia (2026-07-29)

La ventana dejó un caso mal, y el usuario lo encontró al día siguiente con un caso real: una empleada que dejó de trabajar allí un año y después fue recontratada. `is_active` no tiene fecha, así que volver a habilitar a un vendedor le devuelve el techo al último ciclo cerrado mientras el piso sigue siendo su primer rastro histórico. La ventana se le abre entera y se le reclama el año que estuvo afuera.

**Lo que se agregó:** `users.deactivated_at` y `users.reactivated_at`, selladas por un hook `booted()` en el modelo en cada transición de `is_active`, así que las cubren por igual el interruptor de la lista de usuarios y el formulario de editar. Ninguna es `fillable`.

**La regla: no es un cuarto piso, es un hueco.** Se le restan a la ventana los ciclos **estrictamente entre** el mes de la baja y el mes del regreso. Un piso puesto en el mes del regreso borraría también el mes de la salida, que se trabajó en parte y sí se debe: quien se fue el 15 de junio y volvió el 10 de agosto perdería junio, no solo julio. Y como el hueco es estricto, un interruptor movido por error y devuelto el mismo mes no resta nada — los dos extremos caen en el mismo ciclo y entre dos ciclos iguales no hay nada. No hace falta ningún umbral en ninguna parte.

**Lo que se descartó:** detectar el hueco en el propio rastro de trabajo, sin tocar la base — «K meses seguidos sin ventas ni turnos son una salida». Funciona hacia atrás y aunque nunca se use el interruptor, pero K es una adivinanza, y una incapacidad larga se leería como una renuncia. La fecha de baja es un dato que el administrador ya está entrando; el silencio hay que interpretarlo.

**Lo que sigue fuera de alcance:** una historia completa de activaciones. Las dos columnas se sobreescriben, así que a quien se fue y volvió dos veces dentro de los doce ciclos del tope solo se le descuenta el hueco más reciente. También queda igual el techo del vendedor inactivo, que sigue saliendo del último rastro y no de `deactivated_at`: donde no hay rastro no hay de qué responder, y el botón de *Pagar* sigue vivo.

De paso, la conversión de instante a ciclo se centralizó en `PayCycle::of()`: estaba copiada en `WorkTrail::cycleOf()` y en `Arrears::schemeFloor()`, y la ausencia iba a ser la tercera.
