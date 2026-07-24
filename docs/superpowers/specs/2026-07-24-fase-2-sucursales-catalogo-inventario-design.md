# Fase 2 — Sucursales, Catálogo (Extractos e Insumos) e Inventario

**Fecha:** 2026-07-24
**Estado:** Aprobado — listo para plan de implementación
**Fase previa:** Fase 1 fijó tokens de diseño, roles (`Superadmin`/`Admin`/`Vendedor`), políticas, FormRequests, layout Inertia y componentes de UI que esta fase reutiliza.

## Objetivo

Construir el núcleo del negocio de la perfumería: sucursales, un catálogo global de extractos (perfumes) con UUID automático, el inventario de onzas por sucursal con auditoría de cada movimiento, y un registro de gastos/otros insumos por sucursal. Todo respetando las convenciones establecidas en la Fase 1.

## Decisiones de diseño (confirmadas)

1. **Accesos:** Superadmin y Admin gestionan catálogo (sucursales, perfumes) y gastos. El Vendedor puede **ver el stock y cargar reabastecimientos** (sumar onzas). Los movimientos de inventario (`inventory_logs`) son visibles **solo para el Superadmin**.
2. **Sucursal por usuario:** cada usuario tiene una sucursal asignada (`branch_id`, nullable). Las operaciones toman por defecto la sucursal del usuario; Admin/Super pueden cambiarla, el Vendedor queda **fijado a la suya**.
3. **Gastos:** ledger financiero por sucursal con `amount` + `category` + `quantity` opcional.
4. **Reabastecimiento:** controlador de acción única + transacción con `lockForUpdate`, para que el `inventory_log` quede atómico y legible junto al movimiento (coherente con `UserStatusController`/`UserRestoreController` de Fase 1). No se usan eventos de modelo para el logueo.
5. **UUID de perfume:** columna `uuid` única generada en `Perfume::booted()` (`static::creating`). El route model binding sigue por `id` (consistente con `User`); el UUID se muestra como "código" de la loción.

## Modelo de datos

| Tabla | Campos | Notas |
|---|---|---|
| **branches** | `id`, `name`, `address?`, `phone?`, `is_active` (bool, default true), `deleted_at`, timestamps | Sucursales |
| **users** (columna nueva) | `branch_id?` FK → branches, `nullOnDelete`, index, `after('is_active')` | Asignación de sucursal |
| **perfumes** | `id`, `uuid` (string, unique, auto), `name`, `description?` (text), `is_active` (bool, default true), `deleted_at`, timestamps | Catálogo global de extractos |
| **inventory_items** | `id`, `branch_id` FK, `perfume_id` FK, `quantity_oz` decimal(10,2) default 0, timestamps, **unique(branch_id, perfume_id)** | Stock de un extracto en una sucursal |
| **inventory_logs** | `id`, `inventory_item_id` FK, `user_id` FK (`nullOnDelete`), `quantity_before` decimal(10,2), `quantity_after` decimal(10,2), `note?`, timestamps | Auditoría inmutable de cada movimiento |
| **expenses** | `id`, `branch_id` FK, `user_id` FK (`nullOnDelete`), `category` (string, enum), `concept`, `amount` decimal(12,2), `quantity?` decimal(10,2), `unit?`, `spent_at` date, `deleted_at`, timestamps | Gastos / otros insumos |

- Perfumes e insumos son **globales**; el inventario es **por sucursal**. Un `inventory_item` se crea con `firstOrCreate` en el primer reabastecimiento (arranca en 0 oz, sin log).
- Los `inventory_logs` son inmutables: no hay edición ni borrado.
- Orden de migraciones (timestamps posteriores a `2026_07_23_120000`): `branches` → `add_branch_id_to_users` → `perfumes` → `inventory_items` → `inventory_logs` → `expenses`.

## Enums nuevos

- **`ExpenseCategory: string`** — casos iniciales: `Alcohol`, `Feromonas`, `Insumo`, `General` (extensible). Métodos `label()`, `tone()`, `options()` siguiendo el patrón de `App\Enums\Role`.

## Backend

Siguiendo las convenciones de Fase 1 (`#[Fillable]`/`#[Hidden]`, `casts()`, `SoftDeletes`, `scopeActive`, Inertia `->through()`, `paginate(15)`, flash `->with('success', …)`, integridad como `ValidationException::withMessages`).

### Modelos
`Branch`, `Perfume`, `InventoryItem`, `InventoryLog`, `Expense`.
- Casts: `quantity_oz`/`quantity_before`/`quantity_after`/`amount`/`quantity` → `decimal:2`; `is_active` → bool; `category` → `ExpenseCategory::class`; `spent_at` → date.
- Relaciones: `Branch hasMany users/inventoryItems/expenses`; `Perfume hasMany inventoryItems`; `InventoryItem belongsTo branch/perfume, hasMany logs`; `InventoryLog belongsTo inventoryItem/user`; `Expense belongsTo branch/user`; `User belongsTo branch`.
- `Perfume::booted()` genera `uuid` en `creating`.

### Controladores
- **Resourceful:** `BranchController`, `PerfumeController`, `ExpenseController` (`index`, `create`, `store`, `edit`, `update`, `destroy`).
- `InventoryController@index` — pantalla Stock (selector de sucursal; Vendedor fijo a la suya).
- `InventoryLogController@index` — movimientos (solo Superadmin).
- **Acción única:** `InventoryRestockController@store` — en transacción con `lockForUpdate`: `firstOrCreate` del item, lee `quantity_before`, suma onzas, guarda, escribe el `InventoryLog`.

