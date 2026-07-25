# Fase 3 — Ventas (POS), Arqueo de Caja e Insumos

**Fecha:** 2026-07-25
**Estado:** En revisión
**Fase previa:** Fase 2 fijó sucursales, catálogo de extractos (perfumes con UUID), inventario de onzas por sucursal con auditoría inmutable (`inventory_items`/`inventory_logs`, patrón `Action` + `lockForUpdate`), gastos, políticas por rol, props Inertia con gates `can`, componentes de UI y helpers de formato. Esta fase reutiliza todo eso.

## Objetivo

Construir el punto de venta (POS) que usarán los vendedores, el arqueo de caja por turnos, y un stock unificado de insumos (envases, alcohol, feromonas, otros). Una venta arma un carrito de líneas (envase + extracto + feromonas), calcula el precio según la categoría del extracto, descuenta automáticamente todo el stock involucrado de la sucursal del turno, y queda asociada al turno abierto del vendedor. El sistema registra onzas de forma manual pero deja el asiento para recibirlas en el futuro desde una gramera digital.

## Decisiones de diseño (confirmadas en brainstorming)

1. **Carrito multi-línea.** Una venta tiene varias líneas; cada línea es un envase + un extracto + feromonas opcionales. El total es la suma de las líneas.
2. **Precio por línea** = `onzas × categoría.price_per_oz` + `envase.price` + `gotas × pheromone_price_per_drop`.
   - El **precio por onza vive en la categoría** del extracto (Diseñador, Nicho… extensible), no en el perfume.
   - El **envase** puede tener precio propio (lujo) o `0` (estándar). Si tiene, se suma.
   - Las **feromonas se cobran por gota** (default `$500`, configurable en Ajustes), no con checkbox.
   - El **alcohol** solo rellena y **no se cobra**.
3. **Insumos unificados.** Un solo catálogo `Supply` con `type` (Envase/Alcohol/Feromona/Otro) y `unit` (unidad/litro/ml/gota/gramo). Los envases son insumos tipo Envase con `price`, `capacity_ml` e `image_path`. Stock por sucursal en la unidad de cada insumo.
4. **Descuento automático total al vender** (todo en una transacción atómica, con un movimiento inmutable por cada stock tocado):
   - Extracto: `−onzas` de su stock en oz.
   - Envase: `−1 unidad` por línea.
   - Alcohol (relleno): `−max(0, capacity_ml − onzas×29.5735)` sumado por venta, convertido a la unidad del alcohol.
   - Feromona: `−gotas` (1:1).
5. **La venta nunca bloquea.** Si un componente supera el stock del sistema, el POS muestra una alerta (invitación a reabastecer) con **Continuar / Cancelar**. Si se continúa, el stock puede quedar **negativo**, mostrado en rojo como faltante. Razón: la carga manual/gramera no es exacta y el físico puede diferir del sistema.
6. **Ajuste de stock (Admin/Super).** Además de "Reabastecer" (sumar, los tres roles), Admin/Super pueden **"Ajustar"**: fijar la cantidad real con un motivo obligatorio (reconciliar físico vs sistema, mermas). Aplica a extractos e insumos. Escribe un movimiento inmutable.
7. **Arqueo completo de caja.** El turno abre con un fondo inicial; al cerrar, el vendedor declara el conteo físico y el sistema calcula la diferencia contra `fondo + ventas`. Se guarda un snapshot del informe.
8. **Snapshots de precio** en cada `sale_item` (`price_per_oz`, `container_price`, `pheromone_price_per_drop`, `line_total`): los tickets viejos no cambian si mañana cambia el catálogo.
9. **Gancho de gramera (ítem 3 de la consigna).** `sale_items.ounce_source` (`manual` hoy, `scale` futuro). `RegisterSale` recibe las onzas por parámetro sin importar el origen; un futuro endpoint de gramera reutiliza la misma Action. La API real queda fuera de alcance.
10. **Alcohol/feromona designados en Ajustes.** Como puede haber varios, se elige en Ajustes cuál es el alcohol de relleno y cuál la feromona activos (`alcohol_supply_id`, `pheromone_supply_id`). Si no están designados, ese descuento simplemente no ocurre.
11. **Quién opera el POS.** Cualquier usuario activo con sucursal asignada (Vendedor principalmente; Admin/Super con sucursal también) puede abrir/cerrar turno y vender. Catálogos y Ajustes quedan para Admin/Super.

