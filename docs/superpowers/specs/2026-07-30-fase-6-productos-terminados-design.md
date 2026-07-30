# Fase 6 — Productos terminados y comisión por producto

**Fecha:** 2026-07-30
**Estado:** En revisión
**Fase previa:** Fase 5 dejó la nómina completa —esquemas de pago por vendedor, liquidación por ciclo de mes calendario, pago con ajuste justificado y anulación, desprendible en PDF, informe en Excel y widget de ganancias— más la ventana de trabajo que decide qué ciclos se le reclaman a cada vendedor. Esta fase reutiliza todo eso y cobra la costura que Fase 5 dejó puesta a propósito: el desglose del pago es una lista de conceptos, no un objeto de campos fijos.

## Objetivo

Vender lo que el negocio revende entero. Hasta hoy el POS solo sabe armar decantados: envase + extracto + feromonas, cobrados por onza. Un perfume original, un splash o una crema se venden como unidad completa —precio propio, sin envase, sin relleno de alcohol, inventariados por unidades— y hoy no tienen dónde entrar.

Con ellos llega la comisión por producto: un monto fijo por unidad vendida, que unos productos pagan y otros no, y que entra al desprendible de nómina como un concepto más.

## Decisiones de diseño (confirmadas en brainstorming)

1. **Carrito mixto, línea con cantidad.** Una venta acepta líneas de decantado y líneas de producto terminado. La línea de producto lleva cantidad, así que tres splashes iguales son una sola línea. El cliente que lleva un decantado y un splash paga una vez y recibe un ticket.
2. **La comisión es un monto fijo por unidad**, guardado en el producto. Cero significa que ese producto no comisiona.
3. **Hay una sola base de ventas: todo lo vendido.** Los productos terminados entran al total de ventas de todos los esquemas, igual que los decantados.
4. **La comisión fija por unidad es un concepto del esquema de salario fijo.** Al vendedor de comisión pura no se le paga: su porcentaje sobre el volumen ya cubre esa venta.
5. **El producto ayuda a parar los topes.** Su valor entra al total que se compara contra el umbral, y también al excedente del tope porcentual. En ese tramo el producto se paga dos veces —por unidad y por porcentaje— y es intencional: es el mismo trato que en el tope fijo, donde el producto ayuda a alcanzarlo y además paga sus unidades.
6. **La comisión se congela en la línea de venta**, igual que `price_per_oz` congela la tarifa de la categoría desde Fase 3. Subir mañana la comisión de un producto no reescribe la nómina de julio.
7. **Módulo propio, no un tipo más de insumo.** Insumos sigue siendo lo que el negocio consume; Productos, lo que revende.
8. **La línea de producto vive en su propia tabla**, no en columnas nuevas de `sale_items`. Ver "Dos decisiones de modelado".
9. **Un producto lleva nombre, SKU, tipo, descripción, precio, comisión por unidad, imagen y activo/inactivo.** El tipo es un catálogo propio que el negocio extiende sin tocar código.
10. **La venta nunca bloquea**, como desde Fase 3: si las unidades pedidas superan el stock, el POS avisa y —si continúas— el stock queda negativo y se muestra en rojo.
11. **El precio lo pone el servidor.** El cliente dice qué producto y cuántas unidades; nunca a cuánto.

## Modelo de datos

Migraciones nuevas (timestamps posteriores a `2026_07_29_120000`), en este orden:

| Tabla | Campos | Notas |
|---|---|---|
| **product_types** | `id`, `name` string unique, `is_active` bool default true, `deleted_at`, timestamps | Original, Splash, Crema, Ambientador… Catálogo propio, extensible desde la interfaz igual que Categorías |
| **products** | `id`, `sku?` string unique, `product_type_id?` FK → product_types (`nullOnDelete`) + index, `name`, `description?` text, `price` decimal(12,2), `commission_per_unit` decimal(12,2) default 0, `image_path?`, `is_active` bool default true, `deleted_at`, timestamps | Sin `uuid`: el SKU es el código que mira una persona, y las rutas usan `id` como en Insumos. `commission_per_unit` no es nullable — «vacío» y «cero» significarían lo mismo, y dos formas de decir lo mismo son una que alguien va a olvidar comparar |
| **product_inventory_items** | `id`, `branch_id` FK, `product_id` FK, `quantity` **integer** default 0, timestamps, **unique(branch_id, product_id)** | Entero con signo: las unidades no se parten, y el faltante se muestra en negativo como en el resto del stock |
| **product_inventory_logs** | `id`, `product_inventory_item_id` FK, `user_id` FK (`nullOnDelete`), `quantity_before` integer, `quantity_after` integer, `note?`, timestamps | Auditoría inmutable, espejo de `supply_inventory_logs` |
| **sale_product_items** | `id`, `sale_id` FK (`cascadeOnDelete`), `product_id` FK (`cascadeOnDelete`), `quantity` unsignedInteger, `unit_price` decimal(12,2), `commission_per_unit` decimal(12,2), `line_total` decimal(12,2), timestamps, index(`sale_id`) | Snapshots de precio **y de comisión**. El índice va explícito: PostgreSQL no indexa las claves foráneas solo |

