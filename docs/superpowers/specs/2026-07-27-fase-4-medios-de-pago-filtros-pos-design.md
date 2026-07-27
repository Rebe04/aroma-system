# Fase 4 — Medios de Pago, Filtros de Movimientos y Refinamientos del POS

**Fecha:** 2026-07-27
**Estado:** En revisión
**Fase previa:** Fase 3 entregó el POS (carrito multi-línea, `RegisterSale` con descuento atómico de stock), el arqueo de caja por turnos (`Shift`, `OpenShift`, `CloseShift`), el catálogo unificado de insumos y los movimientos de stock de extractos e insumos. Esta fase construye sobre todo eso.

## Objetivo

Registrar **cómo** se paga cada venta, no solo cuánto. Una venta pasa a tener una o más líneas de pago; los medios de pago son administrables (crear, activar, desactivar) y algunos cobran un recargo. El arqueo de caja deja de esperar en el cajón el total de todas las ventas y espera solo el efectivo. En paralelo, los movimientos de stock ganan filtros por fecha y usuario, y el POS recibe tres refinamientos de usabilidad pedidos tras usarlo.

## Decisiones de diseño (confirmadas en brainstorming)

1. **Pago dividido.** Una venta tiene N líneas de pago. Los montos de esas líneas suman **exactamente el subtotal** de la venta. El caso común (un solo medio) es una sola línea.
2. **Medios de pago administrables**, no un enum fijo. CRUD propio en Administración para que se pueda crear *Nequi*, *Bono* o lo que aparezca sin tocar código.
3. **Cuatro banderas por medio**, cada una con una responsabilidad:
   - `is_active` — aparece o no en el POS.
   - `counts_as_cash` — su dinero entra al efectivo esperado del arqueo.
   - `collects_reference` — el POS muestra el campo de número de recibo.
   - `reference_required` — ese número es obligatorio para confirmar la venta.

   `reference_required` solo tiene sentido con `collects_reference` marcado; el formulario lo deshabilita y el servidor lo valida.
4. **Recargo configurable por medio.** `surcharge_type` es `null`, `porcentual` o `fijo`, con `surcharge_value`. No hay un booleano `tiene_recargo` aparte: un booleano separado podría quedar en desacuerdo con el tipo, y así es imposible que eso pase.
5. **El recargo se calcula sobre la porción pagada con ese medio.** Venta de $50.000 dividida en $25.000 efectivo + $25.000 datáfono al 3% → el recargo es 3% de $25.000, no de $50.000.
6. **El recargo fijo se cobra por línea de pago**, no por venta. Dos tarjetas distintas son dos transacciones y por tanto dos recargos fijos. Con el porcentual no hay ambigüedad; con el fijo esta es la lectura que corresponde a un costo por transacción.
7. **El servidor calcula y congela el recargo.** El POS manda solo `medio + monto + recibo`. `RegisterSale` computa el recargo con la configuración vigente y guarda en la línea de pago el tipo, el valor y el recargo resultante en pesos. Nadie puede mandar un recargo inventado desde el navegador, y las ventas de ayer no cambian de valor si mañana sube la tasa — misma lógica con la que `sale_items` ya congela `price_per_oz`.
8. **El nombre del medio no se congela.** Se conserva la llave foránea y se **bloquea el borrado** de un medio que ya tenga pagos, con un mensaje que manda a desactivarlo. Un nombre renombrado que se refleja en una tirilla reimpresa es correcto, no un error; y bloquear el borrado evita tener que acordarse de `withTrashed()` en cada consulta que muestre el medio.
9. **`payment_methods` no usa soft deletes**, a diferencia de `categories` y `supplies`. Un `deleted_at` junto al índice único de `name` haría imposible volver a crear un medio con el nombre de uno borrado: el índice choca contra una fila invisible. Como el borrado ya está bloqueado en cuanto el medio tiene pagos, el borrado físico solo puede alcanzar una fila que nunca se usó, y ahí no hay historia que preservar.
10. **El arqueo espera solo efectivo.** `esperado = fondo inicial + cash_total`, donde `cash_total` suma los pagos cuyo medio tiene `counts_as_cash`. Ese `cash_total` se **persiste en el turno**: si mañana se desmarca la bandera de algún medio, un arqueo de ayer no puede cambiar de resultado.
11. **Desglose informativo al cerrar.** El diálogo de cierre muestra el total por cada medio usado en el turno. El vendedor sigue contando solo el efectivo.
12. **Las ventas existentes se migran a Efectivo.** Todo lo registrado hasta hoy fue en efectivo, así que la conversión es exacta, no una aproximación.
13. **Los filtros de fecha respetan el huso de Colombia sin cambiar el de la aplicación.** Ver "El problema del huso horario".
14. **La tirilla térmica queda fuera de alcance**, pero el modelo de datos guarda todo lo que necesitaría.