## Modelo de datos

Migraciones nuevas (timestamps posteriores a `2026_07_24_120600`), en este orden:

| Tabla | Campos | Notas |
|---|---|---|
| **categories** | `id`, `name` (unique), `price_per_oz` decimal(12,2) default 0, `is_active` bool default true, `deleted_at`, timestamps | Categorías de loción; aquí vive la tarifa $/oz |
| **perfumes** (columna nueva) | `category_id?` FK → categories (`nullOnDelete`), index, `after('description')` | Obligatorio en el form; nullable en BD por filas existentes |
| **supplies** | `id`, `type` (string/enum SupplyType), `unit` (string/enum SupplyUnit), `name`, `price?` decimal(12,2), `capacity_ml?` unsignedInteger, `image_path?`, `is_active` bool default true, `deleted_at`, timestamps | Catálogo unificado de insumos. `price`/`capacity_ml`/`image_path` solo aplican a Envase |
| **supply_inventory_items** | `id`, `branch_id` FK, `supply_id` FK, `quantity` decimal(12,3) default 0, timestamps, **unique(branch_id, supply_id)** | Stock de insumos por sucursal, en la unidad del insumo |
| **supply_inventory_logs** | `id`, `supply_inventory_item_id` FK, `user_id` FK (`nullOnDelete`), `quantity_before` decimal(12,3), `quantity_after` decimal(12,3), `note?`, timestamps | Auditoría inmutable, espejo de `inventory_logs` |
| **settings** | `id`, `key` (string, unique), `value?` (string), timestamps | Clave-valor. Semillas: `pheromone_price_per_drop=500`, `alcohol_supply_id`, `pheromone_supply_id` |
| **shifts** | `id`, `uuid` (auto, unique), `user_id` FK, `branch_id` FK, `opened_at`, `closed_at?`, `opening_float` decimal(12,2) default 0, `counted_amount?` decimal(12,2), `sales_total?` decimal(12,2), `sales_count?` unsignedInteger, `difference?` decimal(12,2), `note?` text, timestamps, index(user_id, closed_at) | Turno/arqueo. Abierto/cerrado según `closed_at`. Un turno abierto por usuario |
| **sales** | `id`, `uuid` (auto, unique, nº ticket), `shift_id` FK, `user_id` FK, `branch_id` FK, `total` decimal(12,2), timestamps | Sucursal heredada del turno |
| **sale_items** | `id`, `sale_id` FK (cascade), `container_id` FK → supplies, `perfume_id` FK, `ounces` decimal(10,2), `pheromone_drops` unsignedInteger default 0, `price_per_oz` decimal(12,2), `container_price` decimal(12,2), `pheromone_price_per_drop` decimal(12,2), `line_total` decimal(12,2), `ounce_source` (string/enum, default `manual`), timestamps | `container_id` referencia un `Supply` tipo Envase. Snapshots de precio |

- `inventory_items`/`inventory_logs` de Fase 2 (extractos, en oz) **no cambian**; se les agrega solo la operación de ajuste.
- Los movimientos (extractos e insumos) son **inmutables**: no hay edición ni borrado.
- `uuid` auto en `Shift` y `Sale` vía `booted()`/`static::creating` (patrón `Perfume`).

## Enums nuevos (`App\Enums`, patrón de `Role`/`ExpenseCategory`)

- **`SupplyType: string`** — `Container` ('envase'), `Alcohol`, `Pheromone` ('feromona'), `Other` ('otro'). Métodos `label()`, `tone()`, `options()`.
- **`SupplyUnit: string`** — `Unit` ('unidad'), `Liter` ('litro'), `Milliliter` ('ml'), `Drop` ('gota'), `Gram` ('gramo'), `Ounce` ('oz'). Métodos `label()`, `abbr()`, `options()`.
- **`OunceSource: string`** — `Manual`, `Scale`. Método `label()`.