`sale_items`, `sales`, `shifts`, `payroll_payments`, `compensation_profiles` y `commission_tiers` **no cambian**. Ninguna tabla de nómina necesita una columna nueva, que es exactamente lo que la costura de Fase 5 prometía.

### Dos decisiones de modelado

**La línea de producto va en su propia tabla.** Una línea de decantado y una de producto no comparten nada más que la venta y un total: la primera necesita envase, extracto, onzas, gotas y tres precios congelados; la segunda, producto, cantidad y dos. Juntas serían trece columnas donde cada fila usa cinco o nueve, y ningún renglón podría afirmar por sí solo qué es. Separadas, cada tabla tiene invariantes que se cumplen siempre. El precio que se paga: la tirilla y el detalle del turno leen dos relaciones en vez de una.

**La comisión se congela en la línea, no se lee del catálogo al liquidar.** Si la nómina preguntara el `commission_per_unit` de hoy, subir la comisión del original de $20.000 a $25.000 reescribiría lo que se reclama de un mes ya trabajado —y, si ese mes ya se pagó, la tabla contradiría al desprendible que ya circuló. Es el mismo defecto que `nomina-ciclo-congelado` vino a cerrar, y se previene igual: el número se copia a la venta en el momento de venderla.

## La comisión por producto

### Las tres cifras del ciclo

Hoy la nómina pregunta un solo número por vendedor: `Sale::subtotalsByUser($cycle)`. Ahora necesita tres, y pasarlos como parámetros sueltos a `Earnings::for()` es invitar a que alguien los cruce. Van juntos en un objeto de valor, `App\Support\CycleSales`:

```php
final class CycleSales
{
    public function __construct(
        public readonly float $salesTotal,        // todo lo vendido, en subtotales
        public readonly int $commissionedUnits,   // unidades de productos que sí comisionan
        public readonly float $productCommission, // Σ cantidad × comisión congelada
    ) {}
}
```

`Sale::subtotalsByUser()` se convierte en `Sale::summariesByUser(string $cycle, ?int $userId = null)` y devuelve `Collection<int, CycleSales>` indexada por vendedor. Sigue resolviendo a todos de una vez —la nómina los pinta todos, y un método por vendedor la volvería N+1 desde el primer día—: la consulta agregada sobre `sales` que ya existe, más una nueva sobre `sale_product_items` unida a `sales` y acotada por los límites del ciclo.

Las unidades se cuentan **solo donde la comisión congelada es mayor que cero**, para que el desprendible pueda decir «12 unidades → $84.000» sin que los dos números se contradigan. El conteo va con `CASE WHEN` y no con `FILTER` porque la aplicación corre sobre PostgreSQL y las pruebas sobre SQLite.

Un vendedor sin ventas en el ciclo no aparece en el mapa; los consumidores caen en `CycleSales::empty()`, que es la única forma de que un vendedor sin ventas y uno con ventas en cero recorran el mismo camino.

### Las reglas

`Earnings::for(CompensationProfile $profile, CycleSales $sales)` sigue siendo **una función pura que no consulta la base**: es lo que hoy permite probar la aritmética del dinero con números sueltos, sin montar turnos ni ventas. Y devuelve la **misma forma** de arreglo que hoy —`sales_total`, `base_salary`, `commission_total`, `total`, `breakdown`—, así que ni `payroll_payments` ni el desprendible ni el Excel necesitan campos nuevos.

