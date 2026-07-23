# Aroma System — Shell de UI, Autenticación y Roles: Plan de Implementación

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Convertir el esqueleto de Laravel Breeze en un back-office con shell de UI moderno (dark/light nativo), autenticación sin registro público, y gestión de usuarios con tres roles jerárquicos.

**Architecture:** Backend primero, frontend después. Los roles viven en un enum PHP nativo respaldado por una columna en `users`; la autorización se concentra en `UserPolicy`. El estado del usuario usa dos mecanismos separados: `is_active` para habilitar/deshabilitar y `deleted_at` (SoftDeletes) para la baja recuperable. En el frontend se migra de Tailwind v3 a Tailwind v4 CSS-first y se reemplazan los componentes de Breeze por shadcn/ui, con tokens semánticos derivados del template Gymove.

**Tech Stack:** PHP 8.3 · Laravel 13.8 · Inertia 2 · React 18 · Vite 8 · Tailwind CSS 4 · shadcn/ui (modo JSX) · Radix UI · Lucide · Recharts · Pest 4 · SQLite

**Spec:** [`docs/superpowers/specs/2026-07-23-auth-roles-ui-shell-design.md`](../specs/2026-07-23-auth-roles-ui-shell-design.md)

**Branch:** `feat/auth-roles-ui-shell` (ya creada, con el spec commiteado en `8fe5f40`)

---

## Global Constraints

Estas reglas aplican a **todas** las tareas. No se repiten en cada una.

- **Idioma de la interfaz:** español rioplatense, fijo. Sin i18n. Los mensajes de cara al usuario van en español; nombres de clases, variables, nombres de ruta de Laravel y mensajes de commit van en inglés.
- **Rutas web en español:** `/usuarios`, `/perfil`, `/usuarios/crear`, `/usuarios/{user}/editar`. Los nombres de ruta van en inglés: `users.index`, `users.create`, `profile.edit`.
- **Sin hex crudo en componentes.** Siempre tokens semánticos (`bg-card`, `text-muted-foreground`, `border-border`). Nunca `bg-blue-500` ni `#1E3FB4` dentro de un `.jsx`. Única excepción: el degradado del panel de marca del login, declarado como token en `app.css`.
- **Iconos:** solo `lucide-react`. Sin emojis como iconos.
- **Accesibilidad:** contraste de texto ≥ 4.5:1 en ambos modos. Todo botón con solo icono lleva `aria-label`. Los focus rings nunca se eliminan.
- **PHP:** tipado en firmas (parámetros y retorno). **No** se usa `declare(strict_types=1)` — el resto del proyecto no lo usa y hay que seguir la convención existente.
- **Formato PHP:** correr `./vendor/bin/pint --dirty` antes de cada commit que toque PHP.
- **Tests:** Pest. Todo test nuevo se escribe **antes** de la implementación y se corre para verlo fallar primero.
- **Commits:** uno por tarea como mínimo. Mensaje en inglés, imperativo, terminando con `Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>`.
- **Valores de color:** los hex exactos están en §3.1 del spec y se transcriben literalmente en la Tarea 7. No inventar variantes.

---

## Mapa de archivos

### Se crean

| Archivo | Responsabilidad |
|---|---|
| `app/Enums/Role.php` | Los tres roles: nivel jerárquico, etiqueta, tono de badge, roles asignables |
| `app/Policies/UserPolicy.php` | Toda la autorización sobre usuarios |
| `app/Http/Controllers/DashboardController.php` | Métricas del dashboard |
| `app/Http/Controllers/UserController.php` | CRUD de usuarios |
| `app/Http/Controllers/UserStatusController.php` | Habilitar / deshabilitar |
| `app/Http/Controllers/UserRestoreController.php` | Restaurar eliminados |
| `app/Http/Controllers/UserPasswordController.php` | Reseteo de contraseña ajena |
| `app/Http/Requests/StoreUserRequest.php` | Validación de alta |
| `app/Http/Requests/UpdateUserRequest.php` | Validación de edición |
| `database/migrations/*_add_role_and_status_to_users_table.php` | Cuatro columnas nuevas |
| `database/seeders/UserSeeder.php` | Superadmin inicial desde el entorno |
| `components.json` | Configuración de shadcn/ui |
| `resources/js/lib/utils.js` | `cn()` |
| `resources/js/Components/ui/*.jsx` | Primitivas de shadcn (vía CLI) |
| `resources/js/Components/*.jsx` | Componentes propios del dominio |
| `resources/js/Layouts/AppLayout.jsx` | Shell autenticado |
| `resources/js/Pages/Users/*.jsx` | Listado, alta, edición |
| `tests/Feature/UserModelTest.php` | Enum, casts, scopes, `canManage` |
| `tests/Feature/UserPolicyTest.php` | Matriz de autorización |
| `tests/Feature/UserManagementTest.php` | CRUD, candados y filtros |
| `tests/Feature/Auth/RemovedRoutesTest.php` | Las rutas públicas dan 404 |

### Se modifican

| Archivo | Cambio |
|---|---|
| `app/Models/User.php` | SoftDeletes, casts, `canManage()`, scope `active()` |
| `app/Http/Requests/Auth/LoginRequest.php` | Bloqueo por `is_active`, sello de `last_login_at` |
| `app/Http/Middleware/HandleInertiaRequests.php` | Props compartidas: rol, permisos, flash |
| `app/Http/Controllers/ProfileController.php` | Se elimina `destroy()` |
| `app/Providers/AppServiceProvider.php` | Registro de la policy |
| `database/factories/UserFactory.php` | Estados por rol e inactivo |
| `routes/web.php` | Dashboard, perfil y usuarios |
| `routes/auth.php` | Reducido a login, logout, confirm-password |
| `resources/views/app.blade.php` | Script anti-FOUC, Poppins local |
| `resources/css/app.css` | Tokens de Tailwind v4 |
| `resources/js/app.jsx` | ThemeProvider y Toaster |
| `resources/js/Layouts/GuestLayout.jsx` | Reescrito |
| `vite.config.js` | Plugin de Tailwind v4 y alias `@/` |
| `package.json` | Dependencias |
| `.env.example` | Variables `SUPERADMIN_*` |

### Se eliminan

| Archivo | Motivo |
|---|---|
| `app/Http/Controllers/Auth/RegisteredUserController.php` | Sin registro público |
| `app/Http/Controllers/Auth/{PasswordResetLinkController,NewPasswordController}.php` | Sin reset por email |
| `app/Http/Controllers/Auth/{VerifyEmailController,EmailVerificationPromptController,EmailVerificationNotificationController}.php` | Sin verificación |
| `resources/js/Pages/Auth/{Register,ForgotPassword,ResetPassword,VerifyEmail}.jsx` | Idem |
| `resources/js/Pages/Welcome.jsx` | La raíz redirige |
| `resources/js/Components/*.jsx` (los 12 de Breeze) | Reemplazados por shadcn |
| `resources/js/Layouts/AuthenticatedLayout.jsx` | Reemplazado por `AppLayout` |
| `resources/js/Pages/Profile/Partials/DeleteUserForm.jsx` | Sin auto-baja |
| `tests/Feature/Auth/{RegistrationTest,PasswordResetTest,EmailVerificationTest}.php` | Cubren rutas eliminadas |
| `tests/Feature/ExampleTest.php`, `tests/Unit/ExampleTest.php` | Placeholders de Laravel |
| `tailwind.config.js`, `postcss.config.js` | Tailwind v4 no los usa |

---

## Orden de ejecución

Backend completo primero (Tareas 1–6), luego la migración de frontend (Tareas 7–11). Motivo: la migración de Tailwind v3 → v4 no admite estados intermedios, y el shell nuevo necesita que las props compartidas de Inertia ya existan.

| # | Tarea | Depende de |
|---|---|---|
| 1 | Enum `Role`, migración, modelo `User`, factory | — |
| 2 | `UserPolicy` | 1 |
| 3 | Eliminar la superficie de auth pública | — |
| 4 | Endurecer el login | 1 |
| 5 | Backend de usuarios (CRUD) | 1, 2 |
| 6 | Dashboard backend y props compartidas | 1, 2 |
| 7 | Tailwind v4 + shadcn + shell de UI | 6 |
| 8 | Página de login | 7 |
| 9 | Página de dashboard | 7, 6 |
| 10 | Páginas de usuarios | 7, 5 |
| 11 | Perfil, seeder y verificación final | todas |

---

### Task 1: Enum `Role`, migración, modelo `User` y factory

**Files:**
- Create: `app/Enums/Role.php`
- Create: `database/migrations/2026_07_23_120000_add_role_and_status_to_users_table.php`
- Modify: `app/Models/User.php`
- Modify: `database/factories/UserFactory.php`
- Test: `tests/Feature/UserModelTest.php`

**Interfaces:**
- Produces: `App\Enums\Role` con los casos `Superadmin`, `Admin`, `Vendedor` (valores `'superadmin'`, `'admin'`, `'vendedor'`) y los métodos `label(): string`, `level(): int`, `tone(): string`, `assignableRoles(): array<int, Role>`, `options(Role ...$roles): array`.
- Produces: `App\Models\User` con `role: Role`, `is_active: bool`, `last_login_at: ?Carbon`, `deleted_at: ?Carbon`, y los métodos `isSuperadmin(): bool`, `canManage(User $target): bool`, `initials(): string`, más el scope `active()`.
- Produces: estados de factory `superadmin()`, `admin()`, `vendedor()`, `inactive()`.

- [ ] **Step 1: Escribir el test que falla**

Crear `tests/Feature/UserModelTest.php`:

```php
<?php

use App\Enums\Role;
use App\Models\User;

it('exposes the three roles with their hierarchy levels', function () {
    expect(Role::Superadmin->level())->toBe(30)
        ->and(Role::Admin->level())->toBe(20)
        ->and(Role::Vendedor->level())->toBe(10);
});

it('labels each role in Spanish', function () {
    expect(Role::Superadmin->label())->toBe('Superadmin')
        ->and(Role::Admin->label())->toBe('Admin')
        ->and(Role::Vendedor->label())->toBe('Vendedor');
});

it('limits which roles each role may assign', function () {
    expect(Role::Superadmin->assignableRoles())
        ->toBe([Role::Superadmin, Role::Admin, Role::Vendedor]);

    expect(Role::Admin->assignableRoles())
        ->toBe([Role::Admin, Role::Vendedor]);

    expect(Role::Vendedor->assignableRoles())->toBe([]);
});

it('shapes roles as select options', function () {
    expect(Role::options(Role::Admin, Role::Vendedor))->toBe([
        ['value' => 'admin', 'label' => 'Admin'],
        ['value' => 'vendedor', 'label' => 'Vendedor'],
    ]);
});

it('defaults new users to vendedor and active', function () {
    $user = User::factory()->create();

    expect($user->role)->toBe(Role::Vendedor)
        ->and($user->is_active)->toBeTrue()
        ->and($user->last_login_at)->toBeNull()
        ->and($user->deleted_at)->toBeNull();
});

it('casts the role column to the enum', function () {
    $user = User::factory()->admin()->create();

    expect($user->role)->toBeInstanceOf(Role::class)
        ->and($user->role)->toBe(Role::Admin);
});

it('scopes to active users only', function () {
    User::factory()->count(2)->create();
    User::factory()->inactive()->create();

    expect(User::active()->count())->toBe(2)
        ->and(User::count())->toBe(3);
});

it('soft deletes without removing the row or touching is_active', function () {
    $user = User::factory()->create();

    $user->delete();

    expect(User::find($user->id))->toBeNull()
        ->and(User::withTrashed()->find($user->id))->not->toBeNull()
        ->and(User::withTrashed()->find($user->id)->is_active)->toBeTrue();
});

it('builds up to two initials from the name', function () {
    expect(User::factory()->make(['name' => 'Ana Gomez'])->initials())->toBe('AG')
        ->and(User::factory()->make(['name' => 'Ana'])->initials())->toBe('A')
        ->and(User::factory()->make(['name' => 'ana maria gomez'])->initials())->toBe('AM');
});

describe('canManage', function () {
    it('lets a superadmin manage every other user', function () {
        $actor = User::factory()->superadmin()->create();

        expect($actor->canManage(User::factory()->superadmin()->create()))->toBeTrue()
            ->and($actor->canManage(User::factory()->admin()->create()))->toBeTrue()
            ->and($actor->canManage(User::factory()->vendedor()->create()))->toBeTrue();
    });

    it('lets an admin manage everyone except a superadmin', function () {
        $actor = User::factory()->admin()->create();

        expect($actor->canManage(User::factory()->superadmin()->create()))->toBeFalse()
            ->and($actor->canManage(User::factory()->admin()->create()))->toBeTrue()
            ->and($actor->canManage(User::factory()->vendedor()->create()))->toBeTrue();
    });

    it('lets a vendedor manage nobody', function () {
        $actor = User::factory()->vendedor()->create();

        expect($actor->canManage(User::factory()->vendedor()->create()))->toBeFalse();
    });

    it('never lets anyone manage themselves', function () {
        $superadmin = User::factory()->superadmin()->create();

        expect($superadmin->canManage($superadmin))->toBeFalse();
    });
});
```

- [ ] **Step 2: Correr el test para verlo fallar**

Run: `php artisan test tests/Feature/UserModelTest.php`
Expected: FAIL con `Class "App\Enums\Role" not found`.

- [ ] **Step 3: Crear el enum**

Crear `app/Enums/Role.php`:

```php
<?php

namespace App\Enums;

enum Role: string
{
    case Superadmin = 'superadmin';
    case Admin = 'admin';
    case Vendedor = 'vendedor';

    /**
     * Human readable name shown in the interface.
     */
    public function label(): string
    {
        return match ($this) {
            self::Superadmin => 'Superadmin',
            self::Admin => 'Admin',
            self::Vendedor => 'Vendedor',
        };
    }

    /**
     * Hierarchy weight. Higher outranks lower.
     */
    public function level(): int
    {
        return match ($this) {
            self::Superadmin => 30,
            self::Admin => 20,
            self::Vendedor => 10,
        };
    }

    /**
     * Semantic colour token used by the RoleBadge component.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Superadmin => 'secondary',
            self::Admin => 'primary',
            self::Vendedor => 'info',
        };
    }

    /**
     * Roles this role is allowed to assign when creating or editing a user.
     *
     * An Admin cannot mint a Superadmin: doing so would let them escalate
     * past the restriction that keeps Superadmins out of their reach.
     *
     * @return array<int, self>
     */
    public function assignableRoles(): array
    {
        return match ($this) {
            self::Superadmin => [self::Superadmin, self::Admin, self::Vendedor],
            self::Admin => [self::Admin, self::Vendedor],
            self::Vendedor => [],
        };
    }

    /**
     * Shape the given roles for a select input.
     *
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(self ...$roles): array
    {
        return array_map(
            fn (self $role): array => ['value' => $role->value, 'label' => $role->label()],
            $roles,
        );
    }
}
```

- [ ] **Step 4: Crear la migración**

Run: `php artisan make:migration add_role_and_status_to_users_table`

Reemplazar el contenido del archivo generado por:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('vendedor')->index()->after('email');
            $table->boolean('is_active')->default(true)->index()->after('role');
            $table->timestamp('last_login_at')->nullable()->after('remember_token');
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn(['role', 'is_active', 'last_login_at']);
        });
    }
};
```

- [ ] **Step 5: Actualizar el modelo `User`**

Reemplazar el contenido completo de `app/Models/User.php` por:

```php
<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

#[Fillable(['name', 'email', 'password', 'role', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * Only users who are allowed to sign in.
     *
     * @param  Builder<User>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function isSuperadmin(): bool
    {
        return $this->role === Role::Superadmin;
    }

    /**
     * Whether this user has authority over another user.
     *
     * Returns false for oneself on purpose: this answers "may I act on
     * someone else", and it is what stops a user from locking themselves
     * out. Self-service actions are authorised separately in UserPolicy.
     */
    public function canManage(self $target): bool
    {
        if ($this->id === $target->id) {
            return false;
        }

        return match ($this->role) {
            Role::Superadmin => true,
            Role::Admin => ! $target->isSuperadmin(),
            Role::Vendedor => false,
        };
    }

    /**
     * Up to two uppercase initials, for the avatar fallback.
     */
    public function initials(): string
    {
        return Str::of($this->name)
            ->trim()
            ->explode(' ')
            ->filter()
            ->take(2)
            ->map(fn (string $part) => Str::upper(Str::substr($part, 0, 1)))
            ->implode('');
    }
}
```

- [ ] **Step 6: Actualizar la factory**

Reemplazar el contenido completo de `database/factories/UserFactory.php` por:

```php
<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password = null;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => Role::Vendedor,
            'is_active' => true,
            'last_login_at' => null,
            'remember_token' => Str::random(10),
        ];
    }

    public function superadmin(): static
    {
        return $this->state(fn () => ['role' => Role::Superadmin]);
    }

    public function admin(): static
    {
        return $this->state(fn () => ['role' => Role::Admin]);
    }

    public function vendedor(): static
    {
        return $this->state(fn () => ['role' => Role::Vendedor]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }
}
```

- [ ] **Step 7: Correr la migración y los tests**

Run: `php artisan migrate && php artisan test tests/Feature/UserModelTest.php`
Expected: la migración corre sin error y los 13 tests pasan.

- [ ] **Step 8: Commit**

```bash
./vendor/bin/pint --dirty
git add app/Enums/Role.php app/Models/User.php database/migrations database/factories/UserFactory.php tests/Feature/UserModelTest.php
git commit -m "Add Role enum, user status columns and hierarchy helper

Adds role, is_active, last_login_at and deleted_at to users. Role is a
native PHP enum with a level() weight driving the hierarchy, and
assignableRoles() so an Admin can never mint a Superadmin.