## El problema del huso horario

`config/app.php` declara `'timezone' => 'UTC'` y todos los `created_at` están guardados en UTC. Colombia es UTC−5: una venta de las 8:00 p.m. en Bogotá está guardada como el **día siguiente** a la 1:00 a.m. Un filtro que compare fechas planas mostraría el día equivocado durante 5 de cada 24 horas — justo las de más venta.

**No se cambia el timezone de la aplicación.** Hacerlo reescribiría el significado de todos los registros existentes sin tocarlos: las filas viejas seguirían siendo UTC y las nuevas serían hora local, mezcladas en la misma columna.

En su lugar, los límites del día se convierten explícitamente:

```php
// config/aroma.php
return ['timezone' => env('APP_BUSINESS_TIMEZONE', 'America/Bogota')];
```

```php
// App\Support\BusinessDay
public static function range(?string $from, ?string $to): array
{
    $tz = config('aroma.timezone');

    return [
        $from === null ? null : Carbon::parse($from, $tz)->startOfDay()->utc(),
        $to === null ? null : Carbon::parse($to, $tz)->endOfDay()->utc(),
    ];
}
```

Así "desde el 27/07" consulta desde `2026-07-27 05:00:00 UTC`.

> **Anotado, sin corregir en esta fase:** cualquier otro cálculo de "hoy" que ya exista en el sistema arrastra el mismo sesgo de 5 horas. No entra en el alcance de Fase 4.

## Modelo de datos

Migraciones nuevas (timestamps posteriores a `2026_07_25_120900`), en este orden:

| Tabla | Campos | Notas |
|---|---|---|
| **payment_methods** | `id`, `name` (unique), `is_active` bool default true, `counts_as_cash` bool default false, `collects_reference` bool default false, `reference_required` bool default false, `surcharge_type?` string, `surcharge_value?` decimal(12,2), `sort_order` unsignedInteger default 0, timestamps | Catálogo administrable. `sort_order` fija el orden en el POS y cuál se precarga. **Sin `deleted_at`** — ver abajo |
| **sale_payments** | `id`, `sale_id` FK (cascade), `payment_method_id` FK (restrict), `amount` decimal(12,2), `surcharge_type?` string, `surcharge_value?` decimal(12,2), `surcharge_amount` decimal(12,2) default 0, `reference?` string(50), timestamps, index(`sale_id`) | **Sin unique(sale_id, payment_method_id)**: dos tarjetas distintas en una venta son dos filas de Datáfono con recibos distintos |
| **sales** (columnas nuevas) | `subtotal` decimal(12,2) `after('branch_id')`, `surcharge_total` decimal(12,2) default 0 `after('subtotal')` | `total` pasa a ser `subtotal + surcharge_total` |
| **shifts** (columna nueva) | `cash_total?` decimal(12,2) `after('sales_total')` | Efectivo esperado del turno, congelado al cerrar |

### Migración de datos existentes

La migración que crea `payment_methods` también siembra los tres medios base y hace el respaldo histórico, en la misma migración para que sea determinista tanto en una base nueva como en una con datos:

| Medio | `sort_order` | `counts_as_cash` | `collects_reference` | `reference_required` | Recargo |
|---|---|---|---|---|---|
| Efectivo | 1 | ✔ | ✘ | ✘ | — |
| Transferencia | 2 | ✘ | ✘ | ✘ | — |
| Datáfono | 3 | ✘ | ✔ | ✔ | porcentual 3,00 |

> El 3% de Datáfono se siembra porque fue el número que dio el usuario. Es lo primero visible al abrir el CRUD y se corrige ahí si la tasa real es otra.

Backfill, en la misma migración:

- `sales`: `subtotal = total`, `surcharge_total = 0`.
- Una fila en `sale_payments` por cada venta existente: medio Efectivo, `amount = total`, `surcharge_amount = 0`.
- `shifts` ya cerrados: `cash_total = sales_total`.

`DemoSeeder` **no** vuelve a crear los medios; los toma de la migración.

## Enum nuevo (`App\Enums`, patrón de `SupplyType`)

**`SurchargeType: string`** — `Percent` ('porcentual'), `Fixed` ('fijo'). Métodos `label()` y `options()`.

## Cálculo del cobro

`RegisterSale` ya calcula el total a partir de los precios reales del servidor. Se reordena así:

