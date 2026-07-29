# Corrección de Fase 5 — Un ciclo pagado se lee, no se recalcula

**Fecha:** 2026-07-28
**Estado:** Aprobado en brainstorming
**Corrige:** Fase 5 — Nómina, Comisiones, Desprendibles e Informes, publicada el 2026-07-27.

## El defecto

La pantalla de Nómina calcula la columna *Calculado* con el esquema que el vendedor tiene **hoy**, sin importar qué ciclo esté seleccionado:

```php
// PayrollController::index()
$earnings = $profile === null ? null : Earnings::for($profile, $salesTotal);
```

El desprendible no hace eso: imprime el `breakdown` que quedó congelado el día del pago. Los dos se contradicen en cuanto el esquema cambia.

Ejemplo real, encontrado probando a mano: a un vendedor se le configuró un sueldo de $1.200.000, se le liquidó abril, y después se le subió a $1.500.000. Al volver a abril, la tabla muestra $1.500.000 y el desprendible $1.200.000. Peor: cambiar el esquema desde abril reescribe el número de todos los meses a la vez, porque abril nunca tuvo un número propio — siempre estuvo leyendo el del perfil vigente.

La columna *Calculado* no es la única afectada. La insignia de *Esquema* sale de `$profile->type`, así que un vendedor que era «Comisión» en abril y hoy es «Salario fijo» aparece como «Salario fijo» en abril. Las *Ventas del ciclo* se recuentan de `sales`, en vez de leer el total congelado del pago.

**Esto contradice el spec de Fase 5, que ya lo había resuelto en el papel:**

> `compensation_profiles` no guarda historia. Editar el esquema de un vendedor sobrescribe el vigente; los pagos anteriores conservan el suyo congelado. **No se versiona el perfil porque el pago ya guarda todo lo necesario para explicarse solo.**

El razonamiento sigue en pie. Lo que falla es que la pantalla de Nómina no cumple su parte del trato: tiene el pago congelado a la mano y prefiere recalcular.

## Decisiones de diseño (confirmadas en brainstorming)

1. **Un pago vivo es la única verdad de su ciclo.** Si el ciclo seleccionado tiene pago sin anular, la fila entera —esquema, ventas, calculado y desglose— sale del pago. `Earnings::for()` ni se llama: recalcular lo que ya está escrito en piedra no puede dar nada mejor que lo escrito.
2. **Un ciclo cerrado sin pagar sigue calculándose con el esquema vigente.** Es la decisión que ya tomó Fase 5 y se mantiene. Mientras no haya pago no hay nada congelado, y el esquema de hoy es lo único que el sistema sabe.
3. **No se versiona el perfil.** Se evaluó agregarle vigencia por ciclo (`effective_from`) y se descartó: resolvería el punto 2, pero cuesta una migración, un concepto nuevo en la interfaz —«desde qué mes rige»— y una respuesta a «cómo corrijo un esquema viejo mal escrito». El flujo natural de trabajo (liquidar el mes, después ajustar el esquema) ya produce el resultado correcto. Queda como opción para más adelante, emparentada con el prorrateo de Fase 7.
4. **No se bloquea *Configurar* en un ciclo pagado.** Se evaluó y no arregla nada: hay un solo perfil por vendedor, así que un candado en abril no impide cambiarlo desde julio. Con la decisión 1, abril queda inmutable por sí solo y el candado sobra. Además estorbaría: estando en abril uno puede querer ajustar el esquema **de aquí en adelante**, y eso es legítimo.
5. **El riesgo restante se avisa, no se prohíbe.** Cambiar el esquema **antes** de liquidar meses que se deben sí mueve la plata de esos meses. La pantalla de configurar lo advierte con los ciclos en mora por nombre. No se bloquea el cambio: dejar al empleador atrapado sin poder corregir un esquema mal escrito es peor que el riesgo que se evita.
6. **La columna *Calculado* muestra `calculated_amount`, no `paid_amount`.** Cuando hubo ajuste los dos difieren —un adelanto entregado a mitad de mes, por ejemplo— y la columna se llama *Calculado*. Lo pagado ya se ve en el desprendible y en el historial.
7. **«Qué ciclos debe este vendedor» vive en un solo lugar.** La lógica existe hoy dentro de `PayrollController::pendingCycles()`, privada, y la pantalla de configurar necesita exactamente lo mismo. Se extrae en vez de duplicarse.

## Componentes

### `App\Support\Arrears` (nuevo)

Responde una sola pregunta: qué ciclos cerrados le quedan sin liquidar a un vendedor.

```php
Arrears::forSeller(User $seller): array               // ['2026-06', '2026-05']
Arrears::forSellers(Collection $sellers): Collection  // [user_id => ['2026-06', ...]]
```

Reglas, heredadas tal cual de `pendingCycles()`:

- Solo ciclos **cerrados**: de `PayCycle::lastClosed()` hacia atrás.
- El piso es el más reciente entre `PayCycle::shift($lastClosed, -Arrears::LOOKBACK)` y el ciclo en que se creó el perfil. Antes de estar configurado no había nada que pagarle.
- Un vendedor sin perfil no debe nada: no aparece.
- Un ciclo con pago **anulado** cuenta como pendiente. `PayrollPayment::live()` ya lo garantiza.
- Del más reciente al más viejo.
- `forSellers()` resuelve todos los pagos en **una** consulta; `forSeller()` delega en ella.