## Cálculo de precio y descuento de stock

**Constantes:** `OZ_IN_ML = 29.5735`.

**Precio de línea** (recalculado en el servidor al cobrar, nunca se confía en el cliente):
```
price_per_oz  = category.price_per_oz            (de la categoría del extracto)
container_price = supply(envase).price ?? 0
line_total = round(ounces × price_per_oz + container_price + drops × pheromone_price_per_drop, 2)
sale.total = Σ line_total
```

**`RegisterSale` (Action, una sola `DB::transaction` con `lockForUpdate`):**
1. Resuelve el turno abierto del actor (el POS ya lo exige). Genera `uuid` de ticket.
2. **Extractos:** agrega onzas por `perfume_id` (por si se repite en el carrito). Bloquea/`firstOrCreate` el `inventory_item`, `after = before − Σonzas` (puede ser negativo), guarda, escribe `inventory_log` (`note: "Venta {uuid}"`).
3. **Envases:** agrega unidades por `container_id`. Bloquea el `supply_inventory_item`, `after = before − Σunidades`, guarda, log.
4. **Alcohol:** `fill_ml = Σ max(0, capacity_ml − onzas×OZ_IN_ML)`. Si `alcohol_supply_id` está designado, convierte `fill_ml` a la unidad del insumo (`Liter→/1000`, `Milliliter→×1`, otra→se omite), bloquea su item, decrementa, log.
5. **Feromonas:** `drops = Σ pheromone_drops`. Si `pheromone_supply_id` designado y `drops>0`, bloquea su item, decrementa (unidad Gota, 1:1), log.
6. Crea `sale` + `sale_items` con los snapshots y `ounce_source`.
7. Devuelve la venta y la lista de componentes que quedaron `≤ 0` / negativos, para que el POS avise ("Revisá el stock de X").

Ningún paso bloquea por faltante. La alerta previa es una guarda de UX en el cliente; el servidor siempre registra.

**`AdjustInventory` / `AdjustSupplyInventory` (Actions, Admin/Super):** en transacción con lock, fijan la **cantidad real** (valor absoluto) del item, escriben un movimiento con `note = motivo`. Permiten bajar (mermas/reconciliación).

**`OpenShift` (Action):** impide un segundo turno abierto del mismo usuario (verificación dentro de la transacción). Setea `opened_at`, `opening_float`.

**`CloseShift` (Action):** snapshot `sales_count`/`sales_total` de las ventas del turno; `difference = counted_amount − (opening_float + sales_total)`; setea `closed_at`. No permite cerrar dos veces ni un turno ajeno.

## Backend (convenciones de Fase 1/2)

`#[Fillable]`, `casts()`, `SoftDeletes` donde corresponde, `scopeActive`, Inertia `->through()`, `paginate(15)`, flash `->with('success', …)`, integridad como `ValidationException::withMessages`.

### Modelos
`Category`, `Supply`, `SupplyInventoryItem`, `SupplyInventoryLog`, `Setting` (con helper cacheado `get(key, default)` / `set(key, value)`), `Shift`, `Sale`, `SaleItem`. `Perfume` gana `belongsTo(Category)`.
- Casts: montos/onzas → `decimal:2`; `quantity` de insumos → `decimal:3`; `type`/`unit`/`ounce_source` a sus enums; `opened_at`/`closed_at` → datetime.
- Relaciones: `Category hasMany perfumes`; `Supply hasMany supplyInventoryItems`; `Shift belongsTo user/branch, hasMany sales`; `Sale belongsTo shift/user/branch, hasMany items`; `SaleItem belongsTo sale, container(Supply, 'container_id'), perfume`.