```
Comisión pura:
    comisión = salesTotal × tasa%
    (el producto ya está dentro de salesTotal; no se paga su comisión por unidad)

Salario fijo + tope porcentual:
    excedente = max(0, salesTotal − umbral)
    comisión  = excedente × tasa%
    comisión += productCommission

Salario fijo + topes fijos acumulables:
    por cada tope con salesTotal ≥ umbral: comisión += premio
    comisión += productCommission
```

`commission_total` sigue significando lo mismo que hoy: todo lo que no es salario base. La comisión por productos se suma ahí.

La comisión por productos entra al desglose como un concepto más:

```
Salario base                                    $ 1.400.000
Tope alcanzado — ventas ≥ $10.000.000           $   100.000
Comisión por productos — 12 unidades            $    84.000
```

**No se emite la línea cuando la comisión es cero**, misma postura que la línea del excedente: una línea de $0 sugiere un error de cálculo donde solo faltaron ventas. Y al vendedor de comisión pura no se le emite nunca, porque no le corresponde.

### Los tres ejemplos que fijan la regla

Entran al conjunto de pruebas tal como están escritos aquí.

**Uno — salario fijo con topes fijos acumulables.** Salario $1.000.000; topes de $100.000 al llegar a $10.000.000 y $150.000 al llegar a $15.000.000. En el mes vendió $16.000.000 en decantados y un producto terminado que comisiona $20.000.

```
Salario base                                      $ 1.000.000
Comisión por productos — 1 unidad                 $    20.000
Tope alcanzado — ventas ≥ $10.000.000             $   100.000
Tope alcanzado — ventas ≥ $15.000.000             $   150.000
──────────────────────────────────────────────────────────────
Total                                             $ 1.270.000
```

El frasco entra al total que mide los topes, así que ayuda a pararlos. Los topes son acumulables: cobra el de $10M y el de $15M.

**Dos — salario fijo con tope porcentual.** Mismo salario; 5% sobre el excedente de $15.000.000. Vendió $16.000.000 en decantados y un producto de $200.000 que comisiona $20.000.

```
Vendido: $16.000.000 + $200.000 = $16.200.000
Excedente sobre $15.000.000 ......................... $ 1.200.000
──────────────────────────────────────────────────────────────
Salario base                                      $ 1.000.000
Comisión por productos — 1 unidad                 $    20.000
Comisión sobre el excedente — 5,00% sobre $1.200.000  $ 60.000
──────────────────────────────────────────────────────────────
Total                                             $ 1.080.000
```

Los $200.000 del frasco están dentro del excedente, así que ese tramo paga dos veces: los $20.000 por unidad y $10.000 más por el 5%. Es intencional y coherente con el tope fijo.

**Tres — comisión pura.** 10% sobre las ventas. Vendió $2.000.000 en decantados y un producto de $200.000 que en el catálogo comisiona $20.000.

```
Vendido: $2.000.000 + $200.000 = $2.200.000
──────────────────────────────────────────────────────────────
Comisión sobre ventas — 10,00% sobre $2.200.000   $   220.000
──────────────────────────────────────────────────────────────
Total                                             $   220.000
```

Los $20.000 **no** se pagan: ya van dentro del 10%. El producto le sube el volumen sobre el cual comisiona, y eso es todo lo que le da.

### Lo que esto obliga a decir en la interfaz

Al lado del campo de comisión, en el formulario del producto, va la nota de que **ese monto solo aplica a vendedores con salario fijo**. Sin ella, quien lo configure va a creer que también le está prometiendo algo al vendedor de comisión pura, y lo va a descubrir discutiendo un desprendible.

### Consumidores de `Earnings::for()`

Cinco, y los cinco cambian de un `float` a un `CycleSales`: `PayrollController@openRow`, `DashboardController` (dos llamados, el widget del vendedor y el resumen), `RegisterPayrollPayment`, `PayrollDemoSeeder` y `tests/Unit/EarningsTest.php`. El widget del vendedor no necesita nada más: ya pinta el desglose que le llega, así que la línea de productos aparece sola.

## El POS

