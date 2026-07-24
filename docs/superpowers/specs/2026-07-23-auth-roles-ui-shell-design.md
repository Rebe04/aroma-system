# Aroma System — Shell de UI, Autenticación y Roles

**Fecha:** 2026-07-23
**Estado:** Aprobado
**Alcance:** Primera entrega del sistema. Establece el sistema de diseño, el shell de la aplicación, la autenticación sin registro público y la gestión de usuarios con roles.

---

## 1. Contexto

`aroma-system` es el back-office de una perfumería. Hoy el repositorio contiene únicamente el esqueleto de Laravel con Laravel Breeze recién instalado (dos commits: `Set up a fresh Laravel app`, `Install Breeze`).

**Stack existente:**

| Pieza | Versión |
|---|---|
| PHP | ^8.3 |
| Laravel | ^13.8 |
| Inertia | ^2.0 (`inertiajs/inertia-laravel` + `@inertiajs/react`) |
| React | ^18.2 |
| Breeze | ^2.4 (stack React) |
| Vite | ^8.0 |
| Tailwind CSS | ^3.2 (activo vía PostCSS) |
| Pest | ^4.7 |
| Base de datos | SQLite (`database/database.sqlite`) |

Los módulos de negocio (productos, ventas, stock, caja, clientes) **no existen todavía** y quedan fuera de esta entrega.

### 1.1 Referencia visual

El estilo objetivo es el template **Gymove** (`https://gymove-html.vercel.app/index.html`), un admin de Bootstrap 5 de DexignZone. De él se toman los tokens de diseño, no el framework: la implementación es Tailwind v4 + shadcn/ui.

---

## 2. Decisiones tomadas

Cada decisión se resolvió evaluando tres alternativas. Se registra la elegida y el motivo.

| # | Decisión | Elegida | Motivo |
|---|---|---|---|
| 1 | Base de UI | shadcn/ui + Tailwind v4 | Componentes accesibles ya resueltos (foco, teclado, ARIA) y tokens CSS-first que sirven de cimiento para los módulos que vienen. |
| 2 | Modelo de roles | Enum PHP + Policies | Tres roles fijos. Tipado fuerte, cero dependencias, jerarquía concentrada en un solo archivo. |
| 3 | Estado del usuario | `is_active` + SoftDeletes separados | Deshabilitar y eliminar son conceptos distintos. Ver §2.1. |
| 4 | Superficie de auth | Mínima: login + cambio de clave propio | Sistema interno de tienda. No depender de SMTP evita bloqueos operativos. |
| 5 | Alcance de pantallas | Shell + Auth + Usuarios con datos reales | Todo lo que se ve, funciona. Sin datos de mentira. |
| 6 | Admin ↔ Admin | Un Admin sí gestiona a otro Admin | Lectura literal de la regla de negocio: lo único intocable para el Admin es el Superadmin. |

### 2.1 Por qué `is_active` y SoftDeletes van separados

El pedido original decía «habilitar/deshabilitar usuarios (Soft Deletes)», equiparando ambos conceptos. Se separan por una razón concreta y futura:

Cuando exista el módulo de ventas, cada venta tendrá `user_id`. Si «deshabilitado» se implementara como soft delete, `$venta->vendedor` devolvería `null` para todo vendedor dado de baja, salvo que se agregue `->withTrashed()` en cada relación. Es un bug silencioso: no lanza excepción, simplemente muestra vendedor vacío en los históricos.

Con `is_active` el usuario sigue siendo un registro vivo, las relaciones resuelven siempre, y el soft delete queda reservado para la baja real (recuperable).

---

## 3. Sistema de diseño

### 3.1 Paleta

Valores extraídos del CSS real del template (`assets/css/style.css`, `:root` y `[data-bs-theme=dark]`).

| Token | Light | Dark | Nota |
|---|---|---|---|
| `--primary` | `#1E3FB4` | `#3D5AF1` | ver §3.2 |
| `--primary-foreground` | `#FFFFFF` | `#FFFFFF` | |
| `--secondary` | `#A02CFA` | `#C680FC` | violeta de marca |
| `--success` | `#2BC155` | `#5BD97F` | |
| `--warning` | `#FFBC11` | `#FFD770` | |
| `--danger` | `#D6165F` | `#FB90B7` | ver §3.2 (light corregido) |
| `--info` | `#1EA7C5` | `#78CADC` | |
| `--background` | `#F4F5F9` | `#111217` | fondo de página |
| `--card` | `#FFFFFF` | `#1B1D28` | |
| `--popover` | `#FFFFFF` | `#22242F` | |
| `--foreground` | `#222B40` | `#F8FAFC` | títulos y texto principal |
| `--muted-foreground` | `#64748B` | `#94A3B8` | ver §3.2 |
| `--border` | `#E7E7E7` | `#2E313E` | |
| `--input` | `#E7E7E7` | `#3F4354` | borde de campos |
| `--ring` | `#1E3FB4` | `#3D5AF1` | anillo de foco |