### Controladores
- **Resourceful:** `CategoryController`, `SupplyController` (index/create/store/edit/update/destroy). `SupplyController` maneja subida/reemplazo/borrado de imagen.
- `SettingController@edit/update` — Ajustes.
- `PosController@index` — pantalla de venta: si no hay turno abierto renderiza el panel "Abrir turno"; si lo hay, el POS con el turno y el catálogo (envases con unidades disponibles + miniatura + precio + capacidad, categorías con $/oz, perfumes con categoría y oz disponibles, precio por gota, y stock de alcohol/feromona designados).
- `SaleController@store` — invoca `RegisterSale`; flashea el ticket y los avisos de negativos.
- `ShiftController@index/show`, `@open` (abrir), `@close` (cerrar).
- **Stock:** `InventoryController@index` (extractos, ya existe) + `SupplyInventoryController@index` (`/stock/insumos`).
- **Reabastecer:** `InventoryRestockController` (extractos, ya existe) + `SupplyRestockController@store`.
- **Ajustar:** `InventoryAdjustmentController@store` + `SupplyInventoryAdjustmentController@store`.
- **Movimientos:** `InventoryLogController@index` (extractos, ya existe) + `SupplyInventoryLogController@index`.

### FormRequests
- `Store/UpdateCategoryRequest` — `name` único, `price_per_oz` ≥ 0.
- `Store/UpdateSupplyRequest` — `type` (`Rule::enum`), `unit` (`Rule::enum`), `name`; condicional para Envase: `capacity_ml` requerido > 0 y `price` ≥ 0; `image` nullable (`image`, `mimes:jpg,jpeg,png,webp`, `max:2048`).
- `UpdateSettingRequest` — `pheromone_price_per_drop` ≥ 0; `alcohol_supply_id`/`pheromone_supply_id` nullable (exists en supplies del tipo correcto).
- `OpenShiftRequest` — `opening_float` ≥ 0.
- `CloseShiftRequest` — `counted_amount` ≥ 0, `note?`.
- `StoreSaleRequest` — `items` array ≥ 1; por línea: `container_id` (exists, activo, tipo Envase), `perfume_id` (exists, activo), `ounces` > 0 decimal(0,2), `pheromone_drops` ≥ 0 int. `branch_id` se toma del turno abierto del actor (no del cliente).
- `RestockSupplyRequest` — `supply_id` activo, `quantity` > 0; sucursal forzada para Vendedor (patrón de `RestockInventoryRequest`).
- `Adjust*Request` (extracto e insumo) — `quantity` ≥ 0 (nueva cantidad absoluta), `reason` requerido.

### Policies (registradas en `AppServiceProvider::boot`)
- `CategoryPolicy`, `SupplyPolicy`, `SettingPolicy` → `viewAny`/`create`/`update`/`delete` para Super+Admin.
- `ShiftPolicy` → `open`/`close`/`viewOwn` para quien tenga sucursal; `viewAny` para Super+Admin.
- `SalePolicy` → `create` para quien tenga turno abierto; `viewAny` Super+Admin.
- `SupplyInventoryItemPolicy` → `viewAny` y `restock` para los tres roles (Vendedor limitado a su sucursal); `adjust` **solo Super+Admin**.
- Extender `InventoryItemPolicy` con `adjust` (**solo Super+Admin**).

### Matriz de acceso

| Acción | Superadmin | Admin | Vendedor |
|---|:--:|:--:|:--:|
| Categorías / Insumos (CRUD) | ✅ | ✅ | — |
| Ajustes (feromonas, designar alcohol/feromona) | ✅ | ✅ | — |
| Ver Stock (extractos e insumos) | ✅ (todas) | ✅ (todas) | ✅ (su sucursal) |
| Reabastecer (sumar) | ✅ | ✅ | ✅ (su sucursal) |
| Ajustar / merma (fijar cantidad) | ✅ | ✅ | — |
| Abrir/cerrar turno, Vender (POS) | ✅ (con sucursal) | ✅ (con sucursal) | ✅ (su sucursal) |
| Ver turnos | ✅ (todos) | ✅ (todos) | ✅ (propios) |
| Movimientos (extractos e insumos) | ✅ | — | — |