```
subtotal        = Σ line_total                        (sin cambios respecto de hoy)
surcharge(pago) = porcentual → round(amount × value / 100, 2)
                  fijo       → value
                  null       → 0
surcharge_total = Σ surcharge(pago)
total           = subtotal + surcharge_total
```

**Validación cruzada:** `Σ amount` de las líneas de pago debe ser **exactamente igual** al `subtotal` calculado por el servidor (comparación a 2 decimales). Si no cuadra, la venta se rechaza entera con un mensaje de validación.

Esto es deliberado: si alguien cambió el precio de una categoría mientras el cajero tenía la pantalla abierta, es preferible un error visible a un pago mal registrado que nadie notaría hasta el arqueo.

Un efecto aceptado: si un administrador cambia la tasa de recargo mientras el diálogo está abierto, el total cobrado difiere del que el cajero vio en pantalla. El recargo que queda guardado es el correcto (el vigente al confirmar) y el subtotal sigue protegido por la comprobación anterior.

## Arqueo

`CloseShift` cambia el cálculo:

```
cash_total = Σ (amount + surcharge_amount)
             de los pagos de las ventas del turno
             cuyo medio tiene counts_as_cash = true

difference = counted_amount − (opening_float + cash_total)
```

Se suma `amount + surcharge_amount` y no solo `amount` porque si algún medio en efectivo llegara a tener recargo, ese dinero también entra al cajón.

`cash_total` se guarda en el turno junto con `sales_total`, `counted_amount` y `difference`.

El **desglose por medio** (para el diálogo de cierre y para `Shifts/Show`) se calcula en vivo agrupando `sale_payments` por medio para las ventas del turno. No necesita congelarse: los montos de cada pago son inmutables. Lo único que podía cambiar de significado con el tiempo era la clasificación efectivo/no-efectivo, y eso ya quedó resuelto al persistir `cash_total`.

## Interfaz

### Administración → Medios de pago

CRUD espejo de Categorías: `Index` con tabla, `Create` y `Edit` con un `PaymentMethodForm` compartido.

Campos del formulario: nombre, orden, activo, "cuenta como efectivo en caja", "pide número de recibo", "el número de recibo es obligatorio" (deshabilitado mientras el anterior esté sin marcar), "genera recargo" (al marcarlo revela tipo y valor).

La tabla muestra nombre, estado, si cuenta como efectivo, si pide recibo y el recargo formateado (`3%` o `$ 2.000`).

Eliminar un medio que ya tiene pagos queda bloqueado con: *«No puedes eliminar un medio de pago que ya tiene ventas registradas. Desactívalo para dejar de usarlo.»*

### POS — diálogo de cobro

`Cobrar` → aviso de faltantes de stock si aplica → **diálogo de cobro** → confirmar.

El diálogo abre con una línea ya puesta: el primer medio activo ordenado por `sort_order` y, a igual orden, por nombre — el desempate por nombre existe para que dos medios con el mismo `sort_order` no dejen la precarga a merced del orden que devuelva la base. El monto arranca igual al subtotal completo. El caso común son dos clics.

```
┌─ Cobrar venta ────────────────────────┐
│ Subtotal                    $ 100.000 │
│                                       │
│ [ Efectivo ▾ ]  [  50.000 ]      [x]  │
│ [ Datáfono ▾ ]  [  50.000 ]      [x]  │
│    Recargo 3%         + $ 1.500       │
│    Se pasan por el datáfono $ 51.500  │
│    Nº de recibo  [ 004512 ]           │
│ [ + Agregar medio ]                   │
│                                       │
│ Sin asignar                      $ 0  │
│ Recargos                    + $ 1.500 │
│ ───────────────────────────────────── │
│ Total a cobrar              $ 101.500 │
│         [Cancelar]  [Confirmar]       │
└───────────────────────────────────────┘
```

`Confirmar` queda deshabilitado mientras *Sin asignar* sea distinto de `$ 0`, mientras algún monto sea `≤ 0`, o mientras falte un número de recibo obligatorio.

### POS — los tres refinamientos

**Envase.** El select pasa a `Nombre · capacidad · precio`, sin la conversión a onzas ni el conteo de unidades. Las opciones sin existencias llevan un **punto rojo**; al elegir una, aparece debajo del select: *«Este envase no tiene stock en el sistema.»* No bloquea la venta — el POS de Fase 3 nunca bloquea por stock — solo avisa al elegir en lugar de al cobrar.