### FormRequests
- `StoreBranchRequest` / `UpdateBranchRequest`.
- `StorePerfumeRequest` / `UpdatePerfumeRequest`.
- `RestockInventoryRequest` — `perfume_id` (exists + activo), `ounces` (numérico > 0, decimal 2). `branch_id`: para Vendedor se **fuerza** a su `branch_id` en `prepareForValidation`; Admin/Super lo eligen (exists + activo).
- `StoreExpenseRequest` / `UpdateExpenseRequest` — `branch_id`, `category` (`Rule::in` de `ExpenseCategory`), `concept`, `amount` (> 0), `quantity?` (> 0), `unit?`, `spent_at` (date, default hoy).

### Policies (registradas en `AppServiceProvider::boot`)
- `BranchPolicy`, `PerfumePolicy`, `ExpensePolicy` → `viewAny`/`create`/`update`/`delete` para Super+Admin.
- `InventoryItemPolicy` → `viewAny` y `restock` para los tres roles (Vendedor limitado a su sucursal); `viewLogs` → **solo Superadmin**.

### Matriz de acceso

| Acción | Superadmin | Admin | Vendedor |
|---|:--:|:--:|:--:|
| Sucursales / Perfumes (CRUD) | ✅ | ✅ | — |
| Ver Stock | ✅ (todas) | ✅ (todas) | ✅ (su sucursal) |
| Reabastecer (sumar oz) | ✅ | ✅ | ✅ (su sucursal) |
| Crear perfume desde Stock | ✅ | ✅ | — |
| Gastos (CRUD) | ✅ | ✅ | — |
| Movimientos (logs) | ✅ | — | — |

### Rutas (web.php, español, dentro de `middleware('auth')`)
- `/sucursales` → `branches.{index,create,store,edit,update,destroy}`
- `/perfumes` → `perfumes.{index,create,store,edit,update,destroy}`
- `/stock` → `inventory.index`
- `/stock/reabastecer` (POST) → `inventory.restock`
- `/stock/movimientos` → `inventory-logs.index`
- `/gastos` → `expenses.{index,create,store,edit,update,destroy}`

## Frontend (React 18 / Inertia / Tailwind v4)

Reutiliza estética y componentes de Fase 1: `AppLayout`, `PageHeader`, `StatCard`, `EmptyState`, badges, `ConfirmDialog`, `DataTable/{Toolbar,ColumnHeader,Pagination}`, `ui/*`, tokens de color y Poppins.

### Props compartidas (`HandleInertiaRequests`)
Añadir a `auth.user`: `branch` (`{id, name}` o null) y gates `can`: `viewBranches`, `viewPerfumes`, `viewStock`, `restock`, `viewInventoryLogs`, `viewExpenses`.

### Sidebar (`AppSidebar`)
Activar los ítems reservados en "Próximamente". Grupos resultantes:
- **Principal:** Dashboard
- **Administración:** Usuarios, Sucursales *(gated)*
- **Inventario:** Perfumes, Stock, Movimientos *(gated; Movimientos solo Superadmin)*
- **Finanzas:** Gastos *(gated)*
- **Próximamente:** Ventas, Clientes
- **Footer:** Mi perfil

### Pantallas
- **Stock (`/stock`)** — vista central del ítem 4. Selector de sucursal (Admin/Super; Vendedor fijo). `StatCard`s (extractos, total oz, sin stock). Tabla: código (uuid), perfume, onzas, estado, acción **Reabastecer** (dialog → onzas a sumar → `router.post('inventory.restock')`, `preserveScroll`, toast). Botón **Nuevo perfume** (dialog nombre+descripción → `perfumes.store`, solo Admin/Super).
- **Sucursales / Perfumes / Gastos** — páginas de lista (`PageHeader` + `Card` + `Table` + `Toolbar`/`Pagination`) con formularios de alta/edición vía `useForm`. Gastos muestra monto formateado (ARS), categoría (badge por tono), cantidad/unidad opcional y fecha.
- **Movimientos (`/stock/movimientos`)** — tabla read-only Superadmin: fecha, usuario, sucursal, perfume, `antes → después`, delta. Filtros por sucursal/perfume.
- **UserForm (Fase 1)** — nuevo selector **Sucursal** (opcional, "Sin sucursal"); `UserController@create/edit` pasa `branchOptions`; `Store/UpdateUserRequest` aceptan `branch_id` nullable (exists). Columna de sucursal en `Users/Index` (opcional/liviano).

### Helpers
`@/lib/format`: `formatCurrency` (ARS) y `formatOunces`.

## Testing y seeders

- **Pest feature tests** por módulo:
  - Branches: CRUD + policy (Vendedor 403).
  - Perfumes: CRUD + policy + auto-UUID + unicidad de uuid.
  - Restock: incrementa onzas, crea `inventory_log` con before/after, fuerza sucursal del Vendedor, guard de concurrencia (transacción).
  - Inventory logs: visibles solo para Superadmin (Admin/Vendedor 403).
  - Expenses: CRUD + policy + validación de categoría/monto.
  - Users: asignación de `branch_id` y su aparición en props.
- **Seeders (solo entorno local):** 2–3 sucursales, asignar sucursal a los usuarios de prueba, sembrar perfumes con stock inicial. Producción sigue sembrando solo el Superadmin (patrón env-driven de `UserSeeder`).

## Fuera de alcance (Fase 2)

- Consumo/descuento de stock por ventas.
- Edición o borrado de movimientos (los logs son inmutables).
- Tarjetas de stock/gastos en el Dashboard.
- Reportes o exportaciones de gastos.

Se abordan en fases posteriores.