canManage() returns false for oneself by design: it answers whether an
actor has authority over someone else, which is what prevents a user
from locking themselves out.

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

### Task 2: `UserPolicy`

**Files:**
- Create: `app/Policies/UserPolicy.php`
- Modify: `app/Providers/AppServiceProvider.php`
- Test: `tests/Feature/UserPolicyTest.php`

**Interfaces:**
- Consumes: `Role` y `User::canManage()` de la Tarea 1.
- Produces: `App\Policies\UserPolicy` con `viewAny(User $actor): bool`, `view(User $actor, User $target): bool`, `create(User $actor): bool`, `update(User $actor, User $target): bool`, `delete(User $actor, User $target): bool`, `restore(User $actor, User $target): bool`, `toggleStatus(User $actor, User $target): bool`, `resetPassword(User $actor, User $target): bool`.

Nota clave: `view` y `update` admiten al propio usuario; las cuatro acciones destructivas **no**.

- [ ] **Step 1: Escribir el test que falla**

Crear `tests/Feature/UserPolicyTest.php`:

```php
<?php

use App\Models\User;

beforeEach(function () {
    $this->superadmin = User::factory()->superadmin()->create();
    $this->admin = User::factory()->admin()->create();
    $this->vendedor = User::factory()->vendedor()->create();
});

it('lets superadmin and admin list users but not vendedor', function () {
    expect($this->superadmin->can('viewAny', User::class))->toBeTrue()
        ->and($this->admin->can('viewAny', User::class))->toBeTrue()
        ->and($this->vendedor->can('viewAny', User::class))->toBeFalse();
});

it('lets superadmin and admin create users but not vendedor', function () {
    expect($this->superadmin->can('create', User::class))->toBeTrue()
        ->and($this->admin->can('create', User::class))->toBeTrue()
        ->and($this->vendedor->can('create', User::class))->toBeFalse();
});

it('stops an admin from updating a superadmin', function () {
    expect($this->admin->can('update', $this->superadmin))->toBeFalse();
});

it('lets an admin update another admin and a vendedor', function () {
    $otherAdmin = User::factory()->admin()->create();

    expect($this->admin->can('update', $otherAdmin))->toBeTrue()
        ->and($this->admin->can('update', $this->vendedor))->toBeTrue();
});

it('lets a superadmin update anyone including another superadmin', function () {
    $otherSuperadmin = User::factory()->superadmin()->create();

    expect($this->superadmin->can('update', $otherSuperadmin))->toBeTrue()
        ->and($this->superadmin->can('update', $this->admin))->toBeTrue()
        ->and($this->superadmin->can('update', $this->vendedor))->toBeTrue();
});

it('lets every role update itself', function () {
    expect($this->superadmin->can('update', $this->superadmin))->toBeTrue()
        ->and($this->admin->can('update', $this->admin))->toBeTrue()
        ->and($this->vendedor->can('update', $this->vendedor))->toBeTrue();
});

it('stops a vendedor from updating anyone else', function () {
    expect($this->vendedor->can('update', $this->admin))->toBeFalse()
        ->and($this->vendedor->can('update', User::factory()->vendedor()->create()))->toBeFalse();
});

it('refuses every destructive action against oneself', function (string $ability) {
    expect($this->superadmin->can($ability, $this->superadmin))->toBeFalse()
        ->and($this->admin->can($ability, $this->admin))->toBeFalse()
        ->and($this->vendedor->can($ability, $this->vendedor))->toBeFalse();
})->with(['delete', 'restore', 'toggleStatus', 'resetPassword']);

it('stops an admin from acting destructively on a superadmin', function (string $ability) {
    expect($this->admin->can($ability, $this->superadmin))->toBeFalse();
})->with(['delete', 'restore', 'toggleStatus', 'resetPassword']);

it('lets an admin act destructively on admins and vendedores', function (string $ability) {
    $otherAdmin = User::factory()->admin()->create();

    expect($this->admin->can($ability, $otherAdmin))->toBeTrue()
        ->and($this->admin->can($ability, $this->vendedor))->toBeTrue();
})->with(['delete', 'restore', 'toggleStatus', 'resetPassword']);

it('stops a vendedor from acting destructively on anyone', function (string $ability) {
    expect($this->vendedor->can($ability, $this->admin))->toBeFalse()
        ->and($this->vendedor->can($ability, User::factory()->vendedor()->create()))->toBeFalse();
})->with(['delete', 'restore', 'toggleStatus', 'resetPassword']);

it('lets a user view their own record even as a vendedor', function () {
    expect($this->vendedor->can('view', $this->vendedor))->toBeTrue()
        ->and($this->vendedor->can('view', $this->admin))->toBeFalse();
});
```

- [ ] **Step 2: Correr el test para verlo fallar**

Run: `php artisan test tests/Feature/UserPolicyTest.php`
Expected: FAIL — sin policy registrada, `can()` devuelve `false` para todo, así que fallan los casos que esperan `true`.

- [ ] **Step 3: Crear la policy**

Crear `app/Policies/UserPolicy.php`:

```php
<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

class UserPolicy
{
    /**
     * Only management roles get to see the user list at all.
     */
    public function viewAny(User $actor): bool
    {
        return in_array($actor->role, [Role::Superadmin, Role::Admin], true);
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    public function view(User $actor, User $target): bool
    {
        return $actor->is($target) || $actor->canManage($target);
    }

    /**
     * Editing allows self, so a user can correct their own record. The
     * destructive abilities below deliberately do not.
     */
    public function update(User $actor, User $target): bool
    {
        return $actor->is($target) || $actor->canManage($target);
    }

    public function delete(User $actor, User $target): bool
    {
        return $actor->canManage($target);
    }

    public function restore(User $actor, User $target): bool
    {
        return $actor->canManage($target);
    }

    public function toggleStatus(User $actor, User $target): bool
    {
        return $actor->canManage($target);
    }

    public function resetPassword(User $actor, User $target): bool
    {
        return $actor->canManage($target);
    }
}
```

- [ ] **Step 4: Registrar la policy**

Reemplazar el contenido completo de `app/Providers/AppServiceProvider.php` por:

```php
<?php

namespace App\Providers;

use App\Models\User;
use App\Policies\UserPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(User::class, UserPolicy::class);
    }
}
```

- [ ] **Step 5: Correr los tests**

Run: `php artisan test tests/Feature/UserPolicyTest.php`
Expected: PASS — 12 tests (los cuatro `with()` expanden a cuatro casos cada uno, total 24 casos).

- [ ] **Step 6: Commit**

```bash
./vendor/bin/pint --dirty
git add app/Policies/UserPolicy.php app/Providers/AppServiceProvider.php tests/Feature/UserPolicyTest.php
git commit -m "Add UserPolicy with role hierarchy and self-action guards

view and update accept the acting user themselves so anyone can correct
their own record. delete, restore, toggleStatus and resetPassword go
strictly through canManage(), which refuses self, so no user can lock
themselves out of the system.

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

### Task 3: Eliminar la superficie de autenticación pública

**Files:**
- Delete: los seis controladores de `app/Http/Controllers/Auth/` listados abajo
- Delete: `resources/js/Pages/Auth/{Register,ForgotPassword,ResetPassword,VerifyEmail}.jsx`
- Delete: `resources/js/Pages/Welcome.jsx`
- Delete: `resources/js/Pages/Profile/Partials/DeleteUserForm.jsx`
- Delete: `tests/Feature/Auth/{RegistrationTest,PasswordResetTest,EmailVerificationTest}.php`
- Delete: `tests/Feature/ExampleTest.php`, `tests/Unit/ExampleTest.php`
- Modify: `routes/auth.php`, `routes/web.php`
- Modify: `app/Http/Controllers/ProfileController.php`
- Modify: `tests/Feature/ProfileTest.php`
- Test: `tests/Feature/Auth/RemovedRoutesTest.php`

**Interfaces:**
- Produces: rutas con nombre `login`, `logout`, `password.confirm`, `password.update`, `dashboard`, `profile.edit`, `profile.update`. `Route::has('register')` pasa a ser `false`.

- [ ] **Step 1: Escribir el test que falla**

Crear `tests/Feature/Auth/RemovedRoutesTest.php`:

```php
<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

it('has no public registration route registered', function () {
    expect(Route::has('register'))->toBeFalse();
});

it('has no password reset routes registered', function () {
    expect(Route::has('password.request'))->toBeFalse()
        ->and(Route::has('password.email'))->toBeFalse()
        ->and(Route::has('password.reset'))->toBeFalse()
        ->and(Route::has('password.store'))->toBeFalse();
});

it('has no email verification routes registered', function () {
    expect(Route::has('verification.notice'))->toBeFalse()
        ->and(Route::has('verification.verify'))->toBeFalse()
        ->and(Route::has('verification.send'))->toBeFalse();
});

it('returns 404 for the removed guest endpoints', function (string $method, string $uri) {
    $this->call($method, $uri)->assertNotFound();
})->with([
    ['get', '/register'],
    ['post', '/register'],
    ['get', '/forgot-password'],
    ['post', '/forgot-password'],
    ['get', '/reset-password/some-token'],
    ['post', '/reset-password'],
    ['get', '/verify-email'],
]);

it('keeps the login, logout and password routes', function () {
    expect(Route::has('login'))->toBeTrue()
        ->and(Route::has('logout'))->toBeTrue()
        ->and(Route::has('password.confirm'))->toBeTrue()
        ->and(Route::has('password.update'))->toBeTrue();
});

it('sends guests at the root to the login screen', function () {
    $this->get('/')->assertRedirect(route('login'));
});

it('sends authenticated users at the root to the dashboard', function () {
    $this->actingAs(User::factory()->create())
        ->get('/')
        ->assertRedirect(route('dashboard'));
});

it('no longer lets a user delete their own account', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->delete('/perfil')->assertNotFound();

    expect(User::withTrashed()->find($user->id))->not->toBeNull();
});
```

- [ ] **Step 2: Correr el test para verlo fallar**

Run: `php artisan test tests/Feature/Auth/RemovedRoutesTest.php`
Expected: FAIL — las rutas todavía existen: `Route::has('register')` es `true` y `/register` responde 200.

- [ ] **Step 3: Borrar controladores, vistas y tests obsoletos**

```bash
rm app/Http/Controllers/Auth/RegisteredUserController.php \
   app/Http/Controllers/Auth/PasswordResetLinkController.php \
   app/Http/Controllers/Auth/NewPasswordController.php \
   app/Http/Controllers/Auth/VerifyEmailController.php \
   app/Http/Controllers/Auth/EmailVerificationPromptController.php \
   app/Http/Controllers/Auth/EmailVerificationNotificationController.php

rm resources/js/Pages/Auth/Register.jsx \
   resources/js/Pages/Auth/ForgotPassword.jsx \
   resources/js/Pages/Auth/ResetPassword.jsx \
   resources/js/Pages/Auth/VerifyEmail.jsx \
   resources/js/Pages/Welcome.jsx \
   resources/js/Pages/Profile/Partials/DeleteUserForm.jsx

rm tests/Feature/Auth/RegistrationTest.php \
   tests/Feature/Auth/PasswordResetTest.php \
   tests/Feature/Auth/EmailVerificationTest.php \
   tests/Feature/ExampleTest.php \
   tests/Unit/ExampleTest.php
```

- [ ] **Step 4: Reescribir `routes/auth.php`**

Reemplazar el contenido completo por:

```php
<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\PasswordController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store']);
});