**Extracto.** El campo de búsqueda suelto y el select se fusionan en un **combobox**: se escribe y la lista filtra por nombre o por código, ignorando tildes y mayúsculas (`jadore` encuentra *J'adore*). La normalización descompone el texto con `normalize('NFD')`, descarta los diacríticos combinantes del rango `U+0300`–`U+036F` y pasa a minúsculas, aplicada a ambos lados de la comparación.

Se construye sobre `Popover` de `radix-ui`, que ya es dependencia del proyecto — **no entra ninguna librería nueva**. El filtrado es propio precisamente para poder ignorar tildes. La lista renderiza como máximo 50 coincidencias para no degradarse con un catálogo grande.

`PosController` debe empezar a enviar el `uuid` del perfume en el catálogo; hoy manda solo nombre, categoría, precio y onzas.

**Onzas.** Arranca en `0` y vuelve a `0` después de agregar al carrito. Desaparece el bloque que hoy la precarga con la capacidad del envase, y con él la lógica de reprecarga que ese comportamiento obligaba a mantener.

### Movimientos de stock

Ambas vistas (`Inventory/Logs` y `SupplyInventory/Logs`) reciben el mismo juego de filtros:

| Filtro | Control |
|---|---|
| Fecha | `Desde` y `Hasta` (date inputs), más un botón **Hoy** que llena ambos con el día actual en Bogotá |
| Usuario | select de **usuarios activos**, ordenados por nombre |
| Sucursal | select de sucursales |
| Perfume / Insumo | select, según la vista |

*Movimientos de insumos no tiene hoy ningún filtro*; gana los cuatro. *Movimientos de extractos* ya tiene sucursal y perfume; gana fecha y usuario.

El día exacto se consigue con el botón Hoy o poniendo la misma fecha en ambos campos, sin necesidad de un selector de modo aparte.

Los cuatro filtros son opcionales y se combinan. `Desde` y `Hasta` se validan como fechas y `Hasta` no puede ser anterior a `Desde` (`after_or_equal:from`); un rango invertido devuelve un error de validación en lugar de una lista vacía sin explicación.

El filtro lista **todos** los usuarios activos, no solo los que tienen movimientos: una lista que cambia según los datos hace imposible distinguir "este usuario no movió nada" de "este usuario no existe".

## Permisos

`PaymentMethodPolicy`, espejo de `CategoryPolicy`: `viewAny`, `create`, `update` y `delete` solo para Admin y Superadmin (`Role::level() >= 20`). Los vendedores usan los medios en el POS pero no los administran.

Los filtros de movimientos no cambian la política existente de cada vista.

## Pruebas

Además de las que exija cada tarea:

- **CRUD:** creación, validación (`reference_required` sin `collects_reference` es inválido; `surcharge_value` obligatorio si hay `surcharge_type`; porcentaje entre 0 y 100; fijo ≥ 0), y el bloqueo de borrado con pagos asociados.
- **Cálculo:** recargo porcentual, recargo fijo, recargo fijo duplicado en dos líneas del mismo medio, y una venta sin ningún recargo.
- **Rechazo:** `Σ amount ≠ subtotal` rechaza la venta y **no deja rastro** (ni venta, ni descuento de stock) — la transacción de `RegisterSale` ya lo garantiza, la prueba lo fija.
- **Recibo:** un medio con `reference_required` rechaza el pago sin número.
- **Congelado:** cambiar el recargo de un medio después de vender no altera la venta anterior.
- **Arqueo:** un turno con ventas mixtas espera en caja solo la parte en efectivo; el desglose reporta cada medio.
- **Migración:** una base con ventas previas queda con un pago en Efectivo por venta, `subtotal = total` y los turnos cerrados con `cash_total = sales_total`.
- **Filtros:** un movimiento creado a las 8:00 p.m. de Bogotá aparece al filtrar por **ese** día y no por el siguiente. Esta prueba es la que fija la decisión del huso horario.

## Fuera de alcance

- **Impresión térmica de la tirilla.** El modelo guarda todo lo que necesitaría (uuid de venta, sucursal, cajero, fecha, ítems con precios congelados, pagos con recargo y recibo, subtotal, recargos y total), pero la impresión es de otra fase.
- **Facturación electrónica DIAN.** Sin decidir. Si se toma ese camino, lo que falta es un consecutivo autorizado: una migración que agrega una columna, no un rediseño.
- **Métricas del dashboard de vendedor** basadas en sus propias ventas.
- **Los centavos en los precios.** `formatCurrency` sigue forzando dos decimales.
- **Corregir el sesgo de huso horario** en cálculos de "hoy" preexistentes fuera de estos filtros.