Radios: `--radius-card: 12px`, `--radius: 8px` (botones, inputs), tomados del template.

### 3.2 Dos correcciones al template

El template original falla dos contrastes WCAG AA. Se corrigen:

1. **Texto secundario.** `#7e7e7e` sobre `#FFFFFF` da **4.06:1**; AA exige 4.5:1 para texto normal. Se reemplaza por `#64748B` = **4.76:1**. Diferencia visual mínima.
2. **Primary en dark.** El template lo aclara a `rgb(120, 139.8, 210)` (`#788CD2`); con texto blanco da **3.25:1**, insuficiente. Se usa `#3D5AF1` = **5.34:1** con blanco. Los botones primarios se leen igual en ambos modos.

El primary claro `#1E3FB4` sobre blanco da 8.66:1 y no requiere ajuste.

### 3.3 Tipografía

**Poppins** (la del template), pesos 400/500/600/700, **self-hosteada** vía `@fontsource/poppins`. No se usa el CDN de Google Fonts: el sistema debe funcionar sin internet y sin FOIT.

Escala: 12 · 13 · 14 · 16 · 18 · 20 · 24 · 30 px. Base de UI en 14px (densidad de admin). Los `<input>` van en 16px en viewports móviles para evitar el auto-zoom de iOS.

### 3.4 Implementación de tokens

Tailwind v4 CSS-first en `resources/css/app.css`:

- `@import "tailwindcss";`
- `@custom-variant dark (&:is(.dark *));`
- Variables semánticas en `:root` y `.dark`.
- `@theme inline` mapea esas variables a utilidades (`bg-background`, `text-muted-foreground`, `rounded-card`).

Los componentes **nunca** usan hex crudo ni utilidades de color de Tailwind (`bg-blue-500`). Siempre tokens semánticos.

### 3.5 Anti-FOUC

`resources/views/app.blade.php` incluye un script inline **bloqueante** en el `<head>` que lee `localStorage.theme` y aplica la clase `dark` en `<html>` antes del primer paint. Sin él, recargar en modo oscuro produce un destello blanco.

---

## 4. Arquitectura frontend

```
resources/js/
  Components/
    ui/                    shadcn: button, card, dialog, alert-dialog,
                           dropdown-menu, input, label, select, table,
                           badge, avatar, sidebar, sheet, separator,
                           tabs, tooltip, sonner, chart, skeleton, switch
    ThemeProvider.jsx      light | dark | system, persistido en localStorage
    ThemeToggle.jsx
    AppSidebar.jsx         navegación con grupos colapsables
    AppTopbar.jsx          trigger + breadcrumbs + toggle + menú de usuario
    StatCard.jsx           métrica con chip de icono tintado
    PageHeader.jsx
    EmptyState.jsx
    RoleBadge.jsx
    StatusBadge.jsx
    ConfirmDialog.jsx      AlertDialog reutilizable para acciones destructivas
    DataTable/
      DataTable.jsx        tabla + estados vacío/cargando
      ColumnHeader.jsx     encabezado ordenable (server-driven)
      Pagination.jsx
      Toolbar.jsx          buscador + filtros
  Layouts/
    AppLayout.jsx          shell autenticado
    GuestLayout.jsx        shell de login
  lib/
    utils.js               cn()
  Pages/                   páginas Inertia
```

**Sobre el uso de mayúsculas:** se mantiene la convención PascalCase de Breeze (`Components/`, `Layouts/`, `Pages/`) en lugar de la minúscula que usa shadcn por defecto. Motivo: `app.jsx` resuelve las páginas con `./Pages/${name}.jsx`, y renombrar el directorio a minúscula en Windows produce un cambio que Git registra como rename pero el sistema de archivos no distingue — una fuente clásica de builds que funcionan en local y fallan en CI. `components.json` de shadcn se configura con los alias `@/Components` y `@/Components/ui` para respetarlo. La única excepción es `lib/`, que no existe hoy y se crea en minúscula por convención.