### Rutas (español, dentro de `middleware('auth')`)
- `/categorias` → `categories.{index,create,store,edit,update,destroy}`
- `/insumos` → `supplies.{index,create,store,edit,update,destroy}`
- `/ajustes` → `settings.edit` / `settings.update`
- `/ventas` → `pos.index`; `/ventas` (POST) → `sales.store`
- `/turnos` → `shifts.index`; `/turnos/{shift}` → `shifts.show`; `/turnos/abrir` (POST) → `shifts.open`; `/turnos/{shift}/cerrar` (PATCH) → `shifts.close`
- `/stock/insumos` → `supply-inventory.index`; `/stock/insumos/reabastecer` (POST) → `supply-inventory.restock`; `/stock/insumos/ajustar` (POST) → `supply-inventory.adjust`; `/stock/insumos/movimientos` → `supply-inventory-logs.index`
- `/stock/ajustar` (POST) → `inventory.adjust` (extractos)

## Frontend (React 18 / Inertia / Tailwind v4)

Reutiliza `AppLayout`, `PageHeader`, `StatCard`, `EmptyState`, badges, `ConfirmDialog`, `DataTable/*`, `ui/*`, tokens y Poppins.

### Props compartidas (`HandleInertiaRequests`)
Agregar a `auth.user.can`: `manageCategories`, `manageSupplies`, `viewSettings`, `operatePos` (tiene sucursal), `viewShifts`, `adjustStock`. Exponer también `openShiftUuid` (o null) para el badge del POS.

### Sidebar (`AppSidebar`)
- **Ventas** (nuevo): Ventas (`/ventas`), Turnos (`/turnos`) *(gated `operatePos`/`viewShifts`)*.
- **Inventario:** Perfumes, Categorías *(gated)*, Insumos *(gated)*, Stock, Movimientos *(Superadmin)*.
- **Administración:** Usuarios, Sucursales, Ajustes *(gated)*.
- **Finanzas:** Gastos.
- **Próximamente:** Clientes (se quita "Ventas" de la lista).

### Pantallas
- **POS (`/ventas`, `Pos/Index.jsx`):**
  - *Sin turno:* tarjeta "Abrir turno" (input fondo inicial) → `shifts.open`.
  - *Con turno:* cabecera con datos del turno (abierto hace X, ventas y total acumulado) + "Cerrar turno". Dos columnas:
    - **Constructor de línea:** elegir envase (miniatura + capacidad `ml (≈ oz)` + precio si es lujo + unidades disponibles; avisa si 0), elegir extracto (buscable; muestra categoría, $/oz y oz disponibles), input **onzas** (autofocus, decimal, prefill = capacidad en oz, editable), input **gotas de feromonas** (0 = sin), y total de línea **en vivo**. "Agregar al carrito".
    - **Carrito:** líneas con su total, quitar línea, **total general en vivo**, "Cobrar".
  - **Al cobrar:** el cliente detecta con el stock cargado si alguna línea supera existencias (extracto/envase, y alcohol/feromona si hay datos). Si hay faltante → **`StockWarningDialog`** listando qué no tiene existencias en el sistema, con **Continuar venta / Cancelar**. Al continuar (o si no hay faltante) → una sola llamada atómica `sales.store`. Respuesta: toast con el ticket + avisos de negativos; limpia carrito y refresca stock.
  - Todo el cálculo del carrito es **cliente** (rápido/reactivo); el servidor recalcula y snapshotea.
- **Cerrar turno (`CloseShiftDialog`):** muestra esperado (`fondo + ventas`), input **conteo físico**, **diferencia en vivo** (sobrante/faltante), nota, confirmar → `shifts.close`.
- **Turnos (`/turnos`, `Shifts/Index.jsx` + `Shifts/Show.jsx`):** lista (Vendedor: propios; Admin/Super: todos con filtro de sucursal) con fecha, usuario, sucursal, estado, ventas, facturado, contado, diferencia. Detalle = **informe/arqueo** del turno con sus ventas y desglose por línea.
- **Stock con pestañas "Extractos | Insumos"** (dos rutas hermanas, selector de sucursal compartido):
  - *Extractos* (`/stock`, ya existe) + acción **Ajustar** (Admin/Super).
  - *Insumos* (`/stock/insumos`, `SupplyInventory/Index.jsx`): `StatCard`s (tipos, unidades bajas/sin stock), filtro por tipo, tabla con miniatura (envases) + nombre + tipo + cantidad + unidad + **Reabastecer** y **Ajustar** (Admin/Super). Negativos en rojo.
