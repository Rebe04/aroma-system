# Fase 5 — Nómina, Comisiones, Desprendibles e Informes

**Fecha:** 2026-07-27
**Estado:** En revisión
**Fase previa:** Fase 4 entregó los medios de pago administrables con recargo congelado, el arqueo solo-efectivo, los filtros de movimientos de stock y los refinamientos del POS. Dejó explícitamente para después las *«métricas del dashboard de vendedor basadas en sus propias ventas»*: esta fase las recoge.

## Objetivo

Que el sistema sepa **cuánto se le debe a cada vendedor y por qué**. El Admin define el esquema de pago de cada uno —salario fijo o comisión—, el sistema liquida el mes cerrado, el Admin marca el pago (pudiendo ajustar el monto con una justificación), y queda un historial consultable con desprendible en PDF e informe en Excel. El vendedor ve crecer lo que va ganando y puede bajar sus propios desprendibles.

## Decisiones de diseño (confirmadas en brainstorming)

1. **Dos esquemas de pago por vendedor:** `comision` (comisión pura, sin salario base) o `salario_fijo` (base + comisión por topes). Cada vendedor tiene a lo sumo un esquema; no tenerlo es un estado válido y visible ("Sin configurar").
2. **La base de cálculo de la comisión es el `subtotal` de la venta**, no el `total`. El recargo del datáfono es un costo del medio de pago, no valor vendido; comisionar sobre él le pagaría al vendedor por el cobro del banco.
3. **Comisión pura:** el empleador fija solo un porcentaje. `comisión = round(ventas × tasa / 100, 2)`, y eso es todo lo que recibe.
4. **Salario fijo con topes porcentuales:** exactamente **un** tope `T` y un porcentaje `P`. Se comisiona solo el excedente: `round(max(0, ventas − T) × P / 100, 2)`.
5. **Salario fijo con topes fijos:** hasta **diez** topes, cada uno con un premio en pesos, y son **acumulables**. Los montos los define el empleador vendedor por vendedor; ninguna cifra va escrita en el código. A modo de ejemplo, con topes 10M→$100.000 y 15M→$150.000, vender $15.000.000 paga **$250.000**. Lo que el spec fija es la acumulación, no los números del ejemplo.
6. **Un salario fijo puede no tener topes.** Es el caso de quien solo cobra su sueldo.
7. **El ciclo es el mes calendario en hora de Bogotá.** Corta el último día del mes a las 23:59:59, se haya pagado o no. Ver "El ciclo de pago".
8. **Solo se liquidan ciclos cerrados.** Un mes en curso no tiene todavía un número correcto; congelarlo le quedaría debiendo días al vendedor. El botón de pago de agosto se habilita el 1 de septiembre a las 00:00 de Bogotá.
9. **Un solo pago vigente por vendedor y ciclo.** Corregir un pago equivocado se hace **anulando y volviendo a pagar**, no editando: el desprendible que ya circuló tiene que poder mostrarse como sin efecto en vez de cambiar de contenido a espaldas de quien lo recibió.
10. **El adelanto de mitad de mes no es un pago del ciclo.** Se descuenta en la liquidación de fin de mes usando el ajuste de monto con la justificación correspondiente, y queda escrito en el desprendible.
11. **El servidor calcula, el formulario solo ajusta.** El monto calculado nunca llega desde el navegador. El Admin puede escribir un **monto final distinto**; el sistema deriva la diferencia y **exige una justificación cuando la diferencia no es cero**.
12. **El pago congela su propia explicación.** Guarda el esquema aplicado y un desglose de conceptos. Reimprimir el desprendible de marzo en diciembre da el mismo papel aunque el esquema haya cambiado tres veces — misma lógica con la que Fase 4 congela el recargo y Fase 3 congela `price_per_oz`.
13. **La diferencia no se guarda.** Es `paid_amount − calculated_amount`, y ambos ya están congelados: almacenarla solo crearía un segundo lugar donde puede estar mal. Se distingue de `surcharge_amount` de Fase 4 —que sí se guarda— porque allá las entradas (la tasa del medio) sí podían cambiar después.
14. **El desglose es una lista de conceptos, no un objeto de campos fijos.** Ver "La costura para Fase 6".
15. **El esquema aplica solo a Vendedores.** Admin y Superadmin no se liquidan aquí.
16. **La visibilidad del widget es doble: global Y por vendedor.** Un interruptor en Ajustes los apaga a todos; el del perfil apaga uno. El widget se muestra solo si ambos están encendidos.
17. **El historial propio nunca se oculta.** El vendedor siempre puede ver y descargar sus pagos recibidos, sin importar el interruptor de widgets. Admin y Superadmin ven los de todos.
18. **El folio del desprendible se deriva del id**, no es una columna. Ver "Desprendible".
19. **El informe de Excel toma los filtros que el Admin ya tiene puestos** en el historial, en vez de tener su propio formulario. Dos formularios de filtros son dos formularios que pueden discrepar.
20. **Ajustes gana los datos del negocio** —nombre, NIT y logo— porque el desprendible se entrega firmado y tiene que decir de quién viene. Ver "Datos del negocio".
21. **Los productos terminados y el prorrateo por días trabajados quedan fuera**, con fases propias. Ver "Hoja de ruta".