Los componentes de Breeze dentro de `resources/js/Components/` se eliminan por completo (`ApplicationLogo`, `Checkbox`, `DangerButton`, `Dropdown`, `InputError`, `InputLabel`, `Modal`, `NavLink`, `PrimaryButton`, `ResponsiveNavLink`, `SecondaryButton`, `TextInput`), junto con `Layouts/AuthenticatedLayout.jsx` y `Layouts/GuestLayout.jsx`.

### 4.1 Shell

**Sidebar** — 260px expandido, 64px icon-only, sheet off-canvas por debajo de `lg`. Estado persistido en cookie (patrón `SidebarProvider` de shadcn).

Estructura de navegación:

| Grupo | Ítems | Visible para |
|---|---|---|
| Principal | Dashboard | todos |
| Administración | Usuarios | Superadmin, Admin |
| Próximamente | Productos, Ventas, Stock, Caja, Clientes | todos, `aria-disabled`, badge "Pronto" |
| — | Mi perfil | todos |

Ítem activo: fondo primary al 10%, texto primary, barra izquierda de 3px. Cada ítem lleva icono (Lucide) **y** etiqueta de texto.

**Topbar** — sticky, 64px, con `SidebarTrigger`, breadcrumbs, toggle de tema y menú de usuario (nombre, rol, Mi perfil, Cerrar sesión).

No se incluye buscador global: no hay nada que buscar todavía y el alcance elegido excluye elementos decorativos no funcionales.

### 4.2 Tabla de datos

Orden, filtrado y paginación **del lado del servidor**: `paginate()` de Laravel más recargas parciales de Inertia (`only: ['users']`) con debounce de 300ms en el buscador.

Se descarta TanStack Table: con paginación server-side su motor de cliente no se usa y solo agrega peso al bundle. Se usa el componente `Table` de shadcn con encabezados ordenables propios que emiten `router.get`.

Los parámetros de consulta (`search`, `role`, `status`, `sort`, `direction`, `page`) viven en la URL, de modo que el estado del listado es compartible y sobrevive al botón atrás.

---

## 5. Modelo de datos

### 5.1 Migración

`database/migrations/2026_07_23_XXXXXX_add_role_and_status_to_users_table.php`

```php
Schema::table('users', function (Blueprint $table) {
    $table->string('role', 20)->default('vendedor')->index()->after('email');
    $table->boolean('is_active')->default(true)->index()->after('role');
    $table->timestamp('last_login_at')->nullable()->after('remember_token');
    $table->softDeletes();
});
```

El `down()` revierte las cuatro columnas: `role`, `is_active`, `last_login_at` y `deleted_at` (esta última vía `dropSoftDeletes()`).

### 5.2 Enum

`app/Enums/Role.php`

```php
enum Role: string
{
    case Superadmin = 'superadmin';
    case Admin      = 'admin';
    case Vendedor   = 'vendedor';

    public function label(): string;   // 'Superadmin' | 'Admin' | 'Vendedor'
    public function level(): int;      // 30 | 20 | 10
    public function tone(): string;    // 'secondary' | 'primary' | 'info'  (color del badge)

    /** Roles que este rol puede asignar al crear o editar usuarios. */
    public function assignableRoles(): array;
}
```

`assignableRoles()`:

- Superadmin → `[Superadmin, Admin, Vendedor]`
- Admin → `[Admin, Vendedor]`
- Vendedor → `[]`

### 5.3 Modelo `User`

- `use SoftDeletes`
- `#[Fillable(['name', 'email', 'password', 'role', 'is_active'])]`
- Casts: `'role' => Role::class`, `'is_active' => 'boolean'`, `'last_login_at' => 'datetime'`
- `scopeActive()` → `where('is_active', true)`
- `isSuperadmin(): bool`
- `canManage(User $target): bool` — regla central, ver §6.1

---

## 6. Autorización

### 6.1 Regla central

```php
public function canManage(User $target): bool
{
    if ($this->id === $target->id) {
        return false;              // nadie se gestiona a sí mismo
    }

    return match ($this->role) {
        Role::Superadmin => true,
        Role::Admin      => ! $target->isSuperadmin(),
        Role::Vendedor   => false,
    };
}
```