- **Insumos catálogo (`/insumos`, `Supplies/{Index,Create,Edit}.jsx` + `SupplyForm`):** tipo, unidad, nombre; para Envase: capacidad ml, precio ("0 = sin cargo") e **imagen** (`useForm` con `forceFormData`, preview).
- **Categorías (`/categorias`, `Categories/{Index,Create,Edit}.jsx` + `CategoryForm`):** nombre, $/oz.
- **Ajustes (`/ajustes`, `Settings/Edit.jsx`):** feromonas $/gota; selects para designar alcohol y feromona de consumo.
- **Perfumes:** `PerfumeForm` gana selector **Categoría** (obligatorio); `PerfumeController@create/edit` pasa `categoryOptions`.
- **Movimientos:** pestaña "Insumos" (Superadmin) sobre `supply_inventory_logs`, en paridad con extractos.

### Componentes nuevos
`SupplyForm`, `CategoryForm`, `RestockSupplyDialog`, `AdjustStockDialog` (reutilizable extractos/insumos), `OpenShiftDialog`/panel, `CloseShiftDialog`, `StockWarningDialog`, `PosLineBuilder`, `PosCart`, `SupplyImage` (miniatura con fallback).

### Helpers (`@/lib/format`)
Agregar `OZ_IN_ML = 29.5735`, `ozToMl`, `mlToOz`, `formatMl` ("60 ml (≈ 2.03 oz)") y formato de cantidad por unidad de insumo (`formatQuantity(value, unit)`). `formatCurrency`/`formatOunces` ya existen.

## Testing y seeders

- **Pest feature tests** por módulo:
  - Categorías / Insumos: CRUD + policy (Vendedor 403); Insumo Envase con imagen (subida/reemplazo/borrado); validación condicional de capacity/price.
  - Ajustes: solo Super/Admin; validación de $/gota y de que alcohol/feromona designados sean del tipo correcto.
  - Turnos: abrir (crea, bloquea segundo abierto, exige sucursal); cerrar (snapshot totales, `difference`, no cerrar dos veces ni ajeno; no vender tras cerrar).
  - `RegisterSale`: precio de línea = `oz×$/oz + envase + gotas×$/gota`; total; descuenta extracto, envase, alcohol (con conversión de unidad) y feromona; **no bloquea** y deja stock negativo; agrega mismo perfume/envase repetido; escribe un log por stock tocado; snapshots; `ounce_source=manual`; omite alcohol/feromona si no están designados.
  - Ajuste (extracto e insumo): fija cantidad, permite bajar, exige motivo, escribe log; policy (Vendedor 403).
  - Reabastecer insumo: suma en la unidad + log; sucursal forzada al Vendedor.
  - Visibilidad de turnos y movimientos por rol.
- **DemoSeeder (solo local):** categorías (Diseñador y Nicho con distinto $/oz); supplies (envases 60ml y 100ml en `price 0`, un "Lujo 100ml" con precio, todos con `capacity_ml`; un Alcohol en litros; una Feromona en gotas); designar `alcohol_supply_id`/`pheromone_supply_id` y `pheromone_price_per_drop=500`; asignar categoría a los perfumes; sembrar stock de insumos en la sucursal demo; un turno abierto con un par de ventas de ejemplo para el vendedor. Producción sigue sembrando solo el Superadmin.
- **Setup:** agregar `php artisan storage:link` para servir las imágenes de insumos desde el disco público.

## Fuera de alcance (Fase 3)

- API real de gramera digital (solo queda el asiento `ounce_source` + la Action parametrizada).
- Stock automático de otros insumos más allá de alcohol/envase/feromona.
- Medios de pago, anulación/devolución de ventas, reimpresión de tickets.
- Tarjetas de ventas/turnos en el Dashboard; reportes o exportaciones.
- Módulo de Clientes (sigue en "Próximamente").