- **`PosController@index`** manda, además del catálogo de hoy, los productos activos con id, SKU, nombre, tipo, precio, imagen y unidades disponibles en la sucursal del turno. **No manda la comisión**: es dato de nómina y el POS no lo necesita para cobrar.
- **`PosLineBuilder` gana dos pestañas: *Decantado | Producto*.** La de decantado es el formulario de hoy, intacto. La de producto: `ProductCombobox` que busca por nombre y por SKU, miniatura, precio, unidades disponibles, input de cantidad (arranca en 1) y total de línea en vivo.
- **`PosCart`** pinta las dos clases de línea con una etiqueta que las distingue, y el total suma todo. El cálculo del carrito sigue siendo del cliente; el servidor recalcula y congela.
- **`StockWarningDialog`** también avisa cuando las unidades pedidas superan el stock del sistema, con *Continuar / Cancelar*. Sigue sin bloquear.
- **`StoreSaleRequest`**: `items` y `products` pasan a ser opcionales por separado, con una regla en `after()` que exige que la unión traiga al menos una línea. Hoy `items` es `required|min:1`, y dejarlo así impediría una venta de solo productos. Reglas nuevas: `products.*.product_id` existe, activo y no borrado; `products.*.quantity` entero entre 1 y 1000; `products` máx 100 líneas.
- **`RegisterSale::handle(User $actor, array $lines, array $productLines, array $payments, OunceSource $source = Manual)`** — las dos mitades del carrito quedan adyacentes en la firma. Dentro de la misma transacción de hoy:
  1. Resuelve cada producto, calcula `line_total = cantidad × price`, y arma los snapshots `unit_price` y `commission_per_unit`.
  2. `subtotal` = Σ líneas de decantado + Σ líneas de producto. El recargo de los medios de pago se calcula sobre ese subtotal, sin cambios.
  3. Agrega las unidades por `product_id`, **ordena por id antes de bloquear** —el mismo razonamiento del `ksort` que ya está: dos ventas simultáneas tomando los mismos candados en orden contrario son un abrazo mortal en PostgreSQL—, descuenta y escribe un movimiento `"Venta {uuid}"` por producto.
  4. Suma a `shortages` los productos que quedaron en cero o negativo.
- **Un producto terminado no consume envase, ni alcohol, ni feromonas.** Una venta de solo productos deja `fillMl` y `drops` en cero, y esos tres descuentos simplemente no ocurren.
- **El arqueo no cambia.** `CloseShift` fotografía `sales.subtotal`/`total`, que ya incluyen los productos, y los medios de pago siguen intactos.

## Backend (convenciones de Fase 1 a 5)

`#[Fillable]`, `casts()`, `SoftDeletes` donde corresponde, `scopeActive`, Inertia `->through()`, `paginate(15)`, flash `->with('success', …)`, integridad como `ValidationException::withMessages`.

### Modelos

`ProductType`, `Product`, `ProductInventoryItem`, `ProductInventoryLog`, `SaleProductItem`. Casts: montos a `decimal:2`, `quantity` a `integer`, `is_active` a `boolean`. Relaciones: `ProductType hasMany products`; `Product belongsTo productType, hasMany inventoryItems`; `ProductInventoryItem belongsTo branch/product, hasMany logs`; `SaleProductItem belongsTo sale/product`; `Sale hasMany productItems`.

### Controladores

`ProductController` (resourceful, con subida, reemplazo y borrado de imagen — patrón `SupplyController`), `ProductTypeController` (patrón `CategoryController`), `ProductInventoryController@index`, `ProductRestockController@store`, `ProductInventoryAdjustmentController@store`, `ProductInventoryLogController@index`. `PosController@index` y `SaleController@store` se extienden.

### Actions

`RestockProduct` y `AdjustProductInventory` —los nombres siguen al par que ya existe, `RestockSupply` y `AdjustSupplyInventory`—, espejo de las de insumos: transacción con `lockForUpdate`, y un movimiento inmutable por cada toque. Reabastecer suma; ajustar fija la cantidad absoluta con motivo obligatorio y permite bajar (mermas, reconciliación con el físico).

### FormRequests

- `Store/UpdateProductRequest` — `name` requerido; `sku` nullable único **en toda la tabla, incluidos los borrados**, ignorando el propio registro al editar; `product_type_id` requerido y existente entre los activos; `description` nullable; `price` ≥ 0; `commission_per_unit` ≥ 0; `image` nullable (`image`, `mimes:jpg,jpeg,png,webp`, `max:2048`).
- `Store/UpdateProductTypeRequest` — `name` único con la misma regla.