`canManage()` responde una sola pregunta: *¿este actor tiene autoridad sobre este otro usuario?* Devuelve `false` para uno mismo, a propósito.

`UserPolicy` la combina con la noción de "uno mismo" según la acción, porque no todas se comportan igual:

| Método de la policy | Regla |
|---|---|
| `viewAny`, `create` | rol es Superadmin o Admin |
| `view` | `canManage($target)` **o** es uno mismo |
| `update` | `canManage($target)` **o** es uno mismo |
| `delete`, `restore`, `toggleStatus`, `resetPassword` | `canManage($target)` **únicamente** |

La diferencia importa: un Superadmin debe poder corregir su propio nombre desde el listado de usuarios (`update` permite self), pero **ninguna** de las acciones destructivas admite self — ahí está el candado contra el auto-bloqueo (§6.3).

Cambiar la propia contraseña no pasa por esta policy: va por `PUT /password`, que exige la contraseña actual y solo opera sobre el usuario autenticado.

### 6.2 Matriz de permisos

| Acción | Superadmin | Admin | Vendedor |
|---|---|---|---|
| Ver listado de usuarios | ✅ | ✅ | ❌ |
| Crear usuario | ✅ | ✅ | ❌ |
| Asignar rol Superadmin | ✅ | ❌ | ❌ |
| Editar Vendedor | ✅ | ✅ | ❌ |
| Editar Admin | ✅ | ✅ | ❌ |
| Editar Superadmin | ✅ | ❌ | ❌ |
| Habilitar / deshabilitar | ✅ | ✅ salvo Superadmin | ❌ |
| Eliminar / restaurar | ✅ | ✅ salvo Superadmin | ❌ |
| Resetear contraseña ajena | ✅ | ✅ salvo Superadmin | ❌ |
| Editar su propio perfil | ✅ | ✅ | ✅ |
| Cambiar su propia contraseña | ✅ | ✅ | ✅ |

### 6.3 Candados de seguridad

Tres restricciones que no estaban en el pedido y se agregan por prevención:

1. **Nadie se deshabilita ni se elimina a sí mismo.** Ya cubierto por la primera guarda de `canManage()`. Evita que el dueño se deje fuera de su propio sistema.
2. **No se puede deshabilitar ni eliminar al último Superadmin activo.** Sin esto, el sistema puede quedar sin ningún usuario capaz de crear un Superadmin, y solo se sale por consola.

   Se implementa en `UserStatusController@update` y `UserController@destroy` — no en la policy, porque no es una cuestión de autoridad sino de integridad del sistema: ni siquiera un Superadmin legítimo puede hacerlo. Se lanza `ValidationException` (**422**) con el mensaje *"No podés dejar el sistema sin ningún Superadmin activo."* La condición es:

   ```php
   $target->isSuperadmin()
       && User::active()->where('role', Role::Superadmin)->count() <= 1
   ```
3. **Un Admin no puede asignar el rol Superadmin.** Sin este candado la restricción entera es evadible: el Admin crea un Superadmin, entra con esa cuenta y ya no tiene límites. Es escalada de privilegios. Se aplica vía `assignableRoles()` en el `FormRequest`.

### 6.4 Tres capas de aplicación

| Capa | Qué hace |
|---|---|
| `UserPolicy` + `authorize()` | Decisión canónica. 403 si no corresponde. |
| `FormRequest` | Valida que el rol enviado esté en `assignableRoles()` del actor. 422 si no. |
| Props de Inertia | Oculta botones y opciones que el usuario no puede usar. |

La UI oculta; el servidor decide. Ninguna acción depende únicamente de que el botón no se vea.

### 6.5 Props compartidas

`HandleInertiaRequests::share()` expone:

```php
'auth' => [
    'user' => $user === null ? null : [
        'id'         => $user->id,
        'name'       => $user->name,
        'email'      => $user->email,
        'initials'   => $user->initials(),          // para el Avatar
        'role'       => $user->role->value,
        'role_label' => $user->role->label(),
        'can'        => [
            'viewUsers'   => $user->can('viewAny', User::class),
            'createUsers' => $user->can('create', User::class),
        ],
    ],
],
'flash' => [
    'success' => fn () => $request->session()->get('success'),
    'error'   => fn () => $request->session()->get('error'),
],
```

Los permisos por fila (`can.edit`, `can.delete`, `can.toggle`) se calculan por usuario en `UserController@index` y viajan dentro de cada registro del listado.