`LOOKBACK` queda como constante pública de `Arrears` y `PayrollController::cycleOptions()` pasa a usarla, para que la profundidad del selector de meses y la de la deuda no puedan separarse: ambas expresan lo mismo —«más allá de doce meses no hay nómina que cobrar»— y hoy son dos constantes con el mismo valor esperando a divergir.

Se comparte **la constante, no el ancla**. `Arrears` cuenta hacia atrás desde `PayCycle::lastClosed()` porque un mes en curso no se debe todavía; `cycleOptions()` cuenta desde `PayCycle::current()` porque el mes en curso sí se puede mirar. Esa diferencia es intencional y se conserva.

### `PayrollController::index()`

Dentro del `map` sobre vendedores, la fila se arma según haya pago vivo o no:

| Prop | Con pago vivo | Sin pago |
| --- | --- | --- |
| `scheme` / `scheme_tone` | `$payment->compensation_type->label()` / `->tone()` | `$profile?->type->label()` / `->tone()` |
| `sales_total` | `$payment->sales_total` | `$sales->get($seller->id) ?? 0` |
| `calculated` | `$payment->calculated_amount` | `Earnings::for(...)['total']` |
| `breakdown` | `$payment->breakdown` | `Earnings::for(...)['breakdown']` |

El `match` de estado invierte su orden: `$payment !== null => 'pagado'` pasa a evaluarse **antes** que `$profile === null => 'sin_configurar'`. Hoy da igual porque un perfil no se borra una vez creado, pero el principio de todo este cambio es que el pago manda, y el código debe decirlo.

`pendingCycles()` desaparece; el aviso de ciclos atrasados se arma con `Arrears::forSellers()`.

### `CompensationProfileController`

`edit()` gana dos props:

- `arrears`: `array<int, array{value: string, label: string}>` — los ciclos que ese vendedor debe, con etiqueta legible de `PayCycle::label()`. Vacío si no debe nada.
- `cycle`: `?string` — el ciclo desde el que se llegó, tomado de `$request->query('cycle')`. Sirve para volver.

`update()` redirige a `payroll.index` conservando ese ciclo. Si no vino ninguno, la URL no debe quedar con un `?cycle=` vacío: el parámetro se omite. No se valida el formato: `PayrollController::resolveCycle()` ya descarta cualquier cosa que no sea un `YYYY-MM` real y no futuro.

### `Payroll/Index.jsx`

El enlace de *Configurar* lleva el ciclo seleccionado:

```jsx
<Link href={route('compensation.edit', { user: row.id, cycle: cycle.value })}>
```

### `Payroll/Compensation.jsx`

Dos textos nuevos y el ciclo de regreso en el envío.

**Aviso condicional** (solo si `arrears` no está vacío), con el mismo tratamiento visual que el aviso de ciclos atrasados de `Payroll/Index.jsx` — borde `border-warning/40`, fondo `bg-warning-soft`, texto `text-warning`, ícono `AlertTriangle`:

> **Julián Ortiz tiene 2 ciclos sin liquidar**: mayo 2026 y junio 2026. Si cambias el esquema ahora, esos meses se van a liquidar con el esquema nuevo.

Singular cuando es uno solo. Los nombres de los meses se unen con comas y una «y» final.

**Nota fija**, junto al botón de guardar, en `text-xs text-muted-foreground`:

> Lo que guardes rige de aquí en adelante. Los meses ya pagados conservan el esquema con el que se liquidaron.

El envío conserva el ciclo: `route('compensation.update', { user: seller.id, cycle })` cuando `cycle` viene, sin tocar el `transform()` que ya existe para `tier_type`.

## Pruebas

**`tests/Feature/PayrollScreenTest.php`** — el núcleo de la corrección:

- Se liquida abril con un sueldo, después se sube el sueldo: la fila de abril sigue mostrando el monto y la insignia con que se liquidó. *Esta es la prueba que hoy falla.*
- Un ciclo pagado con ajuste muestra en *Calculado* el `calculated_amount`, no el `paid_amount`.
- Las ventas de un ciclo pagado salen del pago: agregar una venta con fecha de ese ciclo después de liquidarlo no mueve la columna.
- Un ciclo cerrado **sin** pagar sigue calculándose con el esquema vigente — la decisión 2 no se rompió.
- Anular el pago devuelve la fila al recálculo con el esquema actual.

**`tests/Feature/ArrearsTest.php`** (nuevo):

- Devuelve los ciclos cerrados sin pago vivo, del más reciente al más viejo.
- No cuenta ciclos anteriores a la creación del perfil.
- Un vendedor sin perfil no debe nada.
- Un pago anulado deja el ciclo en la lista.
- El ciclo en curso nunca aparece.
- `forSellers()` da lo mismo que llamar `forSeller()` uno por uno.

**`tests/Feature/CompensationProfileTest.php`**:

- La pantalla trae los ciclos en mora del vendedor cuando los hay, y la lista vacía cuando no.
- Guardar con `?cycle=2026-04` redirige a la nómina de abril; sin ciclo, al destino de siempre.

## Fuera de alcance

- **Versionar el esquema por ciclo.** Decisión 3.
- **Bloquear la edición del esquema.** Decisión 4.
- **Congelar los datos del negocio en el pago.** Fase 5 decidió a propósito que el membrete del desprendible salga siempre de `Branding::current()`; sigue igual.
- **El historial de pagos y el informe de Excel.** Ya leen del pago congelado; no tienen este defecto.