**Por qué la unicidad no excluye los borrados.** `products` y `product_types` usan `SoftDeletes`, así que la fila borrada sigue en la tabla y el índice `unique` de la base sigue reservando su valor. Si la validación excluyera los borrados, dejaría pasar un SKU que la base va a rechazar con un error 500 en vez de un mensaje de formulario. Un índice parcial (`WHERE deleted_at IS NULL`) resolvería el otro lado, pero `Blueprint` no lo expresa de forma portable y habría que escribir SQL distinto para PostgreSQL y para SQLite. La consecuencia asumida: el SKU y el nombre de un registro borrado quedan tomados. Es visible y explicable —«ese código ya existe»—, mientras que un 500 no.
- `RestockProductRequest` — `product_id` activo, `quantity` entero > 0, sucursal forzada para Vendedor (patrón `RestockSupplyRequest`).
- `AdjustProductInventoryRequest` — `quantity` entero ≥ 0 (cantidad nueva absoluta), `reason` requerido.

### Policies

`ProductPolicy` y `ProductTypePolicy` → `viewAny`/`create`/`update`/`delete` para Super+Admin. `ProductInventoryItemPolicy` → `viewAny` y `restock` para los tres roles con el Vendedor limitado a su sucursal, `adjust` **solo Super+Admin**. Todas registradas en `AppServiceProvider::boot`.

Un solo gate `manageProducts` en `auth.user.can` cubre las dos pantallas de catálogo: son los mismos roles y la misma sección, y dos banderas que siempre se mueven juntas son dos sitios donde olvidar una.

### Matriz de acceso

| Acción | Superadmin | Admin | Vendedor |
|---|:--:|:--:|:--:|
| Productos / Tipos de producto (CRUD) | ✅ | ✅ | — |
| Ver stock de productos | ✅ (todas) | ✅ (todas) | ✅ (su sucursal) |
| Reabastecer productos | ✅ | ✅ | ✅ (su sucursal) |
| Ajustar / merma de productos | ✅ | ✅ | — |
| Vender productos en el POS | ✅ (con sucursal) | ✅ (con sucursal) | ✅ (su sucursal) |
| Movimientos de productos | ✅ | — | — |

### Rutas (español, dentro de `middleware('auth')`)

| Ruta | Nombre |
|---|---|
| `/productos` | `products.{index,create,store,edit,update,destroy}` |
| `/tipos-de-producto` | `product-types.{index,create,store,edit,update,destroy}` |
| `/stock/productos` | `product-inventory.index` |
| `/stock/productos/reabastecer` (POST) | `product-inventory.restock` |
| `/stock/productos/ajustar` (POST) | `product-inventory.adjust` |
| `/stock/productos/movimientos` | `product-inventory-logs.index` |

## Frontend (React 18 / Inertia / Tailwind v4)

Reutiliza `AppLayout`, `PageHeader`, `StatCard`, `EmptyState`, badges, `ConfirmDialog`, `DataTable/*`, `ui/*`, `SupplyImage`, tokens y Poppins. Las rejillas van con **container queries**, nunca con breakpoints de viewport: el sidebar de 17rem hace que `sm:`/`lg:` mientan sobre el ancho real y recorten los montos.

### Pantallas

- **Catálogo** (`Products/{Index,Create,Edit}.jsx` + `ProductForm`): miniatura, nombre, SKU, tipo, precio, comisión por unidad —con la nota de que solo aplica a salario fijo— y activo. Index con buscador por nombre o SKU, filtro por tipo y `StatCard`s.
- **Tipos de producto** (`ProductTypes/{Index,Create,Edit}.jsx` + `ProductTypeForm`): nombre. Espejo de Categorías.
- **Stock de productos** (`ProductInventory/Index.jsx`): `StatCard`s (productos, unidades bajas, sin stock), filtro por tipo, tabla con miniatura, nombre, SKU, tipo, unidades, *Reabastecer* y *Ajustar* (Admin/Super). Negativos en rojo. `AdjustStockDialog` ya es reutilizable y se reusa tal cual.
- **Movimientos de productos** (`ProductInventory/Logs.jsx`), en paridad con extractos e insumos.
- **`StockTabs` y `MovementTabs`** ganan una tercera pestaña, *Productos*.
- **POS** (`Pos/Index.jsx`): `PosLineBuilder` con pestañas, `PosCart` mixto.
- **Detalle del turno** (`Shifts/Show.jsx`): pinta también las líneas de producto.