---

## 7. Autenticación

### 7.1 Se elimina

**Controladores** — `RegisteredUserController`, `PasswordResetLinkController`, `NewPasswordController`, `VerifyEmailController`, `EmailVerificationPromptController`, `EmailVerificationNotificationController`.

**Vistas** — `Pages/Auth/Register.jsx`, `ForgotPassword.jsx`, `ResetPassword.jsx`, `VerifyEmail.jsx`.

**Rutas** — `GET/POST /register`, `/forgot-password`, `/reset-password/{token}`, `/verify-email/*`, `/email/verification-notification`.

Las rutas dejan de existir: responden **404**, no redirect. `Route::has('register')` pasa a ser `false`.

**Tests** — se eliminan los de Breeze correspondientes (`RegistrationTest`, `PasswordResetTest`, `EmailVerificationTest`).

También se elimina `ProfileController@destroy` y el formulario de borrado de cuenta propia: dar de baja usuarios es facultad de Admin y Superadmin.

### 7.2 Se conserva

`GET/POST /login`, `POST /logout`, `GET/POST /confirm-password`, `PUT /password` (contraseña propia).

### 7.3 Cambios en el login

`LoginRequest::authenticate()` incorpora, tras un `Auth::attempt()` exitoso:

1. Si `is_active === false` → `Auth::logout()` y `ValidationException` sobre el campo `email` con el mensaje: *"Tu cuenta está deshabilitada. Contactá a un administrador."*
2. Sellar `last_login_at = now()`.

Los usuarios soft-deleted quedan excluidos automáticamente por el global scope de `SoftDeletes`: el provider de Eloquent no los encuentra.

Se remueve el middleware `verified` de la ruta `/dashboard`.

### 7.4 Ruta raíz

`GET /` redirige a `/dashboard` si hay sesión, o a `/login` si no. Se elimina `Pages/Welcome.jsx`.

### 7.5 Nota sobre `password_reset_tokens`

La tabla queda creada pero sin uso. Está dentro de la migración base de Laravel (`0001_01_01_000000_create_users_table.php`); eliminarla obliga a editar un archivo del core del framework sin beneficio real. Se deja.

---

## 8. Backend — archivos

### 8.1 Rutas

`routes/web.php`:

```
GET    /                              → redirect
GET    /dashboard                     DashboardController@index
GET    /perfil                        ProfileController@edit
PATCH  /perfil                        ProfileController@update

GET    /usuarios                      UserController@index
GET    /usuarios/crear                UserController@create
POST   /usuarios                      UserController@store
GET    /usuarios/{user}/editar        UserController@edit
PATCH  /usuarios/{user}               UserController@update
DELETE /usuarios/{user}               UserController@destroy
PATCH  /usuarios/{user}/restaurar     UserRestoreController@update
PATCH  /usuarios/{user}/estado        UserStatusController@update
PATCH  /usuarios/{user}/contrasena    UserPasswordController@update
```

El grupo entero va bajo `middleware('auth')`.

**Binding de modelo:** `PATCH /usuarios/{user}/restaurar` es la única ruta que declara `->withTrashed()` — necesita resolver un usuario con `deleted_at` no nulo. Todas las demás usan el binding normal, de modo que operar sobre un usuario eliminado devuelve 404 en lugar de una acción silenciosa sobre un registro dado de baja.

`routes/auth.php` queda reducido a login, logout y confirm-password.

### 8.2 Clases nuevas

| Archivo | Rol |
|---|---|
| `app/Enums/Role.php` | Enum de roles |
| `app/Policies/UserPolicy.php` | Autorización |
| `app/Http/Controllers/DashboardController.php` | Métricas del dashboard |
| `app/Http/Controllers/UserController.php` | CRUD |
| `app/Http/Controllers/UserStatusController.php` | Habilitar / deshabilitar |
| `app/Http/Controllers/UserRestoreController.php` | Restaurar |
| `app/Http/Controllers/UserPasswordController.php` | Reseteo de clave ajena |
| `app/Http/Requests/StoreUserRequest.php` | Validación de alta |
| `app/Http/Requests/UpdateUserRequest.php` | Validación de edición |
| `app/Http/Middleware/HandleInertiaRequests.php` | Props compartidas |
| `database/seeders/UserSeeder.php` | Superadmin inicial |

### 8.3 Validación

`StoreUserRequest`:

| Campo | Reglas |
|---|---|
| `name` | required, string, max:255 |
| `email` | required, email, max:255, unique:users (incluye soft-deleted) |
| `role` | required, `Rule::in($actor->role->assignableRoles())` |
| `password` | required, confirmed, `Password::defaults()` |
| `is_active` | boolean |

`UpdateUserRequest` — igual sin `password`, y con `unique` ignorando el id actual.

Nota sobre el `unique` de email: se valida contra la tabla completa, incluidos los registros soft-deleted, para evitar colisión al restaurar un usuario.

### 8.4 Seeder

`UserSeeder` crea un Superadmin leyendo `SUPERADMIN_NAME`, `SUPERADMIN_EMAIL` y `SUPERADMIN_PASSWORD` del entorno. Si `SUPERADMIN_PASSWORD` no está definida, aborta con un mensaje claro en vez de sembrar una contraseña conocida.

En entorno `local` agrega además un Admin y un Vendedor de ejemplo.

Las tres variables se documentan en `.env.example`.

---

## 9. Pantallas

### 9.1 Login (`/login`)

Dos columnas. Izquierda: panel de marca con degradado `#1E3FB4 → #A02CFA`, logo y una línea de posicionamiento; se oculta por debajo de `lg`. Derecha: card con email, contraseña (con toggle mostrar/ocultar), recordarme y botón de ingreso con estado de carga.

Toggle de tema visible en la esquina superior derecha. Sin enlace a registro ni a recuperar contraseña.

### 9.2 Dashboard (`/dashboard`)

Todo con datos reales de la tabla `users`.

| Bloque | Contenido |
|---|---|
| 4 stat cards | Total de usuarios · Activos · Inactivos · Administradores (Superadmin + Admin). Cada una con chip de icono tintado: primary, success, warning, secondary. |
| Distribución por rol | Dona (`Chart` de shadcn sobre Recharts) con leyenda y tooltip. Incluye tabla equivalente oculta para lectores de pantalla. |
| Últimos accesos | Lista de los 5 usuarios con `last_login_at` más reciente: avatar con iniciales, nombre, badge de rol, fecha relativa. Estado vacío si nadie ingresó aún. |

Para un Vendedor el dashboard muestra únicamente un saludo y un acceso a su perfil: no tiene permiso de ver métricas de usuarios.

### 9.3 Listado de usuarios (`/usuarios`)

Toolbar: buscador por nombre o email, filtro por rol, y tabs de estado — Activos · Inactivos · Eliminados.

Columnas: Usuario (avatar + nombre + email), Rol (badge), Estado (badge), Último acceso, Creado, Acciones.

Ordenables: Usuario, Rol, Último acceso, Creado.

Menú de acciones por fila, filtrado por los permisos que vienen en el registro: Editar · Restablecer contraseña · Deshabilitar/Habilitar · Eliminar · Restaurar.

Estados: vacío con llamada a crear el primer usuario; skeleton mientras carga; el propio usuario aparece marcado como "Vos" y con las acciones destructivas deshabilitadas.

### 9.4 Alta y edición (`/usuarios/crear`, `/usuarios/{id}/editar`)

Páginas completas, no modales: son formularios de varios campos y conviene URL propia.

Campos: nombre, email, rol (el `Select` solo lista `assignableRoles()` del actor), contraseña y confirmación (solo en alta), switch de estado activo.

Validación en `blur`, error debajo del campo afectado, y foco automático en el primer campo inválido tras un envío fallido.

En edición aparece además un botón separado de "Restablecer contraseña" que abre un diálogo.

### 9.5 Mi perfil (`/perfil`)

Dos cards: datos personales (nombre, email) y cambio de contraseña propia (actual, nueva, confirmación). Sin borrado de cuenta.

### 9.6 Patrones transversales

- Toda acción destructiva pasa por `AlertDialog` con confirmación explícita y nombre del usuario afectado en el texto.
- El resultado se comunica por toast (`sonner`) alimentado desde `flash` de Laravel.
- Iconos: Lucide únicamente, grosor de trazo uniforme, sin emojis.
- Los botones con acción asíncrona se deshabilitan y muestran spinner mientras `processing`.

---

## 10. Dependencias

**Se agregan (npm):** `tailwindcss@4`, `@tailwindcss/vite`, `tw-animate-css`, `class-variance-authority`, `clsx`, `tailwind-merge`, `lucide-react`, `sonner`, `recharts`, `@fontsource/poppins`, y las primitivas de Radix que instale shadcn.