## El ciclo de pago

Un ciclo se identifica con la cadena `'YYYY-MM'` y lo delimita el calendario, no la fecha de pago. Julio 2026 va del 1 al 31 a las 23:59:59 **hora de Bogotá**; que el empleador pague el 3, el 5 o el 20 de agosto no mueve el corte. Las ventas del 1 al 5 de agosto ya suman para el ciclo de agosto, que se liquidará a comienzos de septiembre. Ningún día se cuenta dos veces ni se pierde.

La precisión de huso no es un adorno. `config/app.php` sigue en UTC y todos los `created_at` están guardados así: una venta a las 11:50 p.m. del 31 de julio en Bogotá está almacenada como `2026-08-01 04:50:00 UTC`. Recortando por fecha plana esa venta se le pagaría al vendedor en agosto, un mes tarde y en el ciclo equivocado.

`App\Support\PayCycle` resuelve todo eso, con la misma forma que `BusinessDay` de Fase 4:

```php
// Los instantes UTC que delimitan el ciclo en el huso del negocio.
public static function bounds(string $cycle): array;   // '2026-07' → [1 jul 05:00 UTC, 1 ago 04:59:59 UTC]
public static function current(): string;               // '2026-08'
public static function lastClosed(): string;            // '2026-07'
public static function isClosed(string $cycle): bool;
public static function label(string $cycle): string;    // 'Julio 2026'
public static function range(string $from, string $to): array;  // lista de ciclos, inclusive
```

Los nombres de mes en español salen de `CarbonImmutable` con la locale `es`, capitalizando la inicial. No se traducen a mano.

## Modelo de datos

Migraciones nuevas (timestamps posteriores a `2026_07_27_120400`), en este orden:

| Tabla | Campos | Notas |
|---|---|---|
| **compensation_profiles** | `id`, `user_id` FK unique (cascade), `type` string, `base_salary` decimal(12,2) default 0, `commission_rate?` decimal(5,2), `tier_type?` string, `shows_widget` bool default true, timestamps | 1:1 con el vendedor. Su ausencia es el estado "Sin configurar". `created_at` marca desde qué ciclo se le debe |
| **commission_tiers** | `id`, `compensation_profile_id` FK (cascade), `threshold_amount` decimal(14,2), `reward_value` decimal(12,2), timestamps, index(`compensation_profile_id`) | `reward_value` es un porcentaje si `tier_type = porcentual` y pesos si es `fijo`. Máximo 10 por perfil |
| **payroll_payments** | `id`, `user_id` FK (restrict), `cycle` string(7), `compensation_type` string, `sales_total` decimal(14,2), `base_salary` decimal(12,2), `commission_total` decimal(12,2), `calculated_amount` decimal(12,2), `paid_amount` decimal(12,2), `breakdown` json, `note?` text, `paid_at`, `paid_by_id` FK (restrict), `voided_at?`, `voided_by_id?` FK (restrict), `void_reason?` text, timestamps, index(`user_id`, `cycle`) | Ver abajo |

**Se llama `payroll_payments`, no `salary_payments`:** en un proyecto que ya tiene `sale_payments` y `payment_methods`, un `salary_payments` se confunde de un vistazo con el otro por una sola letra.

**Sin `unique(user_id, cycle)`.** La regla real es *un pago **vigente** por vendedor y ciclo*, y un índice no distingue un pago anulado de uno vivo: con él, un ciclo anulado no se podría volver a pagar. La regla la impone `RegisterPayrollPayment` dentro de su transacción.

**Sin columna `uuid`,** a diferencia de `Sale` y `Shift`. Aquellos la tienen porque otras filas los referencian por texto (`"Venta {$sale->uuid}"` en los logs de inventario); a un pago de nómina no lo referencia nadie. Lo que un humano lee es el folio, y ese se deriva del id.

**Sin soft deletes.** Un pago no se borra: se anula, que es un estado con autor, fecha y motivo. `voided_at` no es un `deleted_at` con otro nombre — la fila sigue siendo visible, consultable e imprimible a propósito.

**`compensation_profiles` no guarda historia.** Editar el esquema de un vendedor sobrescribe el vigente; los pagos anteriores conservan el suyo congelado. No se versiona el perfil porque el pago ya guarda todo lo necesario para explicarse solo.

### El desglose congelado

`payroll_payments.breakdown` guarda la lista de conceptos que suman la liquidación:

```json
[
  { "concepto": "Salario base",   "detalle": null,                   "monto": 1400000.00 },
  { "concepto": "Tope alcanzado", "detalle": "Ventas ≥ $10.000.000", "monto": 100000.00 },
  { "concepto": "Tope alcanzado", "detalle": "Ventas ≥ $15.000.000", "monto": 150000.00 }
]
```

Es un arreglo pelado, sin envoltorio: el total de ventas y la tasa aplicada ya viven en columnas propias (`sales_total`) o dentro del `detalle` de su línea, y repetirlos en el JSON sería un segundo lugar donde pueden estar mal.

Invariante: `Σ breakdown[].monto == calculated_amount`. El desprendible y la pantalla de detalle renderizan estas líneas tal cual, sin recalcular nada.

El ajuste **no** entra en el desglose: vive en `paid_amount` y `note`, y se renderiza aparte. El desglose explica cuánto se ganó; el ajuste explica por qué se pagó otra cosa. Mezclarlos haría imposible responder "¿cuánto le correspondía?" mirando un solo campo.

### La costura para Fase 6

Que el desglose sea una lista y no un objeto de campos fijos es deliberado. Cuando Fase 6 traiga la comisión por producto, entra como un concepto más:

```
Salario base                                $ 1.400.000
Tope alcanzado — ventas ≥ $10.000.000         $ 100.000
Comisión por productos — 12 unidades           $ 84.000   ← Fase 6
```

Sin migración nueva en `payroll_payments`, sin tocar el desprendible ni el Excel, y sin reescribir `Earnings`: solo se le suma un término al total de comisión. Los pagos anteriores conservan su desglose sin la línea, que es lo correcto — esas ventas no comisionaban productos.

## Enums nuevos (`App\Enums`, patrón de `SurchargeType`)

**`CompensationType: string`** — `Commission` (`'comision'`), `Fixed` (`'salario_fijo'`). Métodos `label()`, `tone()` y `options()`.

**`CommissionType: string`** — `Percent` (`'porcentual'`), `Fixed` (`'fijo'`). Métodos `label()` y `options()`.

`CommissionType` repite los valores de `SurchargeType` a propósito en vez de reutilizarlo. Un recargo es un costo que el negocio cobra al cliente; una comisión es dinero que el negocio le paga a un empleado. Compartir el enum ataría dos conceptos que hoy coinciden por casualidad, y el día que uno gane un tercer tipo se lo impondría al otro.

## Cálculo

### Las ventas del ciclo

```
ventas(vendedor, ciclo) = Σ sales.subtotal
                          donde sales.user_id = vendedor
                          y sales.created_at ∈ PayCycle::bounds(ciclo)
```

Vive en el modelo, como `Shift::paymentBreakdown()` de Fase 4:

```php
// App\Models\Sale — devuelve [user_id => subtotal], una sola consulta
public static function subtotalsByUser(string $cycle, ?int $userId = null): Collection;
```

Devuelve el mapa completo agrupado por usuario en vez de un total por vendedor, porque la pantalla de nómina los necesita todos a la vez y un método por modelo la volvería N+1 desde el primer día.

### La liquidación

`App\Support\Earnings` es una **función pura**: no consulta la base de datos, recibe el perfil y el total de ventas ya calculado. Así la aritmética del dinero se prueba con números sueltos, sin montar turnos ni ventas.

```php
public static function for(CompensationProfile $profile, float $salesTotal): array;
// ['sales_total', 'base_salary', 'commission_total', 'total', 'breakdown']
// donde 'breakdown' es la lista de conceptos que se guarda tal cual en la columna
```

```
MODO COMISIÓN (pura)
    base     = 0
    comisión = round(ventas × commission_rate / 100, 2)
    línea    → "Comisión sobre ventas" · "3,00% sobre $15.000.000"

MODO SALARIO FIJO
    base = base_salary                        → línea "Salario base"

    tier_type = porcentual (exactamente 1 tope T con porcentaje P):
        comisión = round(max(0, ventas − T) × P / 100, 2)
        línea    → "Comisión sobre el excedente" · "5,00% sobre $5.000.000"
        (si ventas ≤ T no se emite línea: una línea de $0 sugiere un error de cálculo
         donde en realidad no se alcanzó el tope)

    tier_type = fijo (topes T1 < T2 < … < Tn con premios R1..Rn):
        comisión = Σ Ri  para todo Ti ≤ ventas          ← acumulable
        línea por cada tope alcanzado → "Tope alcanzado" · "Ventas ≥ $10.000.000"

    sin topes:
        comisión = 0, sin líneas de comisión

total = base + comisión
```

`round(..., 2)` es el `round` de PHP, coherente con `round2()` de `resources/js/lib/format.js`, que ya existe justamente para que el navegador y el servidor no discrepen en el último centavo.

Los topes se ordenan por `threshold_amount` ascendente al calcular y al mostrar, independientemente del orden en que el Admin los haya escrito en el formulario.