Route::middleware('auth')->group(function () {
    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);

    Route::put('password', [PasswordController::class, 'update'])->name('password.update');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
```

- [ ] **Step 5: Reescribir `routes/web.php`**

Reemplazar el contenido completo por:

```php
<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Auth::check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::middleware('auth')->group(function () {
    // Replaced by DashboardController in Task 6.
    Route::get('/dashboard', fn () => Inertia::render('Dashboard'))->name('dashboard');

    Route::get('/perfil', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/perfil', [ProfileController::class, 'update'])->name('profile.update');
});

require __DIR__.'/auth.php';
```

> El middleware `verified` desaparece de `/dashboard`: sin verificación de email no tiene a qué apuntar.

- [ ] **Step 6: Quitar `destroy()` de `ProfileController`**

Abrir `app/Http/Controllers/ProfileController.php`. Eliminar el método `destroy()` completo. Revisar los `use` que queden huérfanos y borrarlos — `Illuminate\Support\Facades\Auth` y `Illuminate\Support\Facades\Redirect` suelen quedar sin uso tras quitar `destroy()`; confirmarlo leyendo el archivo antes de borrar cada import.

- [ ] **Step 7: Corregir `tests/Feature/ProfileTest.php`**

El archivo de Breeze usa la URL `/profile` y contiene tests de borrado de cuenta. Aplicar dos cambios:

1. Reemplazar todas las apariciones de `'/profile'` por `'/perfil'`.
2. Eliminar los bloques `it('...deletes their account')` y `it('...correct password must be provided to delete account')` completos.
3. Si algún test asserta sobre `email_verified_at` volviendo a `null` al cambiar el email, dejarlo: ese comportamiento de `ProfileUpdateRequest` sigue vigente y es inofensivo.

- [ ] **Step 8: Correr los tests**

Run: `php artisan test tests/Feature/Auth/RemovedRoutesTest.php tests/Feature/ProfileTest.php`
Expected: PASS — 8 tests en `RemovedRoutesTest` (el `with()` expande a 7 casos) y `ProfileTest` verde.

- [ ] **Step 9: Correr la suite completa**

Run: `php artisan test`
Expected: PASS. Si algo falla, será por una referencia a una ruta eliminada — buscarla con `grep -rn "register\|forgot-password\|verify-email" tests/ resources/js/` y corregirla.

- [ ] **Step 10: Commit**

```bash
./vendor/bin/pint --dirty
git add -A
git commit -m "Remove public registration, password reset and email verification

Deletes the six Breeze controllers, their Inertia pages and their tests.
The routes are gone rather than redirected, so /register and friends
answer 404 and Route::has('register') is false.

Also drops self-service account deletion: taking a user out of the
system is an Admin and Superadmin responsibility. Web paths move to
Spanish (/perfil); route names stay in English.

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

### Task 4: Endurecer el login

**Files:**
- Modify: `app/Http/Requests/Auth/LoginRequest.php`
- Test: `tests/Feature/Auth/AuthenticationTest.php`

**Interfaces:**
- Consumes: `User::$is_active` y `User::$last_login_at` de la Tarea 1.
- Produces: `LoginRequest::authenticate()` que rechaza usuarios inactivos y sella `last_login_at`.

- [ ] **Step 1: Escribir el test que falla**

Agregar al final de `tests/Feature/Auth/AuthenticationTest.php`:

```php
it('refuses to sign in a disabled user', function () {
    $user = User::factory()->inactive()->create();

    $response = $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('tells a disabled user to contact an administrator', function () {
    $user = User::factory()->inactive()->create();

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertSessionHasErrors([
        'email' => 'Tu cuenta está deshabilitada. Contactá a un administrador.',
    ]);
});

it('refuses to sign in a soft deleted user', function () {
    $user = User::factory()->create();
    $user->delete();

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('stamps last_login_at on a successful sign in', function () {
    $user = User::factory()->create();

    expect($user->last_login_at)->toBeNull();

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    expect($user->fresh()->last_login_at)->not->toBeNull();
});

it('leaves last_login_at untouched when the password is wrong', function () {
    $user = User::factory()->create();

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    expect($user->fresh()->last_login_at)->toBeNull();
});
```

Verificar que el archivo tenga `use App\Models\User;` en la cabecera; si no, agregarlo.

- [ ] **Step 2: Correr el test para verlo fallar**

Run: `php artisan test tests/Feature/Auth/AuthenticationTest.php`
Expected: FAIL — el usuario inactivo inicia sesión igual y `last_login_at` sigue en `null`.

- [ ] **Step 3: Modificar `LoginRequest::authenticate()`**

En `app/Http/Requests/Auth/LoginRequest.php`, reemplazar el método `authenticate()` completo por:

```php
    /**
     * Attempt to authenticate the request's credentials.
     *
     * Soft deleted users never reach the is_active check: the SoftDeletes
     * global scope keeps Eloquent from finding them in the first place.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        if (! Auth::attempt($this->only('email', 'password'), $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        $user = Auth::user();

        if (! $user->is_active) {
            Auth::logout();

            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => 'Tu cuenta está deshabilitada. Contactá a un administrador.',
            ]);
        }

        $user->forceFill(['last_login_at' => now()])->save();

        RateLimiter::clear($this->throttleKey());
    }
```

- [ ] **Step 4: Correr los tests**

Run: `php artisan test tests/Feature/Auth/AuthenticationTest.php`
Expected: PASS — los tests originales de Breeze más los cinco nuevos.

- [ ] **Step 5: Commit**

```bash
./vendor/bin/pint --dirty
git add app/Http/Requests/Auth/LoginRequest.php tests/Feature/Auth/AuthenticationTest.php
git commit -m "Block disabled users at login and stamp last_login_at

A user with is_active false authenticates and is immediately logged back
out with a Spanish message pointing them at an administrator. The failed
attempt still counts against the rate limiter, so the check cannot be
used to probe which accounts exist.

Soft deleted users need no explicit handling: the SoftDeletes global
scope keeps the auth provider from finding them at all.

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

### Task 5: Backend de usuarios (CRUD, estado, restauración, reseteo)

**Files:**
- Create: `app/Http/Requests/StoreUserRequest.php`
- Create: `app/Http/Requests/UpdateUserRequest.php`
- Create: `app/Http/Controllers/UserController.php`
- Create: `app/Http/Controllers/UserStatusController.php`
- Create: `app/Http/Controllers/UserRestoreController.php`
- Create: `app/Http/Controllers/UserPasswordController.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/UserManagementTest.php`

**Interfaces:**
- Consumes: `Role`, `User`, `UserPolicy` de las Tareas 1 y 2.
- Produces: rutas con nombre `users.index`, `users.create`, `users.store`, `users.edit`, `users.update`, `users.destroy`, `users.restore`, `users.status`, `users.password`.
- Produces: la página Inertia `Users/Index` recibe las props `users` (paginador de Laravel, cada registro con `id`, `name`, `email`, `initials`, `role`, `role_label`, `role_tone`, `is_active`, `is_self`, `deleted_at`, `last_login_at`, `created_at`, `can`), `filters` (`search`, `role`, `status`, `sort`, `direction`), `roleOptions` y `stats`.
- Produces: las páginas `Users/Create` y `Users/Edit` reciben `roleOptions`; `Users/Edit` recibe además `user`.

- [ ] **Step 1: Escribir el test que falla**

Crear `tests/Feature/UserManagementTest.php`:

```php
<?php

use App\Enums\Role;
use App\Models\User;

beforeEach(function () {
    $this->superadmin = User::factory()->superadmin()->create();
    $this->admin = User::factory()->admin()->create();
    $this->vendedor = User::factory()->vendedor()->create();
});

describe('listing', function () {
    it('refuses a vendedor', function () {
        $this->actingAs($this->vendedor)->get('/usuarios')->assertForbidden();
    });

    it('refuses a guest', function () {
        $this->get('/usuarios')->assertRedirect(route('login'));
    });

    it('shows the list to an admin', function () {
        $this->actingAs($this->admin)->get('/usuarios')->assertOk();
    });

    it('filters by search term', function () {
        User::factory()->create(['name' => 'Rosa Mosqueta', 'email' => 'rosa@aroma.test']);

        $this->actingAs($this->admin)
            ->get('/usuarios?search=Mosqueta')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('users.data', 1)
                ->where('users.data.0.name', 'Rosa Mosqueta'));
    });

    it('filters by role', function () {
        $this->actingAs($this->superadmin)
            ->get('/usuarios?role=admin')
            ->assertInertia(fn ($page) => $page
                ->has('users.data', 1)
                ->where('users.data.0.role', 'admin'));
    });

    it('filters by status', function () {
        User::factory()->inactive()->create();
        $trashed = User::factory()->create();
        $trashed->delete();

        $this->actingAs($this->superadmin)
            ->get('/usuarios?status=inactivos')
            ->assertInertia(fn ($page) => $page->has('users.data', 1));

        $this->actingAs($this->superadmin)
            ->get('/usuarios?status=eliminados')
            ->assertInertia(fn ($page) => $page->has('users.data', 1));

        // Default: only active, non-deleted.
        $this->actingAs($this->superadmin)
            ->get('/usuarios')
            ->assertInertia(fn ($page) => $page->has('users.data', 3));
    });

    it('marks the acting user as self and blocks destructive actions on them', function () {
        $this->actingAs($this->admin)
            ->get('/usuarios?search='.$this->admin->email)
            ->assertInertia(fn ($page) => $page
                ->where('users.data.0.is_self', true)
                ->where('users.data.0.can.delete', false)
                ->where('users.data.0.can.toggleStatus', false)
                ->where('users.data.0.can.update', true));
    });
});

describe('creating', function () {
    it('lets an admin create a vendedor', function () {
        $this->actingAs($this->admin)->post('/usuarios', [
            'name' => 'Nueva Vendedora',
            'email' => 'nueva@aroma.test',
            'role' => 'vendedor',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'is_active' => true,
        ])->assertRedirect(route('users.index'));

        expect(User::where('email', 'nueva@aroma.test')->first())
            ->not->toBeNull()
            ->role->toBe(Role::Vendedor);
    });

    it('refuses to let an admin mint a superadmin', function () {
        $this->actingAs($this->admin)->post('/usuarios', [
            'name' => 'Colado',
            'email' => 'colado@aroma.test',
            'role' => 'superadmin',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertSessionHasErrors('role');

        expect(User::where('email', 'colado@aroma.test')->exists())->toBeFalse();
    });

    it('lets a superadmin mint another superadmin', function () {
        $this->actingAs($this->superadmin)->post('/usuarios', [
            'name' => 'Segundo Super',
            'email' => 'super2@aroma.test',
            'role' => 'superadmin',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertRedirect(route('users.index'));

        expect(User::where('email', 'super2@aroma.test')->first()->role)
            ->toBe(Role::Superadmin);
    });

    it('refuses a vendedor', function () {
        $this->actingAs($this->vendedor)->post('/usuarios', [
            'name' => 'X',
            'email' => 'x@aroma.test',
            'role' => 'vendedor',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertForbidden();
    });

    it('rejects an email already used by a soft deleted user', function () {
        $trashed = User::factory()->create(['email' => 'vuelve@aroma.test']);
        $trashed->delete();

        $this->actingAs($this->admin)->post('/usuarios', [
            'name' => 'Otro',
            'email' => 'vuelve@aroma.test',
            'role' => 'vendedor',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertSessionHasErrors('email');
    });
});

describe('updating', function () {
    it('refuses an admin editing a superadmin', function () {
        $this->actingAs($this->admin)
            ->patch("/usuarios/{$this->superadmin->id}", [
                'name' => 'Hackeado',
                'email' => $this->superadmin->email,
                'role' => 'admin',
            ])->assertForbidden();

        expect($this->superadmin->fresh()->role)->toBe(Role::Superadmin);
    });

    it('refuses an admin promoting someone to superadmin', function () {
        $this->actingAs($this->admin)
            ->patch("/usuarios/{$this->vendedor->id}", [
                'name' => $this->vendedor->name,
                'email' => $this->vendedor->email,
                'role' => 'superadmin',
            ])->assertSessionHasErrors('role');

        expect($this->vendedor->fresh()->role)->toBe(Role::Vendedor);
    });

    it('lets an admin edit a vendedor', function () {
        $this->actingAs($this->admin)
            ->patch("/usuarios/{$this->vendedor->id}", [
                'name' => 'Nombre Corregido',
                'email' => $this->vendedor->email,
                'role' => 'vendedor',
            ])->assertRedirect(route('users.index'));

        expect($this->vendedor->fresh()->name)->toBe('Nombre Corregido');
    });
});

describe('status toggle', function () {
    it('disables without soft deleting', function () {
        $this->actingAs($this->admin)
            ->patch("/usuarios/{$this->vendedor->id}/estado")
            ->assertRedirect();

        $fresh = $this->vendedor->fresh();

        expect($fresh->is_active)->toBeFalse()
            ->and($fresh->deleted_at)->toBeNull();
    });

    it('re-enables a disabled user', function () {
        $target = User::factory()->inactive()->create();

        $this->actingAs($this->admin)->patch("/usuarios/{$target->id}/estado");

        expect($target->fresh()->is_active)->toBeTrue();
    });

    it('refuses to disable oneself', function () {
        $this->actingAs($this->admin)
            ->patch("/usuarios/{$this->admin->id}/estado")
            ->assertForbidden();

        expect($this->admin->fresh()->is_active)->toBeTrue();
    });

    it('allows disabling a superadmin while another active one remains', function () {
        $other = User::factory()->superadmin()->create();

        $this->actingAs($this->superadmin)
            ->patch("/usuarios/{$other->id}/estado")
            ->assertRedirect();

        expect($other->fresh()->is_active)->toBeFalse();
    });

    it('blocks the toggle when only one active superadmin remains', function () {
        $other = User::factory()->superadmin()->create();

        $this->actingAs($other)
            ->patch("/usuarios/{$this->superadmin->id}/estado")
            ->assertRedirect();

        // Now only $other is active. Nobody may disable them.
        $this->actingAs($this->admin)
            ->patch("/usuarios/{$other->id}/estado")
            ->assertSessionHasErrors('user');

        expect($other->fresh()->is_active)->toBeTrue();
    });
});

describe('deleting and restoring', function () {
    it('soft deletes without removing the row', function () {
        $this->actingAs($this->admin)
            ->delete("/usuarios/{$this->vendedor->id}")
            ->assertRedirect();

        expect(User::find($this->vendedor->id))->toBeNull()
            ->and(User::withTrashed()->find($this->vendedor->id))->not->toBeNull();
    });

    it('refuses to delete oneself', function () {
        $this->actingAs($this->admin)
            ->delete("/usuarios/{$this->admin->id}")
            ->assertForbidden();

        expect(User::find($this->admin->id))->not->toBeNull();
    });

    it('refuses to delete the last active superadmin', function () {
        $this->actingAs($this->admin)
            ->delete("/usuarios/{$this->superadmin->id}")
            ->assertForbidden();
    });

    it('restores a soft deleted user', function () {
        $this->vendedor->delete();

        $this->actingAs($this->admin)
            ->patch("/usuarios/{$this->vendedor->id}/restaurar")
            ->assertRedirect();

        expect(User::find($this->vendedor->id))->not->toBeNull();
    });

    it('returns 404 when acting on a soft deleted user through a normal route', function () {
        $this->vendedor->delete();

        $this->actingAs($this->admin)
            ->patch("/usuarios/{$this->vendedor->id}/estado")
            ->assertNotFound();
    });
});

describe('password reset by an administrator', function () {
    it('lets an admin reset a vendedor password', function () {
        $this->actingAs($this->admin)
            ->patch("/usuarios/{$this->vendedor->id}/contrasena", [
                'password' => 'NuevaClave123!',
                'password_confirmation' => 'NuevaClave123!',
            ])->assertRedirect();

        expect(Illuminate\Support\Facades\Hash::check('NuevaClave123!', $this->vendedor->fresh()->password))
            ->toBeTrue();
    });

    it('refuses an admin resetting a superadmin password', function () {
        $this->actingAs($this->admin)
            ->patch("/usuarios/{$this->superadmin->id}/contrasena", [
                'password' => 'NuevaClave123!',
                'password_confirmation' => 'NuevaClave123!',
            ])->assertForbidden();
    });
});
```

- [ ] **Step 2: Correr el test para verlo fallar**

Run: `php artisan test tests/Feature/UserManagementTest.php`
Expected: FAIL con 404 en todas las rutas — todavía no existen.

- [ ] **Step 3: Crear `StoreUserRequest`**

Crear `app/Http/Requests/StoreUserRequest.php`:

```php
<?php

namespace App\Http\Requests;

use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],

            // Checked against the whole table, soft deleted rows included,
            // so restoring a user can never collide with a newer account.
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')],

            'role' => ['required', Rule::in($this->assignableRoleValues())],
            'password' => ['required', 'confirmed', Password::defaults()],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'role.in' => 'No tenés permiso para asignar ese rol.',
            'email.unique' => 'Ya existe un usuario con ese correo.',
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function assignableRoleValues(): array
    {
        return array_map(
            fn (Role $role): string => $role->value,
            $this->user()->role->assignableRoles(),
        );
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => strtolower((string) $this->input('email')),
            'is_active' => $this->boolean('is_active'),
        ]);
    }
}
```

- [ ] **Step 4: Crear `UpdateUserRequest`**

Crear `app/Http/Requests/UpdateUserRequest.php`:

```php
<?php

namespace App\Http\Requests;

use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'string', 'lowercase', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($this->route('user')->id),
            ],
            'role' => ['required', Rule::in($this->assignableRoleValues())],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'role.in' => 'No tenés permiso para asignar ese rol.',
            'email.unique' => 'Ya existe un usuario con ese correo.',
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function assignableRoleValues(): array
    {
        return array_map(
            fn (Role $role): string => $role->value,
            $this->user()->role->assignableRoles(),
        );
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => strtolower((string) $this->input('email')),
            'is_active' => $this->boolean('is_active'),
        ]);
    }
}
```

- [ ] **Step 5: Crear `UserController`**

Crear `app/Http/Controllers/UserController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    /**
     * Columns the list may be ordered by, mapped to their database column.
     * Anything not in this map is ignored, which keeps the sort parameter
     * from reaching the query builder unchecked.
     *
     * @var array<string, string>
     */
    private const SORTABLE = [
        'name' => 'name',
        'role' => 'role',
        'last_login_at' => 'last_login_at',
        'created_at' => 'created_at',
    ];

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', User::class);

        $actor = $request->user();

        $search = trim((string) $request->string('search'));
        $role = $request->string('role')->toString();
        $status = $request->string('status')->toString() ?: 'activos';
        $sort = $request->string('sort')->toString();
        $sort = array_key_exists($sort, self::SORTABLE) ? $sort : 'name';
        $direction = $request->string('direction')->toString() === 'desc' ? 'desc' : 'asc';

        $users = User::query()
            ->when($status === 'eliminados', fn (Builder $q) => $q->onlyTrashed())
            ->when($status === 'activos', fn (Builder $q) => $q->where('is_active', true))
            ->when($status === 'inactivos', fn (Builder $q) => $q->where('is_active', false))
            ->when($search !== '', fn (Builder $q) => $q->where(
                fn (Builder $inner) => $inner
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
            ))
            ->when(
                Role::tryFrom($role) !== null,
                fn (Builder $q) => $q->where('role', $role)
            )
            ->orderBy(self::SORTABLE[$sort], $direction)
            ->paginate(15)
            ->withQueryString()
            ->through(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'initials' => $user->initials(),
                'role' => $user->role->value,
                'role_label' => $user->role->label(),
                'role_tone' => $user->role->tone(),
                'is_active' => $user->is_active,
                'is_self' => $actor->is($user),
                'deleted_at' => $user->deleted_at?->toIso8601String(),
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'created_at' => $user->created_at->toIso8601String(),
                'can' => [
                    'update' => $actor->can('update', $user),
                    'delete' => $actor->can('delete', $user),
                    'restore' => $actor->can('restore', $user),
                    'toggleStatus' => $actor->can('toggleStatus', $user),
                    'resetPassword' => $actor->can('resetPassword', $user),
                ],
            ]);

        return Inertia::render('Users/Index', [
            'users' => $users,
            'filters' => [
                'search' => $search,
                'role' => $role,
                'status' => $status,
                'sort' => $sort,
                'direction' => $direction,
            ],
            'roleOptions' => Role::options(...$actor->role->assignableRoles()),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', User::class);

        return Inertia::render('Users/Create', [
            'roleOptions' => Role::options(...$request->user()->role->assignableRoles()),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $this->authorize('create', User::class);

        User::create($request->safe()->only(['name', 'email', 'password', 'role', 'is_active']));

        return to_route('users.index')->with('success', 'Usuario creado.');
    }

    public function edit(Request $request, User $user): Response
    {
        $this->authorize('update', $user);

        return Inertia::render('Users/Edit', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
                'is_active' => $user->is_active,
            ],
            'roleOptions' => Role::options(...$request->user()->role->assignableRoles()),
            'canResetPassword' => $request->user()->can('resetPassword', $user),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $user->update($request->safe()->only(['name', 'email', 'role', 'is_active']));

        return to_route('users.index')->with('success', 'Usuario actualizado.');
    }

    public function destroy(User $user): RedirectResponse
    {
        $this->authorize('delete', $user);

        $this->ensureNotTheLastActiveSuperadmin($user);

        $user->delete();

        return to_route('users.index')->with('success', 'Usuario eliminado.');
    }

    /**
     * The system must always keep one Superadmin able to sign in. This is
     * not a question of authority — not even a legitimate Superadmin may
     * do it — so it lives here rather than in the policy.
     *
     * @throws ValidationException
     */
    private function ensureNotTheLastActiveSuperadmin(User $user): void
    {
        if (! $user->isSuperadmin() || ! $user->is_active) {
            return;
        }

        if (User::active()->where('role', Role::Superadmin)->count() > 1) {
            return;
        }

        throw ValidationException::withMessages([
            'user' => 'No podés dejar el sistema sin ningún Superadmin activo.',
        ]);
    }
}
```

> Nota: `ensureNotTheLastActiveSuperadmin()` es privado y `UserStatusController` necesita la misma regla. En el Step 6 se duplica deliberadamente en ese controlador con el mismo mensaje; son cuatro líneas y extraerlas a una clase compartida por dos usos sería prematuro. Si aparece un tercer uso, mover a `app/Support/SuperadminGuard.php`.

- [ ] **Step 6: Crear los tres controladores de acción**

Crear `app/Http/Controllers/UserStatusController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class UserStatusController extends Controller
{
    public function update(User $user): RedirectResponse
    {
        $this->authorize('toggleStatus', $user);

        if ($user->is_active) {
            $this->ensureNotTheLastActiveSuperadmin($user);
        }

        $user->update(['is_active' => ! $user->is_active]);

        return back()->with(
            'success',
            $user->is_active ? 'Usuario habilitado.' : 'Usuario deshabilitado.',
        );
    }

    /**
     * @throws ValidationException
     */
    private function ensureNotTheLastActiveSuperadmin(User $user): void
    {
        if (! $user->isSuperadmin()) {
            return;
        }

        if (User::active()->where('role', Role::Superadmin)->count() > 1) {
            return;
        }

        throw ValidationException::withMessages([
            'user' => 'No podés dejar el sistema sin ningún Superadmin activo.',
        ]);
    }
}
```

Crear `app/Http/Controllers/UserRestoreController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;

class UserRestoreController extends Controller
{
    public function update(User $user): RedirectResponse
    {
        $this->authorize('restore', $user);

        $user->restore();

        return back()->with('success', 'Usuario restaurado.');
    }
}
```

Crear `app/Http/Controllers/UserPasswordController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

class UserPasswordController extends Controller
{
    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorize('resetPassword', $user);

        $validated = $request->validate([
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user->update(['password' => $validated['password']]);

        return back()->with('success', 'Contraseña restablecida.');
    }
}
```

- [ ] **Step 7: Registrar las rutas**

En `routes/web.php`, dentro del grupo `Route::middleware('auth')`, agregar debajo de las rutas de perfil:

```php
    Route::get('/usuarios', [UserController::class, 'index'])->name('users.index');
    Route::get('/usuarios/crear', [UserController::class, 'create'])->name('users.create');
    Route::post('/usuarios', [UserController::class, 'store'])->name('users.store');
    Route::get('/usuarios/{user}/editar', [UserController::class, 'edit'])->name('users.edit');
    Route::patch('/usuarios/{user}', [UserController::class, 'update'])->name('users.update');
    Route::delete('/usuarios/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    Route::patch('/usuarios/{user}/estado', [UserStatusController::class, 'update'])->name('users.status');
    Route::patch('/usuarios/{user}/contrasena', [UserPasswordController::class, 'update'])->name('users.password');

    // The only route that resolves soft deleted users: everything else
    // answers 404 for them rather than acting on a deleted record.
    Route::patch('/usuarios/{user}/restaurar', [UserRestoreController::class, 'update'])
        ->withTrashed()
        ->name('users.restore');
```

Agregar los `use` en la cabecera del archivo:

```php
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserPasswordController;
use App\Http\Controllers\UserRestoreController;
use App\Http\Controllers\UserStatusController;
```

> Orden importante: `/usuarios/crear` va **antes** de `/usuarios/{user}/editar` no por conflicto (los prefijos difieren) sino por legibilidad. Sí importa que ninguna ruta sea `/usuarios/{user}` con GET, porque colisionaría con `/usuarios/crear`.

- [ ] **Step 8: Verificar que `authorize()` esté disponible**

`app/Http/Controllers/Controller.php` en Laravel 13 puede venir vacío, sin el trait `AuthorizesRequests`. Verificar y, si falta, dejarlo así:

```php
<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

abstract class Controller
{
    use AuthorizesRequests;
}
```

- [ ] **Step 9: Correr los tests**

Run: `php artisan test tests/Feature/UserManagementTest.php`
Expected: PASS — 24 tests.

- [ ] **Step 10: Commit**

```bash
./vendor/bin/pint --dirty
git add app/Http/Controllers app/Http/Requests routes/web.php tests/Feature/UserManagementTest.php
git commit -m "Add user management backend with role and integrity guards

CRUD plus status toggle, restore and administrator password reset. Two
kinds of guard are enforced in different places on purpose: authority
questions go through UserPolicy (403), while the rule that the system
must always keep one active Superadmin lives in the controllers (422),
because not even a legitimate Superadmin may break it.

Sorting is restricted to a whitelist map, and the email uniqueness rule
covers soft deleted rows so a restore can never collide.

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

### Task 6: Dashboard backend y props compartidas de Inertia

**Files:**
- Create: `app/Http/Controllers/DashboardController.php`
- Modify: `app/Http/Middleware/HandleInertiaRequests.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/DashboardTest.php`

**Interfaces:**
- Produces: props compartidas `auth.user` (`id`, `name`, `email`, `initials`, `role`, `role_label`, `can.viewUsers`, `can.createUsers`) y `flash` (`success`, `error`).
- Produces: la página `Dashboard` recibe `stats` (`total`, `active`, `inactive`, `administrators`), `roleDistribution` (array de `{role, label, tone, count}`) y `recentLogins` (array de `{id, name, initials, role_label, role_tone, last_login_at}`). Para un Vendedor las tres llegan como `null`.

- [ ] **Step 1: Escribir el test que falla**

Crear `tests/Feature/DashboardTest.php`:

```php
<?php

use App\Models\User;

it('redirects guests to login', function () {
    $this->get('/dashboard')->assertRedirect(route('login'));
});

it('gives an admin real metrics', function () {
    User::factory()->count(3)->create();
    User::factory()->inactive()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Dashboard')
            ->where('stats.total', 5)
            ->where('stats.active', 4)
            ->where('stats.inactive', 1)
            ->where('stats.administrators', 1));
});

it('excludes soft deleted users from the metrics', function () {
    $admin = User::factory()->admin()->create();
    $gone = User::factory()->create();
    $gone->delete();

    $this->actingAs($admin)
        ->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('stats.total', 1));
});

it('counts both superadmins and admins as administrators', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->superadmin()->create();
    User::factory()->vendedor()->create();

    $this->actingAs($admin)
        ->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('stats.administrators', 2));
});

it('lists the five most recent logins newest first', function () {
    $admin = User::factory()->admin()->create(['last_login_at' => now()->subDay()]);
    User::factory()->create(['last_login_at' => now()]);
    User::factory()->count(6)->create(['last_login_at' => now()->subWeek()]);
    User::factory()->create(['last_login_at' => null]);

    $this->actingAs($admin)
        ->get('/dashboard')
        ->assertInertia(fn ($page) => $page->has('recentLogins', 5));
});

it('withholds user metrics from a vendedor', function () {
    $this->actingAs(User::factory()->vendedor()->create())
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('stats', null)
            ->where('roleDistribution', null)
            ->where('recentLogins', null));
});

it('shares the acting user role and permissions on every page', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get('/dashboard')
        ->assertInertia(fn ($page) => $page
            ->where('auth.user.role', 'admin')
            ->where('auth.user.role_label', 'Admin')
            ->where('auth.user.can.viewUsers', true)
            ->where('auth.user.can.createUsers', true));
});

it('shares a vendedor without user permissions', function () {
    $this->actingAs(User::factory()->vendedor()->create())
        ->get('/dashboard')
        ->assertInertia(fn ($page) => $page
            ->where('auth.user.can.viewUsers', false)
            ->where('auth.user.can.createUsers', false));
});

it('shares no user for a guest', function () {
    $this->get('/login')
        ->assertInertia(fn ($page) => $page->where('auth.user', null));
});
```

- [ ] **Step 2: Correr el test para verlo fallar**

Run: `php artisan test tests/Feature/DashboardTest.php`
Expected: FAIL — la prop `stats` no existe y `auth.user` es el modelo crudo, sin `role_label` ni `can`.

- [ ] **Step 3: Crear `DashboardController`**

Crear `app/Http/Controllers/DashboardController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $canSeeMetrics = $request->user()->can('viewAny', User::class);

        return Inertia::render('Dashboard', [
            'stats' => $canSeeMetrics ? $this->stats() : null,
            'roleDistribution' => $canSeeMetrics ? $this->roleDistribution() : null,
            'recentLogins' => $canSeeMetrics ? $this->recentLogins() : null,
        ]);
    }

    /**
     * @return array{total: int, active: int, inactive: int, administrators: int}
     */
    private function stats(): array
    {
        return [
            'total' => User::count(),
            'active' => User::active()->count(),
            'inactive' => User::where('is_active', false)->count(),
            'administrators' => User::whereIn('role', [Role::Superadmin, Role::Admin])->count(),
        ];
    }

    /**
     * @return array<int, array{role: string, label: string, tone: string, count: int}>
     */
    private function roleDistribution(): array
    {
        $counts = User::query()
            ->selectRaw('role, count(*) as aggregate')
            ->groupBy('role')
            ->pluck('aggregate', 'role');

        return array_map(fn (Role $role): array => [
            'role' => $role->value,
            'label' => $role->label(),
            'tone' => $role->tone(),
            'count' => (int) ($counts[$role->value] ?? 0),
        ], Role::cases());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function recentLogins(): array
    {
        return User::query()
            ->whereNotNull('last_login_at')
            ->orderByDesc('last_login_at')
            ->take(5)
            ->get()
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'initials' => $user->initials(),
                'role_label' => $user->role->label(),
                'role_tone' => $user->role->tone(),
                'last_login_at' => $user->last_login_at->toIso8601String(),
            ])
            ->all();
    }
}
```

- [ ] **Step 4: Actualizar `HandleInertiaRequests`**

Reemplazar el método `share()` de `app/Http/Middleware/HandleInertiaRequests.php` por:

```php
    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user === null ? null : [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'initials' => $user->initials(),
                    'role' => $user->role->value,
                    'role_label' => $user->role->label(),
                    'can' => [
                        'viewUsers' => $user->can('viewAny', User::class),
                        'createUsers' => $user->can('create', User::class),
                    ],
                ],
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
```

Agregar `use App\Models\User;` a la cabecera del archivo.

- [ ] **Step 5: Apuntar la ruta al controlador**

En `routes/web.php`, reemplazar la línea del closure temporal:

```php
    // Replaced by DashboardController in Task 6.
    Route::get('/dashboard', fn () => Inertia::render('Dashboard'))->name('dashboard');
```

por:

```php
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
```

Agregar `use App\Http\Controllers\DashboardController;` y eliminar `use Inertia\Inertia;` si queda sin uso.

- [ ] **Step 6: Correr los tests**

Run: `php artisan test tests/Feature/DashboardTest.php`
Expected: PASS — 9 tests.

- [ ] **Step 7: Correr la suite completa**

Run: `php artisan test`
Expected: PASS, backend completo.

- [ ] **Step 8: Commit**

```bash
./vendor/bin/pint --dirty
git add app/Http/Controllers/DashboardController.php app/Http/Middleware/HandleInertiaRequests.php routes/web.php tests/Feature/DashboardTest.php
git commit -m "Add dashboard metrics and role-aware shared Inertia props

Every dashboard figure comes from the users table; nothing is invented.
A Vendedor receives null for all three metric props rather than a
filtered view, so the frontend has no partial data to misread.

Shared props now carry the role label and two permission booleans, which
is what lets the sidebar hide destinations the user cannot reach.

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

### Task 7: Tailwind v4, shadcn/ui y el shell de la aplicación

Esta tarea es la más grande y **no admite estados intermedios**: la migración de Tailwind v3 a v4 rompe el build hasta que está completa. El criterio de terminación es `npm run build` en verde.

**Files:**
- Delete: `tailwind.config.js`, `postcss.config.js`
- Delete: los 12 componentes de Breeze en `resources/js/Components/`
- Delete: `resources/js/Layouts/AuthenticatedLayout.jsx`
- Modify: `package.json`, `vite.config.js`, `resources/css/app.css`, `resources/views/app.blade.php`, `resources/js/app.jsx`
- Create: `components.json`, `resources/js/lib/utils.js`
- Create: `resources/js/Components/ui/*.jsx` (vía CLI de shadcn)
- Create: `resources/js/Components/{ThemeProvider,ThemeToggle,AppSidebar,AppTopbar,RoleBadge,StatusBadge,StatCard,PageHeader,EmptyState,ConfirmDialog}.jsx`
- Create: `resources/js/Layouts/AppLayout.jsx`
- Modify: `resources/js/Layouts/GuestLayout.jsx`
- Modify: `resources/js/Pages/Dashboard.jsx`, `resources/js/Pages/Profile/Edit.jsx` y sus partials, `resources/js/Pages/Auth/{Login,ConfirmPassword}.jsx` (a mínimos funcionales; se completan en las Tareas 8–11)

**Interfaces:**
- Produces: `cn(...inputs)` desde `@/lib/utils`.
- Produces: `<ThemeProvider>` y `useTheme()` con `{ theme, setTheme }`, donde `theme` es `'light' | 'dark' | 'system'`.
- Produces: `<AppLayout title="..." breadcrumbs={[{label, href?}]}>{children}</AppLayout>`.
- Produces: `<StatCard label icon tone value />` con `tone` en `'primary' | 'success' | 'warning' | 'secondary' | 'info' | 'danger'`.
- Produces: `<RoleBadge label tone />`, `<StatusBadge isActive deletedAt />`.
- Produces: `<PageHeader title description action />`, `<EmptyState icon title description action />`.
- Produces: `<ConfirmDialog open onOpenChange title description confirmLabel onConfirm variant />`.

- [ ] **Step 1: Cambiar las dependencias**

```bash
npm uninstall tailwindcss postcss autoprefixer @tailwindcss/forms @headlessui/react
npm install -D tailwindcss@^4 @tailwindcss/vite@^4 tw-animate-css
npm install class-variance-authority clsx tailwind-merge lucide-react sonner recharts @fontsource/poppins
rm tailwind.config.js postcss.config.js
```

- [ ] **Step 2: Configurar Vite**

Reemplazar el contenido completo de `vite.config.js` por:

```js
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';
import path from 'node:path';

export default defineConfig({
    plugins: [
        laravel({
            input: 'resources/js/app.jsx',
            refresh: true,
        }),
        react(),
        tailwindcss(),
    ],
    resolve: {
        // jsconfig.json only informs the editor. The build needs this.
        alias: {
            '@': path.resolve(__dirname, './resources/js'),
        },
    },
});
```

- [ ] **Step 3: Escribir los tokens de diseño**

Reemplazar el contenido completo de `resources/css/app.css` por:

```css
@import 'tailwindcss';
@import 'tw-animate-css';

@import '@fontsource/poppins/400.css';
@import '@fontsource/poppins/500.css';
@import '@fontsource/poppins/600.css';
@import '@fontsource/poppins/700.css';

@custom-variant dark (&:is(.dark *));

/* Values transcribed from the Gymove template stylesheet, with two
   corrections: muted text and dark-mode primary both failed WCAG AA.
   See §3.2 of the design spec. */
:root {
    --background: #f4f5f9;
    --foreground: #222b40;
    --card: #ffffff;
    --card-foreground: #222b40;
    --popover: #ffffff;
    --popover-foreground: #222b40;

    --primary: #1e3fb4;
    --primary-foreground: #ffffff;
    --primary-soft: rgb(30 63 180 / 0.1);

    --secondary: #a02cfa;
    --secondary-foreground: #ffffff;
    --secondary-soft: rgb(160 44 250 / 0.1);

    --success: #2bc155;
    --success-foreground: #ffffff;
    --success-soft: rgb(43 193 85 / 0.12);

    --warning: #ffbc11;
    --warning-foreground: #222b40;
    --warning-soft: rgb(255 188 17 / 0.15);

    --danger: #f94687;
    --danger-foreground: #ffffff;
    --danger-soft: rgb(249 70 135 / 0.12);

    --info: #1ea7c5;
    --info-foreground: #ffffff;
    --info-soft: rgb(30 167 197 / 0.12);

    --muted: #eef0f6;
    /* Template ships #7e7e7e = 4.06:1 on white, below the 4.5:1 floor. */
    --muted-foreground: #64748b;

    --border: #e7e7e7;
    --input: #e7e7e7;
    --ring: #1e3fb4;

    --sidebar: #ffffff;
    --sidebar-foreground: #222b40;
    --sidebar-border: #e7e7e7;
    --sidebar-accent: rgb(30 63 180 / 0.08);
    --sidebar-accent-foreground: #1e3fb4;

    --brand-gradient: linear-gradient(135deg, #1e3fb4 0%, #a02cfa 100%);

    --radius: 0.5rem;
    --radius-card: 0.75rem;
}

.dark {
    --background: #111217;
    --foreground: #f8fafc;
    --card: #1b1d28;
    --card-foreground: #f8fafc;
    --popover: #22242f;
    --popover-foreground: #f8fafc;

    /* Template lightens primary to #788CD2 = 3.25:1 on white text. */
    --primary: #3d5af1;
    --primary-foreground: #ffffff;
    --primary-soft: rgb(61 90 241 / 0.18);

    --secondary: #c680fc;
    --secondary-foreground: #111217;
    --secondary-soft: rgb(198 128 252 / 0.18);

    --success: #5bd97f;
    --success-foreground: #111217;
    --success-soft: rgb(91 217 127 / 0.18);

    --warning: #ffd770;
    --warning-foreground: #111217;
    --warning-soft: rgb(255 215 112 / 0.18);

    --danger: #fb90b7;
    --danger-foreground: #111217;
    --danger-soft: rgb(251 144 183 / 0.18);

    --info: #78cadc;
    --info-foreground: #111217;
    --info-soft: rgb(120 202 220 / 0.18);

    --muted: #23262f;
    --muted-foreground: #94a3b8;

    --border: #2e313e;
    --input: #3f4354;
    --ring: #3d5af1;

    --sidebar: #171923;
    --sidebar-foreground: #f8fafc;
    --sidebar-border: #2e313e;
    --sidebar-accent: rgb(61 90 241 / 0.18);
    --sidebar-accent-foreground: #8da2fb;
}

@theme inline {
    --font-sans: 'Poppins', ui-sans-serif, system-ui, sans-serif;

    --color-background: var(--background);
    --color-foreground: var(--foreground);
    --color-card: var(--card);
    --color-card-foreground: var(--card-foreground);
    --color-popover: var(--popover);
    --color-popover-foreground: var(--popover-foreground);

    --color-primary: var(--primary);
    --color-primary-foreground: var(--primary-foreground);
    --color-primary-soft: var(--primary-soft);
    --color-secondary: var(--secondary);
    --color-secondary-foreground: var(--secondary-foreground);
    --color-secondary-soft: var(--secondary-soft);
    --color-success: var(--success);
    --color-success-foreground: var(--success-foreground);
    --color-success-soft: var(--success-soft);
    --color-warning: var(--warning);
    --color-warning-foreground: var(--warning-foreground);
    --color-warning-soft: var(--warning-soft);
    --color-danger: var(--danger);
    --color-danger-foreground: var(--danger-foreground);
    --color-danger-soft: var(--danger-soft);
    --color-destructive: var(--danger);
    --color-destructive-foreground: var(--danger-foreground);
    --color-info: var(--info);
    --color-info-foreground: var(--info-foreground);
    --color-info-soft: var(--info-soft);

    --color-muted: var(--muted);
    --color-muted-foreground: var(--muted-foreground);
    --color-accent: var(--muted);
    --color-accent-foreground: var(--foreground);
    --color-border: var(--border);
    --color-input: var(--input);
    --color-ring: var(--ring);

    --color-sidebar: var(--sidebar);
    --color-sidebar-foreground: var(--sidebar-foreground);
    --color-sidebar-border: var(--sidebar-border);
    --color-sidebar-accent: var(--sidebar-accent);
    --color-sidebar-accent-foreground: var(--sidebar-accent-foreground);
    --color-sidebar-primary: var(--primary);
    --color-sidebar-primary-foreground: var(--primary-foreground);
    --color-sidebar-ring: var(--ring);

    --radius-sm: calc(var(--radius) - 2px);
    --radius-md: var(--radius);
    --radius-lg: var(--radius-card);
    --radius-xl: calc(var(--radius-card) + 4px);
}

@layer base {
    * {
        @apply border-border;
    }

    body {
        @apply bg-background text-foreground font-sans antialiased;
        font-size: 0.875rem;
    }

    /* 16px keeps iOS from zooming the viewport when a field takes focus. */
    @media (max-width: 767px) {
        input,
        select,
        textarea {
            font-size: 1rem;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        *,
        *::before,
        *::after {
            animation-duration: 0.01ms !important;
            animation-iteration-count: 1 !important;
            transition-duration: 0.01ms !important;
            scroll-behavior: auto !important;
        }
    }
}
```

- [ ] **Step 4: Crear `cn()` y la configuración de shadcn**

Crear `resources/js/lib/utils.js`:

```js
import { clsx } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs) {
    return twMerge(clsx(inputs));
}
```

Crear `components.json` en la raíz:

```json
{
    "$schema": "https://ui.shadcn.com/schema.json",
    "style": "new-york",
    "rsc": false,
    "tsx": false,
    "tailwind": {
        "config": "",
        "css": "resources/css/app.css",
        "baseColor": "slate",
        "cssVariables": true,
        "prefix": ""
    },
    "aliases": {
        "components": "@/Components",
        "utils": "@/lib/utils",
        "ui": "@/Components/ui",
        "lib": "@/lib",
        "hooks": "@/hooks"
    },
    "iconLibrary": "lucide"
}
```

- [ ] **Step 5: Instalar las primitivas de shadcn**

```bash
npx shadcn@latest add button card input label select table badge avatar dropdown-menu dialog alert-dialog sheet separator tabs tooltip skeleton switch sidebar sonner chart --yes
```

Si el CLI ofrece sobrescribir `resources/css/app.css`, **rechazar**: los tokens del Step 3 son la fuente de verdad. Si igualmente lo modifica, revertir con `git checkout resources/css/app.css` y agregar a mano solo lo que falte.

Verificar que los archivos aparezcan en `resources/js/Components/ui/`. Si el CLI los deja en `resources/js/components/ui/` (minúscula), moverlos y corregir los imports:

```bash
git mv resources/js/components/ui resources/js/Components/ui
```

- [ ] **Step 6: Borrar los componentes de Breeze**

```bash
rm resources/js/Components/ApplicationLogo.jsx \
   resources/js/Components/Checkbox.jsx \
   resources/js/Components/DangerButton.jsx \
   resources/js/Components/Dropdown.jsx \
   resources/js/Components/InputError.jsx \
   resources/js/Components/InputLabel.jsx \
   resources/js/Components/Modal.jsx \
   resources/js/Components/NavLink.jsx \
   resources/js/Components/PrimaryButton.jsx \
   resources/js/Components/ResponsiveNavLink.jsx \
   resources/js/Components/SecondaryButton.jsx \
   resources/js/Components/TextInput.jsx \
   resources/js/Layouts/AuthenticatedLayout.jsx
```

- [ ] **Step 7: Script anti-FOUC y fuente en el Blade**

Reemplazar el contenido completo de `resources/views/app.blade.php` por:

```blade
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title inertia>{{ config('app.name', 'Aroma System') }}</title>

        {{-- Applies the theme before first paint. Without this, reloading
             in dark mode shows a white flash while React boots. Must stay
             inline and render-blocking. --}}
        <script>
            (function () {
                try {
                    var stored = localStorage.getItem('aroma-theme');
                    var prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                    var dark = stored === 'dark' || ((!stored || stored === 'system') && prefersDark);
                    document.documentElement.classList.toggle('dark', dark);
                    document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
                } catch (e) {
                    // localStorage unavailable (private mode): fall back to light.
                }
            })();
        </script>

        @routes
        @viteReactRefresh
        @vite(['resources/js/app.jsx', "resources/js/Pages/{$page['component']}.jsx"])
        @inertiaHead
    </head>
    <body class="min-h-dvh bg-background text-foreground antialiased">
        @inertia
    </body>
</html>
```

> La fuente ya no viene de `fonts.bunny.net`: Poppins se importa desde `@fontsource/poppins` en `app.css` y se sirve local.

- [ ] **Step 8: Crear el `ThemeProvider`**

Crear `resources/js/Components/ThemeProvider.jsx`:

```jsx
import { createContext, useCallback, useContext, useEffect, useState } from 'react';

const STORAGE_KEY = 'aroma-theme';

const ThemeContext = createContext({ theme: 'system', setTheme: () => {} });

function resolve(theme) {
    if (theme !== 'system') {
        return theme;
    }

    return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
}

function apply(theme) {
    const dark = resolve(theme) === 'dark';

    document.documentElement.classList.toggle('dark', dark);
    document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
}

export function ThemeProvider({ children }) {
    const [theme, setThemeState] = useState(() => {
        try {
            return localStorage.getItem(STORAGE_KEY) ?? 'system';
        } catch {
            return 'system';
        }
    });

    const setTheme = useCallback((next) => {
        setThemeState(next);

        try {
            localStorage.setItem(STORAGE_KEY, next);
        } catch {
            // Private mode: the choice simply will not survive a reload.
        }

        apply(next);
    }, []);

    // Follow the OS while the preference is 'system'.
    useEffect(() => {
        if (theme !== 'system') {
            return;
        }

        const query = window.matchMedia('(prefers-color-scheme: dark)');
        const onChange = () => apply('system');

        query.addEventListener('change', onChange);

        return () => query.removeEventListener('change', onChange);
    }, [theme]);

    return (
        <ThemeContext.Provider value={{ theme, setTheme }}>
            {children}
        </ThemeContext.Provider>
    );
}

export function useTheme() {
    return useContext(ThemeContext);
}
```

- [ ] **Step 9: Crear el `ThemeToggle`**

Crear `resources/js/Components/ThemeToggle.jsx`:

```jsx
import { Check, Monitor, Moon, Sun } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import { useTheme } from '@/Components/ThemeProvider';

const OPTIONS = [
    { value: 'light', label: 'Claro', icon: Sun },
    { value: 'dark', label: 'Oscuro', icon: Moon },
    { value: 'system', label: 'Sistema', icon: Monitor },
];

export default function ThemeToggle() {
    const { theme, setTheme } = useTheme();

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="ghost" size="icon" aria-label="Cambiar tema">
                    <Sun className="size-5 dark:hidden" />
                    <Moon className="hidden size-5 dark:block" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                {OPTIONS.map(({ value, label, icon: Icon }) => (
                    <DropdownMenuItem key={value} onSelect={() => setTheme(value)}>
                        <Icon className="size-4" />
                        <span className="flex-1">{label}</span>
                        {theme === value && <Check className="size-4" />}
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
```

- [ ] **Step 10: Crear los componentes de dominio**

Crear `resources/js/Components/RoleBadge.jsx`:

```jsx
import { cn } from '@/lib/utils';

const TONES = {
    primary: 'bg-primary-soft text-primary',
    secondary: 'bg-secondary-soft text-secondary',
    info: 'bg-info-soft text-info',
};

export default function RoleBadge({ label, tone = 'info' }) {
    return (
        <span
            className={cn(
                'inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium',
                TONES[tone] ?? TONES.info,
            )}
        >
            {label}
        </span>
    );
}
```

Crear `resources/js/Components/StatusBadge.jsx`:

```jsx
import { Ban, CheckCircle2, Trash2 } from 'lucide-react';
import { cn } from '@/lib/utils';

export default function StatusBadge({ isActive, deletedAt = null }) {
    // Colour alone never carries the meaning: every state has an icon.
    const state = deletedAt
        ? { label: 'Eliminado', icon: Trash2, className: 'bg-muted text-muted-foreground' }
        : isActive
          ? { label: 'Activo', icon: CheckCircle2, className: 'bg-success-soft text-success' }
          : { label: 'Inactivo', icon: Ban, className: 'bg-warning-soft text-warning' };

    const Icon = state.icon;

    return (
        <span
            className={cn(
                'inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-medium',
                state.className,
            )}
        >
            <Icon className="size-3.5" aria-hidden="true" />
            {state.label}
        </span>
    );
}
```

Crear `resources/js/Components/StatCard.jsx`:

```jsx
import { Card, CardContent } from '@/Components/ui/card';
import { cn } from '@/lib/utils';

const TONES = {
    primary: 'bg-primary-soft text-primary',
    secondary: 'bg-secondary-soft text-secondary',
    success: 'bg-success-soft text-success',
    warning: 'bg-warning-soft text-warning',
    danger: 'bg-danger-soft text-danger',
    info: 'bg-info-soft text-info',
};

export default function StatCard({ label, value, icon: Icon, tone = 'primary' }) {
    return (
        <Card className="rounded-lg">
            <CardContent className="flex items-center gap-4 p-5">
                <span
                    className={cn('grid size-12 shrink-0 place-items-center rounded-full', TONES[tone])}
                    aria-hidden="true"
                >
                    <Icon className="size-6" />
                </span>
                <div className="min-w-0">
                    <p className="truncate text-sm text-muted-foreground">{label}</p>
                    <p className="text-2xl font-semibold tabular-nums text-foreground">{value}</p>
                </div>
            </CardContent>
        </Card>
    );
}
```

Crear `resources/js/Components/PageHeader.jsx`:

```jsx
export default function PageHeader({ title, description = null, action = null }) {
    return (
        <div className="flex flex-wrap items-start justify-between gap-4">
            <div className="min-w-0">
                <h1 className="text-xl font-semibold text-foreground">{title}</h1>
                {description && <p className="mt-1 text-sm text-muted-foreground">{description}</p>}
            </div>
            {action}
        </div>
    );
}
```

Crear `resources/js/Components/EmptyState.jsx`:

```jsx
export default function EmptyState({ icon: Icon, title, description = null, action = null }) {
    return (
        <div className="flex flex-col items-center justify-center gap-3 px-6 py-16 text-center">
            <span className="grid size-12 place-items-center rounded-full bg-muted" aria-hidden="true">
                <Icon className="size-6 text-muted-foreground" />
            </span>
            <h2 className="text-base font-medium text-foreground">{title}</h2>
            {description && <p className="max-w-sm text-sm text-muted-foreground">{description}</p>}
            {action}
        </div>
    );
}
```

Crear `resources/js/Components/ConfirmDialog.jsx`:

```jsx
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { cn } from '@/lib/utils';

export default function ConfirmDialog({
    open,
    onOpenChange,
    title,
    description,
    confirmLabel = 'Confirmar',
    cancelLabel = 'Cancelar',
    onConfirm,
    variant = 'default',
    processing = false,
}) {
    return (
        <AlertDialog open={open} onOpenChange={onOpenChange}>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>{title}</AlertDialogTitle>
                    <AlertDialogDescription>{description}</AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel disabled={processing}>{cancelLabel}</AlertDialogCancel>
                    <AlertDialogAction
                        onClick={onConfirm}
                        disabled={processing}
                        className={cn(
                            variant === 'danger' &&
                                'bg-danger text-danger-foreground hover:bg-danger/90',
                        )}
                    >
                        {confirmLabel}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
```

- [ ] **Step 11: Crear el `AppSidebar`**

Crear `resources/js/Components/AppSidebar.jsx`:

```jsx
import { Link, usePage } from '@inertiajs/react';
import {
    Boxes,
    LayoutDashboard,
    Package,
    ReceiptText,
    UserCircle,
    Users,
    Wallet,
} from 'lucide-react';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/Components/ui/sidebar';
import { cn } from '@/lib/utils';

const COMING_SOON = [
    { label: 'Productos', icon: Package },
    { label: 'Ventas', icon: ReceiptText },
    { label: 'Stock', icon: Boxes },
    { label: 'Caja', icon: Wallet },
    { label: 'Clientes', icon: UserCircle },
];

function NavLink({ href, icon: Icon, label, active }) {
    return (
        <SidebarMenuItem>
            <SidebarMenuButton asChild isActive={active} tooltip={label}>
                <Link href={href} className="relative">
                    {active && (
                        <span
                            className="absolute inset-y-1 -left-2 w-[3px] rounded-full bg-primary"
                            aria-hidden="true"
                        />
                    )}
                    <Icon className="size-4" />
                    <span>{label}</span>
                </Link>
            </SidebarMenuButton>
        </SidebarMenuItem>
    );
}

export default function AppSidebar() {
    const { props, url: current } = usePage();
    const can = props.auth.user?.can ?? {};

    const isActive = (prefix) => current === prefix || current.startsWith(`${prefix}/`);

    return (
        <Sidebar collapsible="icon">
            <SidebarHeader>
                <Link href={route('dashboard')} className="flex items-center gap-2 px-2 py-1.5">
                    <span
                        className="grid size-9 shrink-0 place-items-center rounded-lg text-sm font-bold text-primary-foreground"
                        style={{ background: 'var(--brand-gradient)' }}
                        aria-hidden="true"
                    >
                        A
                    </span>
                    <span className="text-base font-semibold group-data-[collapsible=icon]:hidden">
                        Aroma<span className="text-primary">.</span>
                    </span>
                </Link>
            </SidebarHeader>

            <SidebarContent>
                <SidebarGroup>
                    <SidebarGroupLabel>Principal</SidebarGroupLabel>
                    <SidebarMenu>
                        <NavLink
                            href={route('dashboard')}
                            icon={LayoutDashboard}
                            label="Dashboard"
                            active={isActive('/dashboard')}
                        />
                    </SidebarMenu>
                </SidebarGroup>

                {can.viewUsers && (
                    <SidebarGroup>
                        <SidebarGroupLabel>Administración</SidebarGroupLabel>
                        <SidebarMenu>
                            <NavLink
                                href={route('users.index')}
                                icon={Users}
                                label="Usuarios"
                                active={isActive('/usuarios')}
                            />
                        </SidebarMenu>
                    </SidebarGroup>
                )}

                <SidebarGroup>
                    <SidebarGroupLabel>Próximamente</SidebarGroupLabel>
                    <SidebarMenu>
                        {COMING_SOON.map(({ label, icon: Icon }) => (
                            <SidebarMenuItem key={label}>
                                <SidebarMenuButton
                                    aria-disabled="true"
                                    className="cursor-not-allowed opacity-60"
                                    tooltip={`${label} — próximamente`}
                                    onClick={(event) => event.preventDefault()}
                                >
                                    <Icon className="size-4" />
                                    <span className="flex-1">{label}</span>
                                    <span className="rounded bg-muted px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground group-data-[collapsible=icon]:hidden">
                                        Pronto
                                    </span>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        ))}
                    </SidebarMenu>
                </SidebarGroup>
            </SidebarContent>

            <SidebarFooter>
                <SidebarMenu>
                    <NavLink
                        href={route('profile.edit')}
                        icon={UserCircle}
                        label="Mi perfil"
                        active={isActive('/perfil')}
                    />
                </SidebarMenu>
            </SidebarFooter>
        </Sidebar>
    );
}
```

> `usePage()` devuelve `{ props, url, component, version }`. La ruta actual sale de `url`, no de las props.

- [ ] **Step 12: Crear el `AppTopbar`**

Crear `resources/js/Components/AppTopbar.jsx`:

```jsx
import { Link, router, usePage } from '@inertiajs/react';
import { Fragment } from 'react';
import { ChevronRight, LogOut, UserCircle } from 'lucide-react';
import { Avatar, AvatarFallback } from '@/Components/ui/avatar';
import { Button } from '@/Components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import { Separator } from '@/Components/ui/separator';
import { SidebarTrigger } from '@/Components/ui/sidebar';
import ThemeToggle from '@/Components/ThemeToggle';

export default function AppTopbar({ title, breadcrumbs = [] }) {
    const { auth } = usePage().props;
    const user = auth.user;

    const logout = () => router.post(route('logout'));

    return (
        <header className="sticky top-0 z-20 flex h-16 shrink-0 items-center gap-3 border-b border-border bg-card px-4">
            <SidebarTrigger aria-label="Alternar menú lateral" />
            <Separator orientation="vertical" className="h-6" />

            <nav aria-label="Ruta de navegación" className="min-w-0 flex-1">
                <ol className="flex items-center gap-1.5 text-sm">
                    {breadcrumbs.map((crumb, index) => (
                        <Fragment key={`${crumb.label}-${index}`}>
                            <li className="hidden sm:block">
                                {crumb.href ? (
                                    <Link
                                        href={crumb.href}
                                        className="text-muted-foreground hover:text-foreground"
                                    >
                                        {crumb.label}
                                    </Link>
                                ) : (
                                    <span className="text-muted-foreground">{crumb.label}</span>
                                )}
                            </li>
                            <li className="hidden sm:block" aria-hidden="true">
                                <ChevronRight className="size-3.5 text-muted-foreground" />
                            </li>
                        </Fragment>
                    ))}
                    <li className="truncate font-semibold text-foreground" aria-current="page">
                        {title}
                    </li>
                </ol>
            </nav>

            <ThemeToggle />

            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button variant="ghost" className="h-auto gap-2 px-2 py-1.5">
                        <Avatar className="size-8">
                            <AvatarFallback className="bg-primary-soft text-xs font-semibold text-primary">
                                {user.initials}
                            </AvatarFallback>
                        </Avatar>
                        <span className="hidden text-left leading-tight sm:block">
                            <span className="block text-sm font-medium">{user.name}</span>
                            <span className="block text-xs text-muted-foreground">
                                {user.role_label}
                            </span>
                        </span>
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-56">
                    <DropdownMenuLabel className="font-normal">
                        <span className="block text-sm font-medium">{user.name}</span>
                        <span className="block truncate text-xs text-muted-foreground">
                            {user.email}
                        </span>
                    </DropdownMenuLabel>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem asChild>
                        <Link href={route('profile.edit')}>
                            <UserCircle className="size-4" />
                            Mi perfil
                        </Link>
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem onSelect={logout} className="text-danger focus:text-danger">
                        <LogOut className="size-4" />
                        Cerrar sesión
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </header>
    );
}
```

- [ ] **Step 13: Crear el `AppLayout`**

Crear `resources/js/Layouts/AppLayout.jsx`:

```jsx
import { Head, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';
import { SidebarInset, SidebarProvider } from '@/Components/ui/sidebar';
import AppSidebar from '@/Components/AppSidebar';
import AppTopbar from '@/Components/AppTopbar';

export default function AppLayout({ title, breadcrumbs = [], children }) {
    const { flash } = usePage().props;

    // Laravel talks to the interface through the session flash bag.
    useEffect(() => {
        if (flash?.success) {
            toast.success(flash.success);
        }

        if (flash?.error) {
            toast.error(flash.error);
        }
    }, [flash]);

    return (
        <SidebarProvider>
            <Head title={title} />
            <AppSidebar />
            <SidebarInset>
                <AppTopbar title={title} breadcrumbs={breadcrumbs} />
                <main className="flex-1 space-y-6 p-4 sm:p-6">{children}</main>
            </SidebarInset>
        </SidebarProvider>
    );
}
```

- [ ] **Step 14: Montar el provider y el `Toaster`**

Reemplazar el `setup` de `resources/js/app.jsx` por:

```jsx
import '../css/app.css';
import './bootstrap';

import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { ThemeProvider } from '@/Components/ThemeProvider';
import { Toaster } from '@/Components/ui/sonner';

const appName = import.meta.env.VITE_APP_NAME || 'Aroma System';

createInertiaApp({
    title: (title) => (title ? `${title} — ${appName}` : appName),
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.jsx`,
            import.meta.glob('./Pages/**/*.jsx'),
        ),
    setup({ el, App, props }) {
        createRoot(el).render(
            <ThemeProvider>
                <App {...props} />
                <Toaster richColors closeButton position="top-right" />
            </ThemeProvider>,
        );
    },
    progress: {
        color: '#1E3FB4',
    },
});
```

- [ ] **Step 15: Dejar las páginas existentes compilando**

Las páginas que quedan importan componentes ya borrados. Reducirlas a mínimos funcionales; las Tareas 8–11 las completan.

`resources/js/Pages/Dashboard.jsx`:

```jsx
import AppLayout from '@/Layouts/AppLayout';

export default function Dashboard() {
    return (
        <AppLayout title="Dashboard">
            <p className="text-muted-foreground">Contenido en la Tarea 9.</p>
        </AppLayout>
    );
}
```

`resources/js/Pages/Auth/Login.jsx`, `resources/js/Pages/Auth/ConfirmPassword.jsx`, `resources/js/Pages/Profile/Edit.jsx` y los partials `UpdateProfileInformationForm.jsx` / `UpdatePasswordForm.jsx`: reemplazar los componentes de Breeze por sus equivalentes de shadcn — `TextInput` → `Input`, `InputLabel` → `Label`, `PrimaryButton` → `Button`, `InputError` → `<p className="text-sm text-danger">`. Mantener intacta la lógica de `useForm`. `Profile/Edit.jsx` debe además dejar de importar `DeleteUserForm` y envolverse en `AppLayout` en lugar de `AuthenticatedLayout`.

Reescribir `resources/js/Layouts/GuestLayout.jsx` con un contenedor mínimo; la Tarea 8 lo reemplaza:

```jsx
import { Head } from '@inertiajs/react';

export default function GuestLayout({ title, children }) {
    return (
        <div className="grid min-h-dvh place-items-center bg-background p-6">
            <Head title={title} />
            <div className="w-full max-w-md">{children}</div>
        </div>
    );
}
```

- [ ] **Step 16: Verificar que el build compila**

Run: `npm run build`
Expected: build exitoso, sin errores de resolución de módulos. Si aparece `Failed to resolve import "@/Components/..."`, revisar el alias del Step 2. Si aparece un import de un componente de Breeze borrado, corregir esa página.

- [ ] **Step 17: Verificar en el navegador**

Run: `composer dev` y abrir `http://localhost:8000/login`.

Verificar a mano:
1. La tipografía es Poppins.
2. El toggle de tema cambia entre claro y oscuro.
3. Recargar en modo oscuro **no** produce destello blanco.
4. Tras iniciar sesión, el sidebar colapsa a iconos y en <1024px se abre como panel lateral.
5. A 375px de ancho no hay scroll horizontal.

- [ ] **Step 18: Commit**

```bash
npm run build
git add -A
git commit -m "Migrate to Tailwind v4 and shadcn/ui with native theming

Replaces the Breeze component set with shadcn/ui primitives and moves
Tailwind to the v4 CSS-first engine. Design tokens are transcribed from
the Gymove stylesheet with the two WCAG AA contrast failures corrected.

The theme is applied by a render-blocking inline script in the Blade
head, before React boots, so reloading in dark mode does not flash
white. Poppins is served locally rather than from a CDN, so the shop
works without internet access.

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

### Task 8: Página de login

**Files:**
- Modify: `resources/js/Layouts/GuestLayout.jsx`
- Modify: `resources/js/Pages/Auth/Login.jsx`
- Modify: `resources/js/Pages/Auth/ConfirmPassword.jsx`

**Interfaces:**
- Consumes: `ThemeToggle`, componentes `ui/` de la Tarea 7.
- Produces: `<GuestLayout title>{children}</GuestLayout>` con panel de marca a la izquierda.

- [ ] **Step 1: Reescribir el `GuestLayout`**

Reemplazar el contenido completo de `resources/js/Layouts/GuestLayout.jsx` por:

```jsx
import { Head } from '@inertiajs/react';
import ThemeToggle from '@/Components/ThemeToggle';

export default function GuestLayout({ title, children }) {
    return (
        <div className="grid min-h-dvh lg:grid-cols-2">
            <Head title={title} />

            {/* Brand panel. Hidden below lg so the form owns small screens. */}
            <aside
                className="hidden flex-col justify-between p-10 text-white lg:flex"
                style={{ background: 'var(--brand-gradient)' }}
            >
                <span className="text-2xl font-bold">
                    Aroma<span className="opacity-70">.</span>
                </span>

                <div className="max-w-sm space-y-3">
                    <p className="text-3xl font-semibold leading-tight">
                        El sistema de tu perfumería, ordenado.
                    </p>
                    <p className="text-sm text-white/80">
                        Productos, ventas, stock y caja en un solo lugar.
                    </p>
                </div>

                <p className="text-xs text-white/60">
                    &copy; {new Date().getFullYear()} Aroma System
                </p>
            </aside>

            <main className="relative grid place-items-center bg-background p-6">
                <div className="absolute right-4 top-4">
                    <ThemeToggle />
                </div>

                <div className="w-full max-w-sm">{children}</div>
            </main>
        </div>
    );
}
```

- [ ] **Step 2: Reescribir la página de login**

Reemplazar el contenido completo de `resources/js/Pages/Auth/Login.jsx` por:

```jsx
import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Eye, EyeOff, Loader2 } from 'lucide-react';
import GuestLayout from '@/Layouts/GuestLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';

export default function Login({ status }) {
    const [visible, setVisible] = useState(false);

    const { data, setData, post, processing, errors, reset } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    const submit = (event) => {
        event.preventDefault();

        post(route('login'), { onFinish: () => reset('password') });
    };

    return (
        <GuestLayout title="Ingresar">
            <div className="space-y-1.5">
                <h1 className="text-2xl font-semibold text-foreground">Bienvenido</h1>
                <p className="text-sm text-muted-foreground">
                    Ingresá con tu cuenta para continuar.
                </p>
            </div>

            {status && (
                <p className="mt-4 rounded-md bg-success-soft px-3 py-2 text-sm text-success">
                    {status}
                </p>
            )}

            <form onSubmit={submit} className="mt-8 space-y-5">
                <div className="space-y-2">
                    <Label htmlFor="email">Correo electrónico</Label>
                    <Input
                        id="email"
                        type="email"
                        name="email"
                        value={data.email}
                        autoComplete="username"
                        autoFocus
                        required
                        aria-invalid={Boolean(errors.email)}
                        aria-describedby={errors.email ? 'email-error' : undefined}
                        onChange={(event) => setData('email', event.target.value)}
                    />
                    {errors.email && (
                        <p id="email-error" role="alert" className="text-sm text-danger">
                            {errors.email}
                        </p>
                    )}
                </div>

                <div className="space-y-2">
                    <Label htmlFor="password">Contraseña</Label>
                    <div className="relative">
                        <Input
                            id="password"
                            type={visible ? 'text' : 'password'}
                            name="password"
                            value={data.password}
                            autoComplete="current-password"
                            required
                            className="pr-10"
                            aria-invalid={Boolean(errors.password)}
                            aria-describedby={errors.password ? 'password-error' : undefined}
                            onChange={(event) => setData('password', event.target.value)}
                        />
                        <button
                            type="button"
                            onClick={() => setVisible((current) => !current)}
                            aria-label={visible ? 'Ocultar contraseña' : 'Mostrar contraseña'}
                            className="absolute inset-y-0 right-0 grid w-10 place-items-center text-muted-foreground hover:text-foreground"
                        >
                            {visible ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                        </button>
                    </div>
                    {errors.password && (
                        <p id="password-error" role="alert" className="text-sm text-danger">
                            {errors.password}
                        </p>
                    )}
                </div>

                <div className="flex items-center gap-2">
                    <Switch
                        id="remember"
                        checked={data.remember}
                        onCheckedChange={(checked) => setData('remember', checked)}
                    />
                    <Label htmlFor="remember" className="font-normal text-muted-foreground">
                        Mantener la sesión iniciada
                    </Label>
                </div>

                <Button type="submit" className="w-full" disabled={processing}>
                    {processing && <Loader2 className="size-4 animate-spin" />}
                    Ingresar
                </Button>
            </form>

            <p className="mt-6 text-center text-xs text-muted-foreground">
                ¿No tenés cuenta? Pedile a un administrador que te cree una.
            </p>
        </GuestLayout>
    );
}
```

> No hay enlace a registro ni a recuperar contraseña: esas rutas no existen.

- [ ] **Step 3: Adaptar `ConfirmPassword.jsx`**

Reemplazar el contenido completo de `resources/js/Pages/Auth/ConfirmPassword.jsx` por:

```jsx
import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import GuestLayout from '@/Layouts/GuestLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';

export default function ConfirmPassword() {
    const { data, setData, post, processing, errors, reset } = useForm({ password: '' });

    const submit = (event) => {
        event.preventDefault();

        post(route('password.confirm'), { onFinish: () => reset('password') });
    };

    return (
        <GuestLayout title="Confirmar contraseña">
            <h1 className="text-2xl font-semibold text-foreground">Confirmá tu contraseña</h1>
            <p className="mt-1.5 text-sm text-muted-foreground">
                Es una zona segura. Volvé a ingresar tu contraseña para continuar.
            </p>

            <form onSubmit={submit} className="mt-8 space-y-5">
                <div className="space-y-2">
                    <Label htmlFor="password">Contraseña</Label>
                    <Input
                        id="password"
                        type="password"
                        value={data.password}
                        autoComplete="current-password"
                        autoFocus
                        required
                        aria-invalid={Boolean(errors.password)}
                        onChange={(event) => setData('password', event.target.value)}
                    />
                    {errors.password && (
                        <p role="alert" className="text-sm text-danger">
                            {errors.password}
                        </p>
                    )}
                </div>

                <Button type="submit" className="w-full" disabled={processing}>
                    {processing && <Loader2 className="size-4 animate-spin" />}
                    Confirmar
                </Button>
            </form>
        </GuestLayout>
    );
}
```

- [ ] **Step 4: Verificar**

Run: `npm run build && php artisan test tests/Feature/Auth`
Expected: build exitoso y tests de auth en verde.

Verificar a mano en `http://localhost:8000/login`: el panel de marca aparece en pantallas anchas y desaparece bajo 1024px; el ojo alterna la visibilidad de la contraseña; con credenciales de un usuario deshabilitado se muestra el mensaje en rojo bajo el campo de email.

- [ ] **Step 5: Commit**

```bash
git add resources/js/Layouts/GuestLayout.jsx resources/js/Pages/Auth
git commit -m "Redesign the login and password confirmation screens

Split layout with a gradient brand panel that gives way to the form
below 1024px. The password field has a visibility toggle, errors sit
under their field with role=alert, and the submit button shows a
spinner while the request is in flight.

No registration or password recovery links: those routes are gone.

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

### Task 9: Página de dashboard

**Files:**
- Create: `resources/js/lib/format.js`
- Modify: `resources/js/Pages/Dashboard.jsx`

**Interfaces:**
- Consumes: props `stats`, `roleDistribution`, `recentLogins` de la Tarea 6; `StatCard`, `RoleBadge`, `EmptyState` de la Tarea 7.
- Produces: `relativeTime(iso): string|null` y `formatDate(iso): string|null` desde `@/lib/format`. Ambos devuelven `null` para una entrada nula, de modo que quien llama decide el texto de reemplazo.

- [ ] **Step 1: Crear los helpers de formato**

Crear `resources/js/lib/format.js`. Los usa el dashboard ahora y el listado de usuarios en la Tarea 10:

```js
const RELATIVE = new Intl.RelativeTimeFormat('es', { numeric: 'auto' });

const UNITS = [
    ['year', 31536000],
    ['month', 2592000],
    ['day', 86400],
    ['hour', 3600],
    ['minute', 60],
];

export function relativeTime(iso) {
    if (!iso) {
        return null;
    }

    const seconds = (new Date(iso).getTime() - Date.now()) / 1000;

    for (const [unit, size] of UNITS) {
        if (Math.abs(seconds) >= size) {
            return RELATIVE.format(Math.round(seconds / size), unit);
        }
    }

    return RELATIVE.format(Math.round(seconds), 'second');
}

const DATE = new Intl.DateTimeFormat('es-AR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
});

export function formatDate(iso) {
    return iso ? DATE.format(new Date(iso)) : null;
}
```

- [ ] **Step 2: Escribir la página**

Reemplazar el contenido completo de `resources/js/Pages/Dashboard.jsx` por:

```jsx
import { Link, usePage } from '@inertiajs/react';
import { Ban, Clock, ShieldCheck, UserCheck, Users } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import StatCard from '@/Components/StatCard';
import RoleBadge from '@/Components/RoleBadge';
import EmptyState from '@/Components/EmptyState';
import { Avatar, AvatarFallback } from '@/Components/ui/avatar';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { relativeTime } from '@/lib/format';

function RoleDistribution({ distribution }) {
    const total = distribution.reduce((sum, item) => sum + item.count, 0);

    return (
        <Card className="rounded-lg">
            <CardHeader>
                <CardTitle className="text-base">Distribución por rol</CardTitle>
            </CardHeader>
            <CardContent className="space-y-4">
                {distribution.map((item) => {
                    const percent = total === 0 ? 0 : Math.round((item.count / total) * 100);

                    return (
                        <div key={item.role} className="space-y-1.5">
                            <div className="flex items-center justify-between text-sm">
                                <RoleBadge label={item.label} tone={item.tone} />
                                <span className="tabular-nums text-muted-foreground">
                                    {item.count} · {percent}%
                                </span>
                            </div>
                            <div
                                className="h-2 overflow-hidden rounded-full bg-muted"
                                role="img"
                                aria-label={`${item.label}: ${item.count} usuarios, ${percent} por ciento`}
                            >
                                <div
                                    className="h-full rounded-full bg-primary"
                                    style={{ width: `${percent}%` }}
                                />
                            </div>
                        </div>
                    );
                })}
            </CardContent>
        </Card>
    );
}

function RecentLogins({ logins }) {
    return (
        <Card className="rounded-lg">
            <CardHeader>
                <CardTitle className="text-base">Últimos accesos</CardTitle>
            </CardHeader>
            <CardContent className="p-0">
                {logins.length === 0 ? (
                    <EmptyState
                        icon={Clock}
                        title="Todavía nadie ingresó"
                        description="Los accesos van a aparecer acá cuando los usuarios empiecen a usar el sistema."
                    />
                ) : (
                    <ul className="divide-y divide-border">
                        {logins.map((entry) => (
                            <li key={entry.id} className="flex items-center gap-3 px-6 py-3">
                                <Avatar className="size-9">
                                    <AvatarFallback className="bg-primary-soft text-xs font-semibold text-primary">
                                        {entry.initials}
                                    </AvatarFallback>
                                </Avatar>
                                <div className="min-w-0 flex-1">
                                    <p className="truncate text-sm font-medium">{entry.name}</p>
                                    <RoleBadge label={entry.role_label} tone={entry.role_tone} />
                                </div>
                                <time
                                    dateTime={entry.last_login_at}
                                    className="shrink-0 text-xs text-muted-foreground"
                                >
                                    {relativeTime(entry.last_login_at)}
                                </time>
                            </li>
                        ))}
                    </ul>
                )}
            </CardContent>
        </Card>
    );
}

export default function Dashboard({ stats, roleDistribution, recentLogins }) {
    const { auth } = usePage().props;

    // A Vendedor gets null for every metric prop: no partial data to misread.
    if (stats === null) {
        return (
            <AppLayout title="Dashboard">
                <Card className="rounded-lg">
                    <CardContent className="space-y-3 p-8">
                        <h2 className="text-lg font-semibold">Hola, {auth.user.name}</h2>
                        <p className="text-sm text-muted-foreground">
                            Los módulos de ventas y productos todavía no están disponibles.
                            Mientras tanto podés revisar tus datos y cambiar tu contraseña.
                        </p>
                        <Button asChild variant="outline">
                            <Link href={route('profile.edit')}>Ir a mi perfil</Link>
                        </Button>
                    </CardContent>
                </Card>
            </AppLayout>
        );
    }

    return (
        <AppLayout title="Dashboard">
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard label="Total de usuarios" value={stats.total} icon={Users} tone="primary" />
                <StatCard label="Activos" value={stats.active} icon={UserCheck} tone="success" />
                <StatCard label="Inactivos" value={stats.inactive} icon={Ban} tone="warning" />
                <StatCard
                    label="Administradores"
                    value={stats.administrators}
                    icon={ShieldCheck}
                    tone="secondary"
                />
            </div>

            <div className="grid gap-4 lg:grid-cols-2">
                <RoleDistribution distribution={roleDistribution} />
                <RecentLogins logins={recentLogins} />
            </div>
        </AppLayout>
    );
}
```

> Las barras de distribución reemplazan a la dona de Recharts previstas en el spec §9.2. Con tres categorías fijas, las barras se leen mejor, son accesibles sin tabla paralela y evitan cargar Recharts en el bundle. `recharts` queda instalado para los gráficos de los módulos de venta, que sí lo necesitan.

- [ ] **Step 3: Verificar**

Run: `npm run build && php artisan test tests/Feature/DashboardTest.php`
Expected: PASS.

Verificar a mano con las tres cuentas: como Admin se ven las cuatro tarjetas y los dos paneles; como Vendedor solo el saludo.

- [ ] **Step 4: Commit**

```bash
git add resources/js/lib/format.js resources/js/Pages/Dashboard.jsx
git commit -m "Build the dashboard on real user data

Four metric cards, role distribution bars and the five most recent
logins, all sourced from the users table. A Vendedor sees a greeting
and a link to their profile instead, matching the null props the
controller sends them.

Distribution uses labelled bars rather than a donut: with three fixed
categories they read better, carry their own aria description and keep
Recharts out of the bundle until the sales modules need it.

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

### Task 10: Páginas de usuarios

**Files:**
- Create: `resources/js/Pages/Users/Index.jsx`
- Create: `resources/js/Pages/Users/Create.jsx`
- Create: `resources/js/Pages/Users/Edit.jsx`
- Create: `resources/js/Components/UserForm.jsx`
- Create: `resources/js/Components/DataTable/Toolbar.jsx`
- Create: `resources/js/Components/DataTable/ColumnHeader.jsx`
- Create: `resources/js/Components/DataTable/Pagination.jsx`
- Create: `resources/js/Components/ResetPasswordDialog.jsx`

**Interfaces:**
- Consumes: props `users`, `filters`, `roleOptions` de la Tarea 5.
- Consumes: `formatDate(iso)` y `relativeTime(iso)` desde `@/lib/format` (Tarea 9).
- Produces: `<UserForm form roleOptions mode="create"|"edit" onSubmit submitLabel footer />`.
- Produces: `<ResetPasswordDialog user onClose />`, usado por el listado y por la página de edición.

- [ ] **Step 1: Confirmar los helpers de formato**

`resources/js/lib/format.js` ya existe desde la Tarea 9 y exporta `relativeTime(iso)` y `formatDate(iso)`. Verificar que ambas estén presentes antes de seguir:

Run: `grep -n "export function" resources/js/lib/format.js`
Expected: dos líneas, `export function relativeTime(iso) {` y `export function formatDate(iso) {`.

Si `formatDate` no está, agregarla — el listado la usa para la columna Creado.

- [ ] **Step 2: Crear los componentes de tabla**

Crear `resources/js/Components/DataTable/ColumnHeader.jsx`:

```jsx
import { router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ChevronsUpDown } from 'lucide-react';
import { TableHead } from '@/Components/ui/table';

export default function ColumnHeader({ column, label, filters, className }) {
    const active = filters.sort === column;
    const nextDirection = active && filters.direction === 'asc' ? 'desc' : 'asc';

    const sort = () =>
        router.get(
            route('users.index'),
            { ...filters, sort: column, direction: nextDirection, page: 1 },
            { preserveState: true, preserveScroll: true, only: ['users', 'filters'] },
        );

    const Icon = active ? (filters.direction === 'asc' ? ArrowUp : ArrowDown) : ChevronsUpDown;

    return (
        <TableHead className={className} aria-sort={active ? (filters.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>
            <button
                type="button"
                onClick={sort}
                className="inline-flex items-center gap-1.5 hover:text-foreground"
            >
                {label}
                <Icon className="size-3.5 opacity-60" aria-hidden="true" />
            </button>
        </TableHead>
    );
}
```

Crear `resources/js/Components/DataTable/Toolbar.jsx`:

```jsx
import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Search } from 'lucide-react';
import { Input } from '@/Components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/ui/select';
import { Tabs, TabsList, TabsTrigger } from '@/Components/ui/tabs';

const STATUSES = [
    { value: 'activos', label: 'Activos' },
    { value: 'inactivos', label: 'Inactivos' },
    { value: 'eliminados', label: 'Eliminados' },
];

const ROLES = [
    { value: 'todos', label: 'Todos los roles' },
    { value: 'superadmin', label: 'Superadmin' },
    { value: 'admin', label: 'Admin' },
    { value: 'vendedor', label: 'Vendedor' },
];

export default function Toolbar({ filters }) {
    const [search, setSearch] = useState(filters.search ?? '');
    const firstRender = useRef(true);

    const navigate = (overrides) =>
        router.get(
            route('users.index'),
            { ...filters, ...overrides, page: 1 },
            { preserveState: true, preserveScroll: true, replace: true, only: ['users', 'filters'] },
        );

    // Debounced so typing does not fire a request per keystroke.
    useEffect(() => {
        if (firstRender.current) {
            firstRender.current = false;

            return;
        }

        const timer = setTimeout(() => navigate({ search }), 300);

        return () => clearTimeout(timer);
    }, [search]);

    return (
        <div className="flex flex-wrap items-center gap-3">
            <div className="relative min-w-[14rem] flex-1">
                <Search
                    className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
                <Input
                    type="search"
                    value={search}
                    placeholder="Buscar por nombre o correo"
                    aria-label="Buscar usuarios"
                    className="pl-9"
                    onChange={(event) => setSearch(event.target.value)}
                />
            </div>

            <Select
                value={filters.role || 'todos'}
                onValueChange={(value) => navigate({ role: value === 'todos' ? '' : value })}
            >
                <SelectTrigger className="w-44" aria-label="Filtrar por rol">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {ROLES.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
                            {option.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>

            <Tabs value={filters.status} onValueChange={(value) => navigate({ status: value })}>
                <TabsList>
                    {STATUSES.map((option) => (
                        <TabsTrigger key={option.value} value={option.value}>
                            {option.label}
                        </TabsTrigger>
                    ))}
                </TabsList>
            </Tabs>
        </div>
    );
}
```

Crear `resources/js/Components/DataTable/Pagination.jsx`:

```jsx
import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';

export default function Pagination({ meta }) {
    if (meta.last_page <= 1) {
        return null;
    }

    return (
        <nav
            aria-label="Paginación"
            className="flex flex-wrap items-center justify-between gap-3 border-t border-border px-6 py-3"
        >
            <p className="text-sm text-muted-foreground">
                Mostrando {meta.from}–{meta.to} de {meta.total}
            </p>

            <ul className="flex flex-wrap gap-1">
                {meta.links.map((link, index) => (
                    <li key={index}>
                        {link.url ? (
                            <Link
                                href={link.url}
                                preserveScroll
                                aria-current={link.active ? 'page' : undefined}
                                className={cn(
                                    'inline-flex h-8 min-w-8 items-center justify-center rounded-md px-2 text-sm',
                                    link.active
                                        ? 'bg-primary text-primary-foreground'
                                        : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                )}
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        ) : (
                            <span
                                className="inline-flex h-8 min-w-8 items-center justify-center px-2 text-sm text-muted-foreground opacity-50"
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        )}
                    </li>
                ))}
            </ul>
        </nav>
    );
}
```

> `dangerouslySetInnerHTML` es seguro acá: las etiquetas las genera el paginador de Laravel (`&laquo;`, `&raquo;` y números), no vienen de entrada de usuario.

- [ ] **Step 3: Crear el listado**

Crear `resources/js/Pages/Users/Index.jsx`:

```jsx
import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    Ban,
    CheckCircle2,
    KeyRound,
    MoreHorizontal,
    Pencil,
    Plus,
    RotateCcw,
    Trash2,
    Users as UsersIcon,
} from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import RoleBadge from '@/Components/RoleBadge';
import StatusBadge from '@/Components/StatusBadge';
import ConfirmDialog from '@/Components/ConfirmDialog';
import ResetPasswordDialog from '@/Components/ResetPasswordDialog';
import Toolbar from '@/Components/DataTable/Toolbar';
import ColumnHeader from '@/Components/DataTable/ColumnHeader';
import Pagination from '@/Components/DataTable/Pagination';
import { Avatar, AvatarFallback } from '@/Components/ui/avatar';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { formatDate, relativeTime } from '@/lib/format';

export default function Index({ users, filters, roleOptions }) {
    const { auth } = usePage().props;
    const [confirming, setConfirming] = useState(null);
    const [resetting, setResetting] = useState(null);

    const closeConfirm = () => setConfirming(null);

    const runConfirmed = () => {
        const { action, user } = confirming;

        const requests = {
            delete: () => router.delete(route('users.destroy', user.id), { preserveScroll: true }),
            toggle: () => router.patch(route('users.status', user.id), {}, { preserveScroll: true }),
            restore: () => router.patch(route('users.restore', user.id), {}, { preserveScroll: true }),
        };

        requests[action]();
        closeConfirm();
    };

    const CONFIRM_COPY = {
        delete: {
            title: '¿Eliminar usuario?',
            description: (user) =>
                `${user.name} sale del listado y no va a poder ingresar. Podés restaurarlo después desde la pestaña Eliminados.`,
            label: 'Eliminar',
            variant: 'danger',
        },
        toggle: {
            title: (user) => (user.is_active ? '¿Deshabilitar usuario?' : '¿Habilitar usuario?'),
            description: (user) =>
                user.is_active
                    ? `${user.name} no va a poder iniciar sesión, pero sigue en el listado y conserva su historial.`
                    : `${user.name} va a poder volver a iniciar sesión.`,
            label: (user) => (user.is_active ? 'Deshabilitar' : 'Habilitar'),
            variant: 'default',
        },
        restore: {
            title: '¿Restaurar usuario?',
            description: (user) => `${user.name} vuelve al listado con el estado que tenía.`,
            label: 'Restaurar',
            variant: 'default',
        },
    };

    const copy = confirming ? CONFIRM_COPY[confirming.action] : null;
    const resolve = (value, user) => (typeof value === 'function' ? value(user) : value);

    return (
        <AppLayout title="Usuarios" breadcrumbs={[{ label: 'Administración' }]}>
            <PageHeader
                title="Usuarios"
                description="Altas, permisos y estado de las cuentas del sistema."
                action={
                    auth.user.can.createUsers && (
                        <Button asChild>
                            <Link href={route('users.create')}>
                                <Plus className="size-4" />
                                Nuevo usuario
                            </Link>
                        </Button>
                    )
                }
            />

            <Card className="rounded-lg">
                <CardContent className="space-y-4 p-6 pb-0">
                    <Toolbar filters={filters} />
                </CardContent>

                {users.data.length === 0 ? (
                    <EmptyState
                        icon={UsersIcon}
                        title="No hay usuarios que coincidan"
                        description="Probá con otro término de búsqueda o cambiá los filtros."
                    />
                ) : (
                    <>
                        <div className="mt-4 overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <ColumnHeader column="name" label="Usuario" filters={filters} />
                                        <ColumnHeader column="role" label="Rol" filters={filters} />
                                        <TableHead>Estado</TableHead>
                                        <ColumnHeader
                                            column="last_login_at"
                                            label="Último acceso"
                                            filters={filters}
                                        />
                                        <ColumnHeader column="created_at" label="Creado" filters={filters} />
                                        <TableHead className="w-12">
                                            <span className="sr-only">Acciones</span>
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {users.data.map((user) => (
                                        <TableRow key={user.id}>
                                            <TableCell>
                                                <div className="flex items-center gap-3">
                                                    <Avatar className="size-9">
                                                        <AvatarFallback className="bg-primary-soft text-xs font-semibold text-primary">
                                                            {user.initials}
                                                        </AvatarFallback>
                                                    </Avatar>
                                                    <div className="min-w-0">
                                                        <p className="flex items-center gap-2 truncate font-medium">
                                                            {user.name}
                                                            {user.is_self && (
                                                                <span className="rounded bg-muted px-1.5 py-0.5 text-[10px] text-muted-foreground">
                                                                    Vos
                                                                </span>
                                                            )}
                                                        </p>
                                                        <p className="truncate text-xs text-muted-foreground">
                                                            {user.email}
                                                        </p>
                                                    </div>
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                <RoleBadge label={user.role_label} tone={user.role_tone} />
                                            </TableCell>
                                            <TableCell>
                                                <StatusBadge
                                                    isActive={user.is_active}
                                                    deletedAt={user.deleted_at}
                                                />
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">
                                                {relativeTime(user.last_login_at) ?? 'Nunca'}
                                            </TableCell>
                                            <TableCell className="text-muted-foreground tabular-nums">
                                                {formatDate(user.created_at)}
                                            </TableCell>
                                            <TableCell>
                                                <RowActions
                                                    user={user}
                                                    onConfirm={setConfirming}
                                                    onReset={setResetting}
                                                />
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>

                        <Pagination meta={users} />
                    </>
                )}
            </Card>

            {confirming && (
                <ConfirmDialog
                    open
                    onOpenChange={closeConfirm}
                    title={resolve(copy.title, confirming.user)}
                    description={resolve(copy.description, confirming.user)}
                    confirmLabel={resolve(copy.label, confirming.user)}
                    variant={copy.variant}
                    onConfirm={runConfirmed}
                />
            )}

            {resetting && (
                <ResetPasswordDialog user={resetting} onClose={() => setResetting(null)} />
            )}
        </AppLayout>
    );
}

function RowActions({ user, onConfirm, onReset }) {
    const { can } = user;
    const hasAny = can.update || can.resetPassword || can.toggleStatus || can.delete || can.restore;

    if (!hasAny) {
        return null;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="ghost" size="icon" aria-label={`Acciones para ${user.name}`}>
                    <MoreHorizontal className="size-4" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-52">
                {user.deleted_at ? (
                    can.restore && (
                        <DropdownMenuItem onSelect={() => onConfirm({ action: 'restore', user })}>
                            <RotateCcw className="size-4" />
                            Restaurar
                        </DropdownMenuItem>
                    )
                ) : (
                    <>
                        {can.update && (
                            <DropdownMenuItem asChild>
                                <Link href={route('users.edit', user.id)}>
                                    <Pencil className="size-4" />
                                    Editar
                                </Link>
                            </DropdownMenuItem>
                        )}

                        {can.resetPassword && (
                            <DropdownMenuItem onSelect={() => onReset(user)}>
                                <KeyRound className="size-4" />
                                Restablecer contraseña
                            </DropdownMenuItem>
                        )}

                        {can.toggleStatus && (
                            <DropdownMenuItem onSelect={() => onConfirm({ action: 'toggle', user })}>
                                {user.is_active ? (
                                    <>
                                        <Ban className="size-4" />
                                        Deshabilitar
                                    </>
                                ) : (
                                    <>
                                        <CheckCircle2 className="size-4" />
                                        Habilitar
                                    </>
                                )}
                            </DropdownMenuItem>
                        )}

                        {can.delete && (
                            <>
                                <DropdownMenuSeparator />
                                <DropdownMenuItem
                                    onSelect={() => onConfirm({ action: 'delete', user })}
                                    className="text-danger focus:text-danger"
                                >
                                    <Trash2 className="size-4" />
                                    Eliminar
                                </DropdownMenuItem>
                            </>
                        )}
                    </>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
```

- [ ] **Step 4: Crear el diálogo de reseteo de contraseña**

Crear `resources/js/Components/ResetPasswordDialog.jsx`:

```jsx
import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';

export default function ResetPasswordDialog({ user, onClose }) {
    const { data, setData, patch, processing, errors, reset } = useForm({
        password: '',
        password_confirmation: '',
    });

    const submit = (event) => {
        event.preventDefault();

        patch(route('users.password', user.id), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onClose();
            },
        });
    };

    return (
        <Dialog open onOpenChange={onClose}>
            <DialogContent>
                <form onSubmit={submit}>
                    <DialogHeader>
                        <DialogTitle>Restablecer contraseña</DialogTitle>
                        <DialogDescription>
                            Definí una contraseña nueva para {user.name}. Avisale por un canal
                            seguro; el sistema no envía correos.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="space-y-4 py-4">
                        <div className="space-y-2">
                            <Label htmlFor="new-password">Nueva contraseña</Label>
                            <Input
                                id="new-password"
                                type="password"
                                value={data.password}
                                autoComplete="new-password"
                                required
                                aria-invalid={Boolean(errors.password)}
                                onChange={(event) => setData('password', event.target.value)}
                            />
                            {errors.password && (
                                <p role="alert" className="text-sm text-danger">
                                    {errors.password}
                                </p>
                            )}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="new-password-confirmation">Repetir contraseña</Label>
                            <Input
                                id="new-password-confirmation"
                                type="password"
                                value={data.password_confirmation}
                                autoComplete="new-password"
                                required
                                onChange={(event) =>
                                    setData('password_confirmation', event.target.value)
                                }
                            />
                        </div>
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose} disabled={processing}>
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && <Loader2 className="size-4 animate-spin" />}
                            Restablecer
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
```

- [ ] **Step 5: Crear el formulario compartido**

Crear `resources/js/Components/UserForm.jsx`:

```jsx
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/ui/select';
import { Switch } from '@/Components/ui/switch';

function Field({ id, label, error, children, hint = null }) {
    return (
        <div className="space-y-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && !error && <p className="text-xs text-muted-foreground">{hint}</p>}
            {error && (
                <p role="alert" className="text-sm text-danger">
                    {error}
                </p>
            )}
        </div>
    );
}

export default function UserForm({ form, roleOptions, mode, onSubmit, submitLabel, footer = null }) {
    const { data, setData, processing, errors } = form;

    return (
        <form onSubmit={onSubmit} className="space-y-6">
            <div className="grid gap-6 sm:grid-cols-2">
                <Field id="name" label="Nombre completo" error={errors.name}>
                    <Input
                        id="name"
                        value={data.name}
                        autoComplete="name"
                        required
                        aria-invalid={Boolean(errors.name)}
                        onChange={(event) => setData('name', event.target.value)}
                    />
                </Field>

                <Field id="email" label="Correo electrónico" error={errors.email}>
                    <Input
                        id="email"
                        type="email"
                        value={data.email}
                        autoComplete="email"
                        required
                        aria-invalid={Boolean(errors.email)}
                        onChange={(event) => setData('email', event.target.value)}
                    />
                </Field>

                <Field
                    id="role"
                    label="Rol"
                    error={errors.role}
                    hint="Solo se listan los roles que podés asignar."
                >
                    <Select value={data.role} onValueChange={(value) => setData('role', value)}>
                        <SelectTrigger id="role" aria-invalid={Boolean(errors.role)}>
                            <SelectValue placeholder="Elegí un rol" />
                        </SelectTrigger>
                        <SelectContent>
                            {roleOptions.map((option) => (
                                <SelectItem key={option.value} value={option.value}>
                                    {option.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </Field>

                <div className="flex items-center gap-3 sm:pt-8">
                    <Switch
                        id="is_active"
                        checked={data.is_active}
                        onCheckedChange={(checked) => setData('is_active', checked)}
                    />
                    <Label htmlFor="is_active" className="font-normal">
                        Cuenta habilitada
                        <span className="block text-xs text-muted-foreground">
                            Si está apagada, no va a poder iniciar sesión.
                        </span>
                    </Label>
                </div>

                {mode === 'create' && (
                    <>
                        <Field id="password" label="Contraseña" error={errors.password}>
                            <Input
                                id="password"
                                type="password"
                                value={data.password}
                                autoComplete="new-password"
                                required
                                aria-invalid={Boolean(errors.password)}
                                onChange={(event) => setData('password', event.target.value)}
                            />
                        </Field>

                        <Field id="password_confirmation" label="Repetir contraseña">
                            <Input
                                id="password_confirmation"
                                type="password"
                                value={data.password_confirmation}
                                autoComplete="new-password"
                                required
                                onChange={(event) =>
                                    setData('password_confirmation', event.target.value)
                                }
                            />
                        </Field>
                    </>
                )}
            </div>

            {errors.user && (
                <p role="alert" className="rounded-md bg-danger-soft px-3 py-2 text-sm text-danger">
                    {errors.user}
                </p>
            )}

            <div className="flex flex-wrap items-center gap-3">
                <Button type="submit" disabled={processing}>
                    {processing && <Loader2 className="size-4 animate-spin" />}
                    {submitLabel}
                </Button>
                {footer}
            </div>
        </form>
    );
}
```

- [ ] **Step 6: Crear las páginas de alta y edición**

Crear `resources/js/Pages/Users/Create.jsx`:

```jsx
import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import UserForm from '@/Components/UserForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Create({ roleOptions }) {
    const form = useForm({
        name: '',
        email: '',
        role: roleOptions.at(-1)?.value ?? '',
        password: '',
        password_confirmation: '',
        is_active: true,
    });

    const submit = (event) => {
        event.preventDefault();

        form.post(route('users.store'));
    };

    return (
        <AppLayout
            title="Nuevo usuario"
            breadcrumbs={[
                { label: 'Administración' },
                { label: 'Usuarios', href: route('users.index') },
            ]}
        >
            <PageHeader
                title="Nuevo usuario"
                description="La cuenta queda lista para ingresar apenas la creás."
            />

            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <UserForm
                        form={form}
                        roleOptions={roleOptions}
                        mode="create"
                        onSubmit={submit}
                        submitLabel="Crear usuario"
                        footer={
                            <Button asChild variant="ghost">
                                <Link href={route('users.index')}>Cancelar</Link>
                            </Button>
                        }
                    />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
```

Crear `resources/js/Pages/Users/Edit.jsx`:

```jsx
import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { KeyRound } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import UserForm from '@/Components/UserForm';
import ResetPasswordDialog from '@/Components/ResetPasswordDialog';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Edit({ user, roleOptions, canResetPassword }) {
    const [resetting, setResetting] = useState(false);

    const form = useForm({
        name: user.name,
        email: user.email,
        role: user.role,
        is_active: user.is_active,
    });

    const submit = (event) => {
        event.preventDefault();

        form.patch(route('users.update', user.id));
    };

    return (
        <AppLayout
            title={user.name}
            breadcrumbs={[
                { label: 'Administración' },
                { label: 'Usuarios', href: route('users.index') },
            ]}
        >
            <PageHeader
                title="Editar usuario"
                description="Los cambios se aplican en el próximo ingreso del usuario."
                action={
                    canResetPassword && (
                        <Button variant="outline" onClick={() => setResetting(true)}>
                            <KeyRound className="size-4" />
                            Restablecer contraseña
                        </Button>
                    )
                }
            />

            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <UserForm
                        form={form}
                        roleOptions={roleOptions}
                        mode="edit"
                        onSubmit={submit}
                        submitLabel="Guardar cambios"
                        footer={
                            <Button asChild variant="ghost">
                                <Link href={route('users.index')}>Cancelar</Link>
                            </Button>
                        }
                    />
                </CardContent>
            </Card>

            {resetting && (
                <ResetPasswordDialog user={user} onClose={() => setResetting(false)} />
            )}
        </AppLayout>
    );
}
```

- [ ] **Step 7: Verificar**

Run: `npm run build && php artisan test`
Expected: build exitoso y suite completa en verde.

Verificar a mano como Admin en `/usuarios`: buscar filtra con retraso; las pestañas Activos/Inactivos/Eliminados cambian el conjunto; ordenar por columna refleja la flecha; la propia fila muestra "Vos" y su menú no ofrece deshabilitar ni eliminar; la fila de un Superadmin no ofrece acciones destructivas.

- [ ] **Step 8: Commit**

```bash
git add resources/js
git commit -m "Add the user management screens

Server-driven list with debounced search, role filter, status tabs,
sortable headers and pagination, all reflected in the URL so the view
survives the back button and can be shared.

Row actions are driven by the per-row permissions the controller sends,
so an Admin never sees a destructive action against a Superadmin and
nobody sees one against themselves. Every destructive action confirms
first and names the affected user in the dialog.

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

### Task 11: Perfil, seeder y verificación final

**Files:**
- Modify: `resources/js/Pages/Profile/Edit.jsx`
- Modify: `resources/js/Pages/Profile/Partials/UpdateProfileInformationForm.jsx`
- Modify: `resources/js/Pages/Profile/Partials/UpdatePasswordForm.jsx`
- Create: `database/seeders/UserSeeder.php`
- Modify: `database/seeders/DatabaseSeeder.php`
- Modify: `.env.example`

**Interfaces:**
- Consumes: todo lo anterior.

- [ ] **Step 1: Reescribir la página de perfil**

Reemplazar el contenido completo de `resources/js/Pages/Profile/Edit.jsx` por:

```jsx
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm';
import UpdatePasswordForm from './Partials/UpdatePasswordForm';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';

export default function Edit() {
    return (
        <AppLayout title="Mi perfil">
            <PageHeader title="Mi perfil" description="Tus datos y tu contraseña." />

            <div className="grid gap-4 lg:grid-cols-2">
                <Card className="rounded-lg">
                    <CardHeader>
                        <CardTitle className="text-base">Datos personales</CardTitle>
                        <CardDescription>Tu nombre y tu correo de ingreso.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <UpdateProfileInformationForm />
                    </CardContent>
                </Card>

                <Card className="rounded-lg">
                    <CardHeader>
                        <CardTitle className="text-base">Contraseña</CardTitle>
                        <CardDescription>
                            Usá una contraseña larga y que no repitas en otros sitios.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <UpdatePasswordForm />
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
```

- [ ] **Step 2: Reescribir los partials del perfil**

Reemplazar el contenido completo de `resources/js/Pages/Profile/Partials/UpdateProfileInformationForm.jsx` por:

```jsx
import { useForm, usePage } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';

export default function UpdateProfileInformationForm() {
    const { auth } = usePage().props;

    const { data, setData, patch, processing, errors } = useForm({
        name: auth.user.name,
        email: auth.user.email,
    });

    const submit = (event) => {
        event.preventDefault();

        patch(route('profile.update'));
    };

    return (
        <form onSubmit={submit} className="space-y-5">
            <div className="space-y-2">
                <Label htmlFor="profile-name">Nombre</Label>
                <Input
                    id="profile-name"
                    value={data.name}
                    autoComplete="name"
                    required
                    aria-invalid={Boolean(errors.name)}
                    onChange={(event) => setData('name', event.target.value)}
                />
                {errors.name && (
                    <p role="alert" className="text-sm text-danger">
                        {errors.name}
                    </p>
                )}
            </div>

            <div className="space-y-2">
                <Label htmlFor="profile-email">Correo electrónico</Label>
                <Input
                    id="profile-email"
                    type="email"
                    value={data.email}
                    autoComplete="email"
                    required
                    aria-invalid={Boolean(errors.email)}
                    onChange={(event) => setData('email', event.target.value)}
                />
                {errors.email && (
                    <p role="alert" className="text-sm text-danger">
                        {errors.email}
                    </p>
                )}
            </div>

            <Button type="submit" disabled={processing}>
                {processing && <Loader2 className="size-4 animate-spin" />}
                Guardar
            </Button>
        </form>
    );
}
```

Reemplazar el contenido completo de `resources/js/Pages/Profile/Partials/UpdatePasswordForm.jsx` por:

```jsx
import { useForm } from '@inertiajs/react';
import { useRef } from 'react';
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';

export default function UpdatePasswordForm() {
    const currentRef = useRef(null);
    const newRef = useRef(null);

    const { data, setData, put, processing, errors, reset } = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const submit = (event) => {
        event.preventDefault();

        put(route('password.update'), {
            preserveScroll: true,
            onSuccess: () => reset(),
            onError: (bag) => {
                // Send focus to whichever field the server rejected.
                if (bag.password) {
                    reset('password', 'password_confirmation');
                    newRef.current?.focus();
                }

                if (bag.current_password) {
                    reset('current_password');
                    currentRef.current?.focus();
                }
            },
        });
    };

    const fields = [
        {
            id: 'current_password',
            label: 'Contraseña actual',
            ref: currentRef,
            autoComplete: 'current-password',
        },
        { id: 'password', label: 'Nueva contraseña', ref: newRef, autoComplete: 'new-password' },
        {
            id: 'password_confirmation',
            label: 'Repetir nueva contraseña',
            ref: null,
            autoComplete: 'new-password',
        },
    ];

    return (
        <form onSubmit={submit} className="space-y-5">
            {fields.map((field) => (
                <div key={field.id} className="space-y-2">
                    <Label htmlFor={field.id}>{field.label}</Label>
                    <Input
                        id={field.id}
                        ref={field.ref}
                        type="password"
                        value={data[field.id]}
                        autoComplete={field.autoComplete}
                        required
                        aria-invalid={Boolean(errors[field.id])}
                        onChange={(event) => setData(field.id, event.target.value)}
                    />
                    {errors[field.id] && (
                        <p role="alert" className="text-sm text-danger">
                            {errors[field.id]}
                        </p>
                    )}
                </div>
            ))}

            <Button type="submit" disabled={processing}>
                {processing && <Loader2 className="size-4 animate-spin" />}
                Cambiar contraseña
            </Button>
        </form>
    );
}
```

- [ ] **Step 3: Crear el seeder**

Crear `database/seeders/UserSeeder.php`:

```php
<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $password = env('SUPERADMIN_PASSWORD');

        if (blank($password)) {
            $this->command->error(
                'Falta SUPERADMIN_PASSWORD en el archivo .env. '
                .'Definila antes de sembrar: sembrar una contraseña conocida '
                .'dejaría la cuenta con más privilegios abierta a cualquiera.'
            );

            return;
        }

        User::updateOrCreate(
            ['email' => env('SUPERADMIN_EMAIL', 'superadmin@aroma.test')],
            [
                'name' => env('SUPERADMIN_NAME', 'Superadmin'),
                'password' => $password,
                'role' => Role::Superadmin,
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );

        $this->command->info('Superadmin listo.');

        if (! app()->environment('local')) {
            return;
        }

        User::factory()->admin()->create([
            'name' => 'Admin de prueba',
            'email' => 'admin@aroma.test',
        ]);

        User::factory()->vendedor()->create([
            'name' => 'Vendedor de prueba',
            'email' => 'vendedor@aroma.test',
        ]);

        $this->command->info('Usuarios de ejemplo creados (contraseña: password).');
    }
}
```

Reemplazar el contenido de `database/seeders/DatabaseSeeder.php` por:

```php
<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(UserSeeder::class);
    }
}
```

- [ ] **Step 4: Documentar las variables de entorno**

Agregar al final de `.env.example`:

```
# Cuenta con más privilegios, creada por UserSeeder.
# SUPERADMIN_PASSWORD no tiene valor por defecto a propósito: sin ella
# el seeder aborta en vez de sembrar una contraseña conocida.
SUPERADMIN_NAME="Superadmin"
SUPERADMIN_EMAIL=superadmin@aroma.test
SUPERADMIN_PASSWORD=
```

Agregar las mismas tres líneas al `.env` local, con una contraseña real en `SUPERADMIN_PASSWORD`.

- [ ] **Step 5: Sembrar y verificar de punta a punta**

```bash
php artisan migrate:fresh --seed
npm run build
php artisan test
```

Expected: migración, seed, build y suite completa sin errores.

- [ ] **Step 6: Recorrer los criterios de aceptación**

Levantar con `composer dev` y verificar uno por uno los 13 criterios de §13 del spec:

1. `/register`, `/forgot-password`, `/verify-email` → 404.
2. Usuario con `is_active = false` no ingresa y ve el mensaje.
3. Usuario soft-deleted no ingresa.
4. Admin recibe 403 al editar, deshabilitar o eliminar un Superadmin.
5. Admin recibe error de validación al asignar rol Superadmin.
6. Nadie se deshabilita ni se elimina a sí mismo.
7. El último Superadmin activo no se puede deshabilitar ni eliminar.
8. Los tres roles cambian su propia contraseña desde `/perfil`.
9. El modo oscuro persiste entre recargas y no destella.
10. El dashboard muestra solo datos reales.
11. Suite de Pest en verde.
12. Sin scroll horizontal a 375px (usar el modo responsive del navegador).
13. Contraste ≥ 4.5:1 en ambos modos (auditoría de Lighthouse o el inspector de contraste de DevTools).

Anotar cualquier desvío y corregirlo antes del commit.

- [ ] **Step 7: Commit final**

```bash
./vendor/bin/pint --dirty
git add -A
git commit -m "Restyle the profile screens and seed the initial Superadmin

Profile keeps two cards: personal details and password change. Account
self-deletion is gone, matching the decision that removing a user is an
administrator responsibility.

UserSeeder refuses to run without SUPERADMIN_PASSWORD rather than
falling back to a known value, which would leave the most privileged
account open to anyone who reads the repository.

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

## Notas para los pasos siguientes del sistema

Esta entrega es la primera de varias. Tres decisiones se tomaron pensando en lo que viene:

- **`is_active` separado de `deleted_at`.** Cuando exista `ventas.user_id`, un vendedor deshabilitado seguirá resolviendo en `$venta->vendedor`. Si se hubiera usado soft delete como interruptor, cada relación necesitaría `withTrashed()`.
- **`Role` como enum, no como tabla.** Si aparecen permisos granulares por módulo (`ventas.anular`, `caja.cerrar`), se agrega una capa encima sin tocar el enum ni la jerarquía. No hay que rehacer nada de lo aquí construido.
- **Tokens semánticos, no colores literales.** Los módulos nuevos heredan la paleta y el modo oscuro sin trabajo adicional, siempre que respeten la regla de no usar hex crudo.

El sidebar ya reserva el lugar de Productos, Ventas, Stock, Caja y Clientes con el badge "Pronto": darles de alta es cambiar esas entradas por `NavLink` reales.