### Componentes nuevos

`ProductForm`, `ProductTypeForm`, `ProductCombobox` (patrón `PerfumeCombobox`, busca por nombre y por SKU), `RestockProductDialog`, y la pestaña de producto del constructor de línea.

### Sidebar

**Inventario**: Perfumes, Categorías, **Productos**, **Tipos de producto**, Insumos, Stock, Movimientos. Cada catálogo queda junto a su clasificador.

## Testing y seeders

**Catálogo y stock.** CRUD de productos y de tipos con su policy (Vendedor 403); SKU único que ignora los borrados; imagen subida, reemplazada y borrada; `commission_per_unit` y `price` rechazan negativos; tipo requerido. Reabastecer suma unidades y escribe log, con la sucursal forzada al Vendedor; ajustar fija la cantidad, permite bajar, exige motivo y escribe log, con Vendedor 403. Visibilidad de movimientos por rol.

**`RegisterSale`.** `line_total = cantidad × precio`; congela `unit_price` y `commission_per_unit`; descuenta unidades de la sucursal del turno con un movimiento por producto; el mismo producto en dos líneas se agrega en un solo descuento; no bloquea y deja el stock negativo devolviendo el aviso; una venta de solo productos no toca envase, alcohol ni feromonas; una venta mixta suma las dos clases de línea en `subtotal` y el recargo del medio de pago se calcula sobre ese subtotal; se rechaza la venta sin ninguna línea, la cantidad en cero y el producto inactivo; el precio que manda es el del servidor.

**Nómina.** `Sale::summariesByUser()` agrega unidades y comisión por vendedor y ciclo, contando unidades solo donde la comisión congelada es mayor que cero, e ignora las ventas de otro ciclo. En `Earnings`, los **tres ejemplos de arriba entran tal cual**: $1.270.000, $1.080.000 y $220.000. Más: comisión en cero no emite línea; al vendedor de comisión pura no se le emite nunca; `RegisterPayrollPayment` congela el desglose con la línea nueva; subir la comisión de un producto después de la venta no mueve lo que la nómina reclama; el desprendible en PDF la imprime y el Excel sigue respondiendo.

**Un arreglo de paso.** Mover `saleFixture()` de `tests/Feature/RegisterSaleTest.php` a `tests/Pest.php`, para que `php artisan test --parallel` vuelva a pasar. Hoy falla con «Call to undefined function saleFixture()» en `SalePaymentTest` y `ShiftControllerTest`, que en paralelo caen en otro proceso. Esta fase escribe varias pruebas de venta y conviene no heredar el problema multiplicado.

**Seeders (solo local).** `DemoSeeder` siembra tres tipos (Original, Splash, Crema), cinco productos con comisiones mezcladas —uno en cero—, stock en la sucursal demo y una venta mixta. `PayrollDemoSeeder` agrega ventas de productos en los ciclos, incluyendo un vendedor de comisión pura, para poder ver en pantalla que a ese **no** le aparece la línea de productos. Producción sigue sembrando solo el Superadmin.

## Fuera de alcance

- **Descuentos o precio negociado en el POS.** Hoy no existen para decantados; agregarlos solo para productos sería inconsistente.
- **Lector de código de barras.** Queda el asiento del SKU, buscable en el POS.
- **Comisión por producto distinta según el vendedor.** El monto vive en el producto, no en el esquema de pago.
- **Costo de compra y margen**, y **kits o productos compuestos**.
- **Comisión de producto para Admin o Superadmin.** El esquema de pago sigue aplicando solo a Vendedores.
- **Devoluciones y anulación de ventas.** Se va a Fase 7.
- **Prorrateo del salario por días trabajados.** Es Fase 7.

## Hoja de ruta

| Fase | Contenido |
|---|---|
| **7** | **Prorrateo por días trabajados** —salario proporcional para quien entra o sale a mitad de mes, que exige fecha de ingreso y calendario de días hábiles de Colombia— y **anulación de ventas**: devolver una venta reponiendo el stock que consumió y descontándola de la base de comisión del ciclo, sin borrar el registro. |