## Visibilidad del widget

```
muestra_widget = Setting::get('show_earnings_widget') == '1'
                 AND profile.shows_widget
                 AND el usuario es Vendedor
                 AND tiene perfil
```

El ajuste global es un `Setting` nuevo con valor por defecto `'1'`. Cuando el resultado es falso, `DashboardController` manda `earnings => null` — no manda los datos con una bandera de ocultar, porque lo que no se envía no se puede inspeccionar en las herramientas del navegador.

El acceso a **Mis pagos** y a los desprendibles propios no depende de esto en ningún caso.

## Interfaz

### Finanzas → Nómina (`/nomina`)

Solo Admin y Superadmin. Abre en **el último ciclo cerrado**, no en el mes en curso: si hoy es 5 de agosto, la pantalla abre en julio, que es lo que hay por pagar.

El selector de ciclos lista **los 12 meses más recientes**, contando hacia atrás desde el actual y sin bajar del mes de la primera venta registrada. El mes en curso aparece marcado *En curso*.

Arriba, si hay ciclos cerrados sin liquidar, un aviso: *«3 ciclos sin liquidar: mayo, junio, julio»*. Se cuenta, para cada vendedor, todo ciclo cerrado desde el mes de creación de su perfil hasta el último cerrado (máximo 12 atrás) que no tenga un pago vigente. Un ciclo anulado vuelve a contar ahí, que es exactamente lo que debe pasar. Este aviso existe porque en la práctica el pago se demora y la pantalla no puede depender de que el dueño recuerde cuáles faltan.

Una fila por vendedor no eliminado — **incluidos los inactivos**: a alguien que desactivaste el 20 le sigues debiendo el mes. Columnas: vendedor, sucursal, esquema, ventas del ciclo, calculado, estado.

| Estado | Cuándo | Acción |
|---|---|---|
| **En curso** | El ciclo seleccionado es el mes actual | Solo consulta |
| **Pendiente** | Ciclo cerrado sin pago vigente | **Pagar** |
| **Pagado** | Tiene pago vigente | **Desprendible** · **Anular** |
| **Sin configurar** | El vendedor no tiene esquema | **Configurar** |

La rejilla de tarjetas de resumen usa **container queries** (`@container`), no `sm:`/`lg:`. Con el sidebar de 17rem los breakpoints de viewport mienten sobre el ancho real y recortan los montos.

### Nómina → Configurar (`/nomina/{user}/configuracion`)

Formulario del esquema. El tipo se elige primero y decide qué se muestra debajo:

- **Comisión:** un solo campo, el porcentaje.
- **Salario fijo:** salario base, tipo de tope (ninguno / porcentual / fijo) y, según eso, el repetidor de topes. Con tope porcentual el repetidor queda fijo en una sola fila; con topes fijos se agregan hasta diez.

Abajo, el interruptor *«Mostrarle su widget de ganancias»*, con la nota de que el ajuste global puede estar apagándolos todos.

Se guarda con `PUT`, no `PATCH` como el resto de formularios del proyecto, porque reemplaza el perfil **junto con toda su lista de topes**: los topes enviados sustituyen a los guardados, no se fusionan con ellos.

### Diálogo de pago

```
┌─ Pagar a Juan Pérez — Julio 2026 ──────────┐
│ Ventas del ciclo            $ 15.000.000   │
│ Salario base                 $ 1.400.000   │
│ Tope $10.000.000               + $ 100.000 │
│ Tope $15.000.000               + $ 150.000 │
│ ────────────────────────────────────────── │
│ Calculado                    $ 1.650.000   │
│ Monto a pagar         [    1.600.000    ]  │
│ Diferencia                     − $ 50.000  │
│ Justificación                              │
│ [ Descuento por loción personal          ] │
│          [Cancelar]  [Marcar como pagado]  │
└────────────────────────────────────────────┘
```

*Monto a pagar* arranca igual al calculado: el caso común es confirmar sin tocar nada. La diferencia se recalcula al escribir y cambia de color según el signo. La justificación aparece siempre pero solo es **obligatoria si la diferencia no es cero**; el botón queda deshabilitado mientras falte.

El navegador nunca manda el monto calculado. El servidor lo vuelve a computar al recibir el formulario y guarda el suyo — si alguien manipulara el valor en pantalla, lo único que lograría es una diferencia que exige justificación.

### Finanzas → Pagos (`/pagos`)

Rotulado **Pagos** para Admin y Superadmin, **Mis pagos** para el Vendedor. Es la misma ruta; el alcance lo decide el servidor con el rol, no un filtro que el navegador pueda cambiar.

El Admin ve filtros de vendedor, rango de ciclos (desde/hasta) y un interruptor para incluir anulados; el Vendedor ve solo los suyos, sin filtro de vendedor. Columnas: folio, vendedor (solo Admin), ciclo, esquema, ventas, calculado, pagado, diferencia, estado, fecha. Cada fila descarga su desprendible.