**Se quitan (npm):** `tailwindcss@3`, `postcss`, `autoprefixer`, `@tailwindcss/forms`, `@headlessui/react`.

**Se eliminan:** `postcss.config.js`, `tailwind.config.js`.

**Se agrega:** `components.json` (configuración de shadcn, modo JSX, alias `@/`).

### 10.1 Arreglo de `vite.config.js`

`vite.config.js` no declara `resolve.alias` para `@/`; hoy el alias solo existe en `jsconfig.json`, que sirve al IDE y no es contrato de build. Se agrega explícito:

```js
resolve: {
  alias: { '@': path.resolve(__dirname, './resources/js') },
}
```

shadcn lo requiere y elimina una ambigüedad de resolución que hoy funciona por accidente.

---

## 11. Tests (Pest)

### 11.1 Autorización — `tests/Feature/UserPolicyTest.php`

Matriz completa rol de actor × rol de objetivo × acción, verificando la tabla de §6.2.

### 11.2 Candados de seguridad

- Un usuario no puede deshabilitarse a sí mismo → 403.
- Un usuario no puede eliminarse a sí mismo → 403.
- No se puede deshabilitar al último Superadmin activo → 422.
- No se puede eliminar al último Superadmin activo → 422.
- Con dos Superadmin activos, deshabilitar a uno sí funciona.
- Un Admin que intenta crear un usuario con rol `superadmin` → 422.
- Un Admin que intenta cambiar el rol de alguien a `superadmin` → 422.
- Un Admin que intenta editar a un Superadmin → 403.

### 11.3 Autenticación — `tests/Feature/Auth/`

- Login exitoso con credenciales válidas y usuario activo.
- Login rechazado si `is_active === false`, con el mensaje correspondiente y sin sesión iniciada.
- Login rechazado si el usuario está soft-deleted.
- `last_login_at` se actualiza al ingresar.
- `GET /register` → 404.
- `POST /register` → 404.
- `GET /forgot-password` → 404.
- `GET /verify-email` → 404.
- `Route::has('register')` es `false`.

### 11.4 CRUD — `tests/Feature/UserManagementTest.php`

- Un Vendedor recibe 403 en `GET /usuarios`.
- Un Admin puede crear un Vendedor y aparece en el listado.
- Deshabilitar marca `is_active = false` sin tocar `deleted_at`.
- Eliminar marca `deleted_at` sin borrar la fila.
- Restaurar limpia `deleted_at`.
- El email de un usuario eliminado no puede reutilizarse en un alta nueva.
- Los filtros del listado (búsqueda, rol, estado) devuelven los conjuntos esperados.

`UserFactory` suma los estados `superadmin()`, `admin()`, `vendedor()` e `inactive()`.

---

## 12. Fuera de alcance

Queda explícitamente fuera de esta entrega:

- Módulos de negocio: productos, ventas, stock, caja, clientes, proveedores.
- Recuperación de contraseña por correo y verificación de email.
- Bitácora de auditoría de acciones administrativas.
- Autenticación en dos pasos.
- Permisos granulares por módulo. Si más adelante se necesitan, el enum se mantiene y se agrega una capa de permisos encima; no obliga a rehacer lo aquí definido.
- Internacionalización. Toda la interfaz va en español rioplatense, fijo.

---

## 13. Criterios de aceptación

1. `/register`, `/forgot-password` y `/verify-email` devuelven 404.
2. Un usuario con `is_active = false` no puede iniciar sesión y ve un mensaje claro.
3. Un usuario soft-deleted no puede iniciar sesión.
4. Un Admin recibe 403 al intentar editar, deshabilitar o eliminar a un Superadmin.
5. Un Admin recibe 422 al intentar asignar el rol Superadmin.
6. Ningún usuario puede deshabilitarse ni eliminarse a sí mismo.
7. El último Superadmin activo no puede deshabilitarse ni eliminarse.
8. Los tres roles pueden cambiar su propia contraseña.
9. El modo oscuro persiste entre recargas y no produce destello al cargar.
10. El dashboard muestra únicamente datos reales de la base.
11. Toda la suite de Pest pasa en verde.
12. Sin scroll horizontal a 375px de ancho.
13. Contraste de texto ≥ 4.5:1 verificado en ambos modos.