Los anulados salen tachados y con su motivo visible, no escondidos.

Botón **Exportar Excel** (solo Admin y Superadmin), que arrastra los filtros vigentes.

### Widget del vendedor en el Dashboard

Reemplaza la tarjeta de *«los módulos de ventas y productos todavía no están disponibles»* que hoy ve el Vendedor en `Dashboard.jsx`. Se calcula al renderizar la página: no hay polling ni recarga automática.

- **Comisión pura:** ventas del ciclo, tasa aplicada y comisión acumulada.
- **Salario fijo:** salario base, ventas del ciclo, los topes alcanzados con ✔, y una barra de progreso hacia el siguiente tope no alcanzado. El progreso se mide entre el tope anterior y el siguiente, no desde cero, para que la barra refleje lo que falta y no lo que ya se cobró.
- **Ciclos pendientes:** si tiene ciclos cerrados sin pagar, una línea por cada uno (máximo 3, el más reciente primero): *«Julio 2026 · $1.650.000 · pendiente»*.

Todo el bloque está sujeto a la regla de visibilidad; el acceso a **Mis pagos** no.

## Datos del negocio

Un desprendible que se firma y se entrega necesita decir de quién viene. Ajustes gana una tarjeta **Datos del negocio**, primera de la página, con tres campos nuevos guardados como `Setting`:

| Clave | Tipo | Uso |
|---|---|---|
| `business_name` | texto, máx. 100 | Encabezado del desprendible y del Excel |
| `business_nit` | texto, máx. 30 | Línea bajo el nombre en el desprendible |
| `business_logo_path` | ruta en el disco `public` | Logo del desprendible y del Excel |

La tarjeta se declara aparte de las que ya existen (precio de la gota, insumos designados) porque va a seguir creciendo con campos que no tienen que ver con nómina. Los tres son **opcionales**: sin nombre, el desprendible imprime "Aroma."; sin NIT, esa línea no se dibuja; sin logo, no se reserva el espacio.

**El logo se sube y se guarda como `supplies/`**: `$request->file('logo')->store('branding', 'public')`, borrando el archivo anterior al reemplazarlo, tal como hace `SupplyController`. Un botón *Quitar logo* borra el archivo y deja la clave en `null`.

**Solo `jpg`, `jpeg` y `png` — sin `webp`,** a diferencia de las imágenes de insumos. dompdf y PhpSpreadsheet no saben leer WebP: aceptarlo produciría un desprendible con un hueco donde debería ir el logo, y el usuario no tendría cómo saber por qué. El límite es de **1 MB**, no de 2 MB como en insumos, porque este archivo se incrusta en cada PDF que se genere.

**El formulario de Ajustes pasa a enviarse como `multipart`.** PHP no descompone el cuerpo de una petición `PATCH`, así que el envío se hace por `POST` con `_method: 'patch'` y `forceFormData`, que es la forma en que Inertia resuelve esto. La ruta `settings.update` no cambia.

`App\Support\Branding::current(): array` centraliza la lectura para que el PDF y el Excel no dupliquen la lógica:

```php
// ['name' => 'Perfumería Aroma', 'nit' => '901.234.567-8', 'logo' => 'data:image/png;base64,…' | null]
```

El logo se devuelve como **data URI en base64**, leído del disco. dompdf no descarga URLs remotas a menos que se le habilite `isRemoteEnabled`, y habilitarlo convertiría cualquier `<img>` de una plantilla en una petición saliente del servidor. Leer el archivo del disco evita esa superficie por completo y además funciona sin red.

## Exportables

Ninguna de las dos capacidades existe hoy: el proyecto no tiene librerías de PDF ni de Excel, y `resources/views` solo contiene `app.blade.php`.

### Desprendible (PDF)

**`barryvdh/laravel-dompdf`.** Es PHP puro: renderiza una vista Blade sin necesitar nada instalado en el servidor. La alternativa de mejor tipografía (Browsershot) exige Node y Chromium en producción, un costo de despliegue que un desprendible de nómina no justifica. dompdf no entiende flexbox ni grid, así que la vista se maqueta con tablas y estilos en línea, que es lo natural para este documento.

El **folio** es `DP-` seguido del id del pago rellenado a seis dígitos: `DP-000042`. Es un accesor del modelo, no una columna: derivado del id es único por construcción, no necesita secuencia propia, no tiene condición de carrera y no puede desincronizarse. Un pago anulado conserva su folio; si se vuelve a pagar el ciclo, el nuevo sale con folio propio, y así los dos papeles nunca se confunden.

```
┌──────────────────────────────────────────────────┐
│ [logo]  Perfumería Aroma  DESPRENDIBLE DE PAGO   │
│         NIT 901.234.567-8 Folio  DP-000042       │
│──────────────────────────────────────────────────│
│ Empleado   Juan Pérez        Ciclo  Julio 2026   │
│ Sucursal   Centro            Pagado  30/07/2026  │
│ Esquema    Salario fijo                          │
│──────────────────────────────────────────────────│
│ CONCEPTO                              VALOR      │
│ Salario base                     $ 1.400.000     │
│ Tope alcanzado — ventas ≥ $10.000.000 $ 100.000  │
│ Tope alcanzado — ventas ≥ $15.000.000 $ 150.000  │
│                          Calculado $ 1.650.000   │
│ Ajuste — Descuento por loción personal −$ 50.000 │
│──────────────────────────────────────────────────│
│ TOTAL PAGADO                     $ 1.600.000     │
│──────────────────────────────────────────────────│
│ Ventas del ciclo $ 15.000.000                    │
│ Registró: María Gómez     ___________________    │
│                            Firma del empleado    │
└──────────────────────────────────────────────────┘
```

El encabezado sale de `Branding::current()`. Los datos del negocio **no se congelan** en el pago, a diferencia del desglose: si cambias el NIT o el logo, reimprimir un desprendible viejo con los datos nuevos es lo correcto — sigue siendo el mismo negocio, y lo que tiene que quedar fijo es la plata, no el membrete.

Se arma con el `breakdown` congelado, no recalculando. La línea de *Ajuste* solo aparece si la diferencia no es cero. Un pago anulado imprime con marca de agua **ANULADO** y el motivo: se sigue pudiendo descargar porque el papel viejo ya circuló y hay que poder mostrar que quedó sin efecto.

Nombre del archivo: `desprendible-DP-000042.pdf`.

El Vendedor descarga los suyos; el Admin, los de todos.

### Informe (Excel)

**`maatwebsite/excel`.** Es lo que permite cumplir el requisito de fondo —que no sea una tabla cruda— porque da anchos de columna, formato de moneda, celdas combinadas, filas alternadas, panel congelado y configuración de impresión. Las alternativas livianas (openspout) escriben rápido pero casi no estilizan, que es justo lo que aquí importa.

Toma los mismos filtros que el Admin tiene puestos en el historial: vendedor, rango de ciclos e inclusión de anulados. Dos hojas:

**Hoja «Resumen»** — encabezado con el logo y el nombre del negocio (los mismos de `Branding::current()`, el logo insertado como `Drawing` anclado en la esquina), el rango del informe, quién lo generó y cuándo. Debajo, un consolidado con una fila por vendedor: ciclos pagados, ventas, salario base, comisiones, calculado, pagado, diferencia. Fila de totales en negrita con borde superior.

**Hoja «Detalle»** — una fila por pago: Folio · Vendedor · Ciclo · Esquema · Ventas · Base · Comisión · Calculado · Pagado · Diferencia · Justificación · Estado · Registró · Fecha.

Lo que lo separa de una tabla cruda:

- Encabezados con fondo de marca y texto blanco, congelados con `freezePane` bajo la fila de títulos.
- Filas alternadas y bordes suaves.
- Moneda en formato `"$" #,##0` alineada a la derecha; los negativos de la columna Diferencia en rojo.
- Anchos de columna fijados por contenido, no automáticos.
- Autofiltro sobre la fila de encabezados de «Detalle».
- **Listo para imprimir:** orientación horizontal, ajuste a una página de ancho, márgenes de 1 cm, la fila de encabezados repitiéndose en cada página (`setRowsToRepeatAtTopByStartAndEnd`) y el número de página al pie. Este último grupo es la diferencia entre un archivo que se comparte y uno que hay que arreglar antes de imprimir.

Nombre del archivo: `nomina-2026-01_2026-07.xlsx`, o `nomina-juan-perez-2026-07.xlsx` cuando hay un vendedor filtrado.

El informe es del dueño: Admin y Superadmin. El Vendedor no exporta.

## Rutas

Nombres de ruta en inglés, URLs en español, como el resto del proyecto.

```php
Route::get('/nomina',                          [PayrollController::class, 'index'])->name('payroll.index');
Route::get('/nomina/{user}/configuracion',     [CompensationProfileController::class, 'edit'])->name('compensation.edit');
Route::put('/nomina/{user}/configuracion',     [CompensationProfileController::class, 'update'])->name('compensation.update');
Route::post('/nomina/{user}/pagar',            [PayrollPaymentController::class, 'store'])->name('payroll-payments.store');

Route::get('/pagos',                           [PayrollPaymentController::class, 'index'])->name('payroll-payments.index');
Route::get('/pagos/exportar',                  [PayrollExportController::class, 'show'])->name('payroll-payments.export');
Route::get('/pagos/{payrollPayment}/desprendible', [PayStubController::class, 'show'])->name('payroll-payments.stub');
Route::patch('/pagos/{payrollPayment}/anular', [PayrollPaymentVoidController::class, 'update'])->name('payroll-payments.void');
```

`/pagos/exportar` se declara antes que las rutas con parámetro. Hoy no chocan (una tiene un segmento y las otras dos), pero el orden deja el archivo a salvo de que alguien agregue después un `/pagos/{payrollPayment}`.

Las acciones de un solo verbo van en controladores propios (`PayrollPaymentVoidController`, `PayStubController`, `PayrollExportController`), siguiendo a `UserStatusController` y `UserRestoreController`.

## Clases nuevas

| Capa | Clase | Responsabilidad |
|---|---|---|
| Support | `PayCycle` | Límites, etiqueta y estado de un ciclo `'YYYY-MM'` |
| Support | `Earnings` | Liquidación pura: perfil + ventas → total y desglose |
| Support | `Branding` | Nombre, NIT y logo del negocio, con el logo ya en data URI |
| Models | `CompensationProfile`, `CommissionTier`, `PayrollPayment` | |
| Controllers | `PayrollController`, `CompensationProfileController`, `PayrollPaymentController` | Pantallas de nómina, configuración e historial |
| Controllers | `PayrollPaymentVoidController`, `PayStubController`, `PayrollExportController` | Una acción cada uno |
| Actions | `SaveCompensationProfile` | Crea o actualiza el perfil y reemplaza sus topes en una transacción |
| Actions | `RegisterPayrollPayment` | Recalcula, valida que el ciclo esté cerrado y sin pago vigente, congela y guarda |
| Actions | `VoidPayrollPayment` | Marca la anulación con autor, fecha y motivo |
| Policies | `CompensationProfilePolicy`, `PayrollPaymentPolicy` | |
| Exports | `PayrollReportExport` (+ hojas `PayrollSummarySheet`, `PayrollDetailSheet`) | |
| Vistas Blade | `resources/views/pdf/pay-stub.blade.php` | |

Las Actions son operaciones de escritura y los cálculos de lectura viven en modelos o en `Support`, respetando la separación que ya sigue el proyecto.

## Validación

**Esquema de pago:**

- `type` obligatorio, dentro de `CompensationType`.
- Si es `comision`: `commission_rate` obligatorio, numérico, entre 0,01 y 100. `base_salary` se guarda en 0, `tier_type` en `null` y los topes se descartan.
- Si es `salario_fijo`: `base_salary` obligatorio, numérico, ≥ 0. `tier_type` opcional dentro de `CommissionType`.
  - `porcentual` → **exactamente un** tope, con `reward_value` entre 0,01 y 100.
  - `fijo` → entre 1 y 10 topes, con `reward_value` ≥ 1.
  - `null` → sin topes.
- `threshold_amount` ≥ 1 y **distinto entre topes**: dos topes iguales con premios distintos no tienen una lectura correcta.
- El usuario del parámetro debe ser un **Vendedor no eliminado**; cualquier otro rol responde 404.

**Pago:**

- `cycle` con formato `YYYY-MM` y **cerrado**. Un ciclo en curso o futuro se rechaza con *«Solo puedes liquidar un ciclo que ya cerró.»*
- El vendedor debe tener perfil. Sin perfil no hay nada que liquidar.
- No puede existir ya un pago vigente para ese vendedor y ciclo — verificado dentro de la transacción, no antes de ella.
- `paid_amount` obligatorio, numérico, entre 0 y 99.999.999,99. El tope superior es un guardia contra el cero de más al escribir, no un límite de negocio.
- `note` obligatorio si `paid_amount ≠ calculated_amount`, máximo 500 caracteres.
- `paid_at` **no es un campo del formulario**: lo pone el servidor con el instante del registro. No se puede antedatar un pago, porque una fecha de pago editable convierte el historial en algo que no sirve para probar cuándo se pagó.

**Anulación:** `void_reason` obligatorio, máximo 500. Un pago ya anulado no se puede volver a anular.

## Permisos

`CompensationProfilePolicy` y `PayrollPaymentPolicy`, espejo de `CategoryPolicy` (`Role::level() >= 20`):

| Acción | Quién |
|---|---|
| Ver la nómina, configurar esquemas, liquidar, anular, exportar | Admin, Superadmin |
| Ver el historial | Todos — el alcance lo acota el controlador por rol |
| Descargar un desprendible | Admin y Superadmin cualquiera; el Vendedor solo los suyos |

Claves nuevas en el mapa `can` de `HandleInertiaRequests`: `viewPayroll` y `viewPayrollPayments`.

En el sidebar, ambas entradas van al grupo **Finanzas**, junto a Gastos: *Nómina* (icono `HandCoins`, solo con `viewPayroll`) y *Pagos* / *Mis pagos* (icono `ReceiptText`).

## Pruebas

Además de las que exija cada tarea:

- **Cálculo (unitarias, sin base de datos):** comisión pura; tope porcentual sobre el excedente; tope porcentual con ventas por debajo del tope (comisión 0, sin línea); **topes fijos acumulables — el caso 10M→$100.000 y 15M→$150.000 con ventas de $15.000.000 paga $250.000**; salario fijo sin topes; ventas en cero; topes escritos en desorden que se aplican ordenados.
- **Ciclo (unitaria):** una venta a las 11:50 p.m. del 31 de julio en Bogotá cuenta en julio y no en agosto. Esta prueba es la que fija la decisión de huso.
- **Corte:** liquidar el mes en curso se rechaza; el mismo ciclo se liquida sin problema una vez cerrado.
- **Un pago por ciclo:** el segundo pago del mismo ciclo se rechaza; tras anular el primero, se permite.
- **Congelado:** cambiar el esquema o los topes después de pagar no altera el pago anterior ni su desprendible.
- **Base de comisión:** una venta con recargo comisiona sobre el `subtotal` y no sobre el `total`.
- **Ajuste:** una diferencia distinta de cero sin justificación se rechaza; con justificación se guarda y la diferencia se deriva correctamente en ambos signos.
- **Ciclos atrasados:** tres meses cerrados sin pagar aparecen en el aviso; anular un pago devuelve ese ciclo al aviso.
- **Visibilidad:** con el interruptor global apagado el dashboard manda `earnings => null`; con el global encendido y el del perfil apagado, también; con ambos encendidos llegan los datos.
- **Alcance del historial:** un vendedor solo ve sus pagos, y pedir el desprendible de otro responde 403.
- **Exportables:** el desprendible responde 200 con `content-type: application/pdf`; el de un pago anulado incluye el motivo; el Excel responde 200 con el content-type de xlsx y respeta los filtros aplicados.
- **Datos del negocio:** guardar el nombre y el NIT los deja disponibles en `Branding::current()`; subir un logo lo guarda en `branding/` del disco `public`; reemplazarlo borra el archivo anterior y *Quitar logo* deja la clave en `null`; un `webp` se rechaza en validación; y con los tres campos vacíos el desprendible se sigue generando.
- **Permisos:** un vendedor recibe 403 en `/nomina`, en la configuración de esquemas y en la exportación.
- **Vendedores inactivos:** un vendedor desactivado a mitad de ciclo sigue apareciendo en la nómina de ese ciclo.

## Dependencias nuevas

```
composer require barryvdh/laravel-dompdf maatwebsite/excel
```

`maatwebsite/excel` arrastra PhpSpreadsheet, que exige las extensiones `ext-zip` y `ext-xml`. Ambas vienen habilitadas en las instalaciones estándar de PHP 8.3, pero conviene confirmarlo en el servidor antes de desplegar.

## Fuera de alcance

- **Productos terminados y comisión por producto.** Es Fase 6. Ver la hoja de ruta.
- **Prorratear el salario de quien entró o salió a mitad de mes.** Es Fase 7. Mientras tanto ese caso se resuelve con el ajuste de monto y su justificación.
- **Pagos parciales o abonos.** Un ciclo se paga completo, de una vez.
- **Editar un pago.** Se anula y se vuelve a pagar.
- **Registrar la nómina como `Expense`.** Duplicaría el gasto si además se anota a mano en Gastos. La nómina es su propio libro.
- **Comisión para Admin o Superadmin.** El esquema aplica solo a Vendedores.
- **Prestaciones sociales, seguridad social y retenciones.** Esto liquida lo que el negocio le paga al vendedor, no una nómina legal completa.
- **Notificar al vendedor cuando le pagan.** No hay capa de notificaciones en el sistema.
- **Usar el nombre y el logo del negocio en la interfaz.** El sidebar y la pantalla de acceso siguen con "Aroma." y su mosaico de la letra A. Los campos nuevos son para los documentos que salen del sistema; llevarlos al armazón de la aplicación toca el layout entero y es una decisión de marca aparte.

## Hoja de ruta

| Fase | Contenido |
|---|---|
| **6** | **Productos terminados.** Perfumes originales, splashes y demás que se venden como unidad completa: precio propio, sin envase, sin consumo de alcohol, inventariados por unidades. Toca catálogo, stock, movimientos, POS, `RegisterSale` y `SaleItem`. Incluye la **comisión por producto**, con productos que comisionan y productos que no, entrando al desglose de nómina como un concepto más. |
| **7** | **Prorrateo por días trabajados.** Salario proporcional para quien entra o sale a mitad de mes. Exige fecha de ingreso y calendario de días hábiles de Colombia. |

El orden importa poco al revés: la nómina de Fase 5 funciona completa desde el primer día porque hoy el 100% de las ventas son decantados. Cuando Fase 6 entre, los pagos anteriores conservan su desglose y los nuevos empiezan a incluir la línea de productos.
