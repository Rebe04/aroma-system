# Fase 2 — Sucursales, Catálogo e Inventario — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add branches, a global perfume (extract) catalog with auto UUID, per-branch ounce inventory with an immutable movement log, and a per-branch expense ledger — all managed through Inertia/React screens that reuse the Phase 1 design system.

**Architecture:** Standard Laravel 13 + Inertia + React. Each module follows the Phase 1 pattern: attribute-based Eloquent models, backed enums, `Gate::policy` authorization, FormRequests, resourceful controllers returning `Inertia::render`, and Pest feature tests. Inventory restocks run through a single-action controller wrapped in a DB transaction with `lockForUpdate` so each `inventory_log` is written atomically with the movement.

**Tech Stack:** PHP 8.3, Laravel 13, Inertia 2, React 18, Tailwind v4, Pest 4, radix-ui, lucide-react, sonner.

**Spec:** `docs/superpowers/specs/2026-07-24-fase-2-sucursales-catalogo-inventario-design.md`

## Global Constraints

- **Language:** All user-facing copy in Colombian Spanish (tuteo: "ingresa", "puedes" — never voseo). Routes in Spanish (`/sucursales`, `/perfumes`, `/stock`, `/gastos`).
- **Models:** Use PHP attributes `#[Fillable([...])]` (import `Illuminate\Database\Eloquent\Attributes\Fillable`) and the `protected function casts(): array` method. No `$fillable`/`$casts` properties. `uuid` on Perfume is auto-generated and NOT fillable.
- **Money & units:** `amount` = `decimal(12,2)`; ounce quantities = `decimal(10,2)`. Cast every decimal column with `decimal:2`. Currency shown as COP.
- **Access:** Superadmin+Admin manage sucursales/perfumes/gastos. Vendedor can view stock and restock **their own branch only**. `inventory_logs` visible **only to Superadmin**. Enforce via policies registered in `AppServiceProvider::boot`.
- **Immutability:** `inventory_logs` are never edited or deleted.
- **Tests:** Pest feature tests in `tests/Feature/`, using `describe`/`it`/`expect`, factory states, and `assertInertia`. `RefreshDatabase` + `withoutVite()` are already applied globally in `tests/Pest.php`.
- **Conventions to mirror:** `App\Enums\Role`, `App\Policies\UserPolicy`, `App\Http\Requests\StoreUserRequest`, `App\Http\Controllers\UserController` (index filter/`->through()` shape), `resources/js/Pages/Users/*`, `resources/js/Components/UserForm.jsx`.

---

## Task 1: Sucursales — capa de datos y política

**Files:**
- Create: `database/migrations/2026_07_24_120100_create_branches_table.php`
- Create: `app/Models/Branch.php`
- Create: `database/factories/BranchFactory.php`
- Create: `app/Policies/BranchPolicy.php`
- Modify: `app/Providers/AppServiceProvider.php` (register policy)
- Test: `tests/Feature/BranchPolicyTest.php`

**Interfaces:**
- Produces: `App\Models\Branch` with `scopeActive()`, `users()`, `inventoryItems()`, `expenses()` relations; `BranchFactory` with `->inactive()` state; `BranchPolicy` abilities `viewAny/create/update/delete` (Superadmin+Admin only).

- [ ] **Step 1: Write the failing policy test** — create `tests/Feature/BranchPolicyTest.php`:

```php
<?php

use App\Models\Branch;
use App\Models\User;

beforeEach(function () {
    $this->superadmin = User::factory()->superadmin()->create();
    $this->admin = User::factory()->admin()->create();
    $this->vendedor = User::factory()->vendedor()->create();
});

it('lets superadmin and admin manage branches but not vendedor', function (string $ability) {
    expect($this->superadmin->can($ability, Branch::class))->toBeTrue()
        ->and($this->admin->can($ability, Branch::class))->toBeTrue()
        ->and($this->vendedor->can($ability, Branch::class))->toBeFalse();
})->with(['viewAny', 'create']);

it('lets superadmin and admin update or delete a branch but not vendedor', function (string $ability) {
    $branch = Branch::factory()->create();

    expect($this->superadmin->can($ability, $branch))->toBeTrue()
        ->and($this->admin->can($ability, $branch))->toBeTrue()
        ->and($this->vendedor->can($ability, $branch))->toBeFalse();
})->with(['update', 'delete']);
```

- [ ] **Step 2: Run it to confirm it fails** — `php artisan test --filter=BranchPolicyTest` → FAIL (`Class "App\Models\Branch" not found`).

- [ ] **Step 3: Create the migration** `database/migrations/2026_07_24_120100_create_branches_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('phone', 50)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branches');
    }
};
```

- [ ] **Step 4: Create the model** `app/Models/Branch.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'address', 'phone', 'is_active'])]
class Branch extends Model
{
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @param Builder<Branch> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function inventoryItems(): HasMany
    {
        return $this->hasMany(InventoryItem::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }
}
```

Note: `inventoryItems()`/`expenses()` reference models built in later tasks; relation methods are only invoked at runtime, and no Task 1 test touches them.

- [ ] **Step 5: Create the factory** `database/factories/BranchFactory.php`:

```php
<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\Branch>
 */
class BranchFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'address' => fake()->streetAddress(),
            'phone' => fake()->numerify('11-####-####'),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
```

- [ ] **Step 6: Create the policy** `app/Policies/BranchPolicy.php`:

```php
<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Branch;
use App\Models\User;

class BranchPolicy
{
    private function manages(User $actor): bool
    {
        return in_array($actor->role, [Role::Superadmin, Role::Admin], true);
    }

    public function viewAny(User $actor): bool
    {
        return $this->manages($actor);
    }

    public function create(User $actor): bool
    {
        return $this->manages($actor);
    }

    public function update(User $actor, Branch $branch): bool
    {
        return $this->manages($actor);
    }

    public function delete(User $actor, Branch $branch): bool
    {
        return $this->manages($actor);
    }
}
```

- [ ] **Step 7: Register the policy** — in `app/Providers/AppServiceProvider.php`, add imports and the `Gate::policy` line beside the existing `User` one:

```php
use App\Models\Branch;
use App\Policies\BranchPolicy;
```

```php
Gate::policy(User::class, UserPolicy::class);
Gate::policy(Branch::class, BranchPolicy::class);
```

- [ ] **Step 8: Run tests** — `php artisan test --filter=BranchPolicyTest` → PASS.

- [ ] **Step 9: Commit**

```bash
git add app/Models/Branch.php app/Policies/BranchPolicy.php app/Providers/AppServiceProvider.php database/migrations/2026_07_24_120100_create_branches_table.php database/factories/BranchFactory.php tests/Feature/BranchPolicyTest.php
git commit -m "Add the Branch model, migration and policy"
```

---

## Task 2: Sucursales — controlador, requests y rutas

**Files:**
- Create: `app/Http/Requests/StoreBranchRequest.php`, `app/Http/Requests/UpdateBranchRequest.php`
- Create: `app/Http/Controllers/BranchController.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/BranchManagementTest.php`

**Interfaces:**
- Consumes: `Branch`, `BranchPolicy` (Task 1).
- Produces: routes `branches.index/create/store/edit/update/destroy`; pages `Branches/Index` (props `branches` paginator + `filters`), `Branches/Create`, `Branches/Edit` (prop `branch`).

- [ ] **Step 1: Write the failing feature test** — create `tests/Feature/BranchManagementTest.php`:

```php
<?php

use App\Models\Branch;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->vendedor = User::factory()->vendedor()->create();
});

it('refuses the list to a vendedor', function () {
    $this->actingAs($this->vendedor)->get('/sucursales')->assertForbidden();
});

it('shows the list to an admin', function () {
    Branch::factory()->create(['name' => 'Sucursal Centro']);

    $this->actingAs($this->admin)
        ->get('/sucursales')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Branches/Index')
            ->has('branches.data', 1)
            ->where('branches.data.0.name', 'Sucursal Centro'));
});

it('lets an admin create a branch', function () {
    $this->actingAs($this->admin)->post('/sucursales', [
        'name' => 'Sucursal Norte',
        'address' => 'Av. Siempre Viva 742',
        'phone' => '11-5555-5555',
        'is_active' => true,
    ])->assertRedirect(route('branches.index'));

    expect(Branch::where('name', 'Sucursal Norte')->exists())->toBeTrue();
});

it('validates the name is required', function () {
    $this->actingAs($this->admin)->post('/sucursales', ['name' => ''])->assertSessionHasErrors('name');
});

it('lets an admin update a branch', function () {
    $branch = Branch::factory()->create();

    $this->actingAs($this->admin)
        ->patch("/sucursales/{$branch->id}", ['name' => 'Nombre Nuevo', 'is_active' => false])
        ->assertRedirect(route('branches.index'));

    expect($branch->fresh())->name->toBe('Nombre Nuevo')->is_active->toBeFalse();
});

it('soft deletes a branch', function () {
    $branch = Branch::factory()->create();

    $this->actingAs($this->admin)->delete("/sucursales/{$branch->id}")->assertRedirect();

    expect(Branch::find($branch->id))->toBeNull()
        ->and(Branch::withTrashed()->find($branch->id))->not->toBeNull();
});

it('refuses store and destroy to a vendedor', function () {
    $branch = Branch::factory()->create();

    $this->actingAs($this->vendedor)->post('/sucursales', ['name' => 'X'])->assertForbidden();
    $this->actingAs($this->vendedor)->delete("/sucursales/{$branch->id}")->assertForbidden();
});
```

- [ ] **Step 2: Run it to confirm it fails** — `php artisan test --filter=BranchManagementTest` → FAIL (404).

- [ ] **Step 3: Create `app/Http/Requests/StoreBranchRequest.php`:**

```php
<?php

namespace App\Http\Requests;

use App\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;

class StoreBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Branch::class);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'is_active' => ['boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['is_active' => $this->boolean('is_active')]);
    }
}
```

- [ ] **Step 4: Create `app/Http/Requests/UpdateBranchRequest.php`** — same `rules()`/`prepareForValidation()` as Step 3, but:

```php
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('branch'));
    }
```

(Full file: copy Step 3, change the class name to `UpdateBranchRequest`, remove the `use App\Models\Branch;` import, and replace `authorize()` with the body above.)

- [ ] **Step 5: Create the controller** `app/Http/Controllers/BranchController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBranchRequest;
use App\Http\Requests\UpdateBranchRequest;
use App\Models\Branch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BranchController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Branch::class);

        $search = trim((string) $request->string('search'));
        $status = $request->string('status')->toString() ?: 'activos';

        $branches = Branch::query()
            ->when($status === 'activos', fn (Builder $q) => $q->where('is_active', true))
            ->when($status === 'inactivos', fn (Builder $q) => $q->where('is_active', false))
            ->when($search !== '', fn (Builder $q) => $q->where('name', 'like', "%{$search}%"))
            ->withCount('users')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Branch $branch) => [
                'id' => $branch->id,
                'name' => $branch->name,
                'address' => $branch->address,
                'phone' => $branch->phone,
                'is_active' => $branch->is_active,
                'users_count' => $branch->users_count,
                'created_at' => $branch->created_at->toIso8601String(),
            ]);

        return Inertia::render('Branches/Index', [
            'branches' => $branches,
            'filters' => ['search' => $search, 'status' => $status],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Branch::class);

        return Inertia::render('Branches/Create');
    }

    public function store(StoreBranchRequest $request): RedirectResponse
    {
        Branch::create($request->safe()->only(['name', 'address', 'phone', 'is_active']));

        return to_route('branches.index')->with('success', 'Sucursal creada.');
    }

    public function edit(Branch $branch): Response
    {
        $this->authorize('update', $branch);

        return Inertia::render('Branches/Edit', [
            'branch' => [
                'id' => $branch->id,
                'name' => $branch->name,
                'address' => $branch->address,
                'phone' => $branch->phone,
                'is_active' => $branch->is_active,
            ],
        ]);
    }

    public function update(UpdateBranchRequest $request, Branch $branch): RedirectResponse
    {
        $branch->update($request->safe()->only(['name', 'address', 'phone', 'is_active']));

        return to_route('branches.index')->with('success', 'Sucursal actualizada.');
    }

    public function destroy(Branch $branch): RedirectResponse
    {
        $this->authorize('delete', $branch);

        $branch->delete();

        return to_route('branches.index')->with('success', 'Sucursal eliminada.');
    }
}
```

- [ ] **Step 6: Register the routes** — in `routes/web.php` add the import and, inside the `Route::middleware('auth')->group(...)`:

```php
use App\Http\Controllers\BranchController;
```

```php
Route::resource('sucursales', BranchController::class)
    ->parameters(['sucursales' => 'branch'])
    ->names('branches')
    ->except(['show']);
```

- [ ] **Step 7: Run tests** — `php artisan test --filter=BranchManagementTest` → PASS.

- [ ] **Step 8: Commit**

```bash
git add app/Http/Controllers/BranchController.php app/Http/Requests/StoreBranchRequest.php app/Http/Requests/UpdateBranchRequest.php routes/web.php tests/Feature/BranchManagementTest.php
git commit -m "Add branch management endpoints"
```

---

## Task 3: Usuario ↔ Sucursal

**Files:**
- Create: `database/migrations/2026_07_24_120200_add_branch_id_to_users_table.php`
- Modify: `app/Models/User.php` (Fillable + `branch()` relation)
- Modify: `app/Http/Requests/StoreUserRequest.php`, `app/Http/Requests/UpdateUserRequest.php` (`branch_id` rule)
- Modify: `app/Http/Controllers/UserController.php` (persist + pass `branchOptions`)
- Modify: `app/Http/Middleware/HandleInertiaRequests.php` (share `auth.user.branch`)
- Test: `tests/Feature/UserBranchTest.php`

**Interfaces:**
- Consumes: `Branch` (Task 1).
- Produces: `User->branch_id`, `User->branch()`; `UserController@create/edit` pass `branchOptions` (`array<int,{value:int,label:string}>`); shared prop `auth.user.branch` = `{id,name}|null`.

- [ ] **Step 1: Write the failing test** — create `tests/Feature/UserBranchTest.php`:

```php
<?php

use App\Models\Branch;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->branch = Branch::factory()->create();
});

it('assigns a branch when creating a user', function () {
    $this->actingAs($this->admin)->post('/usuarios', [
        'name' => 'Vendedora Centro',
        'email' => 'centro@aroma.test',
        'role' => 'vendedor',
        'branch_id' => $this->branch->id,
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'is_active' => true,
    ])->assertRedirect(route('users.index'));

    expect(User::where('email', 'centro@aroma.test')->first()->branch_id)->toBe($this->branch->id);
});

it('updates the branch of a user', function () {
    $vendedor = User::factory()->vendedor()->create();

    $this->actingAs($this->admin)->patch("/usuarios/{$vendedor->id}", [
        'name' => $vendedor->name,
        'email' => $vendedor->email,
        'role' => 'vendedor',
        'branch_id' => $this->branch->id,
        'is_active' => true,
    ])->assertRedirect(route('users.index'));

    expect($vendedor->fresh()->branch_id)->toBe($this->branch->id);
});

it('rejects a branch that does not exist', function () {
    $this->actingAs($this->admin)->post('/usuarios', [
        'name' => 'X',
        'email' => 'x@aroma.test',
        'role' => 'vendedor',
        'branch_id' => 9999,
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertSessionHasErrors('branch_id');
});

it('shares the assigned branch as a prop', function () {
    $vendedor = User::factory()->vendedor()->create(['branch_id' => $this->branch->id]);

    $this->actingAs($vendedor)
        ->get('/dashboard')
        ->assertInertia(fn ($page) => $page
            ->where('auth.user.branch.id', $this->branch->id)
            ->where('auth.user.branch.name', $this->branch->name));
});
```

- [ ] **Step 2: Run it to confirm it fails** — `php artisan test --filter=UserBranchTest` → FAIL.

- [ ] **Step 3: Create the migration** `database/migrations/2026_07_24_120200_add_branch_id_to_users_table.php`:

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
            $table->foreignId('branch_id')->nullable()->after('is_active')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('branch_id');
        });
    }
};
```

- [ ] **Step 4: Update `app/Models/User.php`** — add `'branch_id'` to `#[Fillable(...)]`:

```php
#[Fillable(['name', 'email', 'password', 'role', 'is_active', 'branch_id'])]
```

Add the import and relation (after `initials()`):

```php
use Illuminate\Database\Eloquent\Relations\BelongsTo;
```

```php
public function branch(): BelongsTo
{
    return $this->belongsTo(Branch::class);
}
```

- [ ] **Step 5: Update the FormRequests** — add to the `rules()` array in **both** `app/Http/Requests/StoreUserRequest.php` and `app/Http/Requests/UpdateUserRequest.php`:

```php
'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
```

- [ ] **Step 6: Update `app/Http/Controllers/UserController.php`** — add the import `use App\Models\Branch;`, then:

1. `store()`: `User::create($request->safe()->only(['name', 'email', 'password', 'role', 'is_active', 'branch_id']));`
2. `update()`: add `'branch_id'` to the existing `$data = $request->safe()->only([...])` list.
3. `create()` and `edit()`: add a `branchOptions` prop to `Inertia::render(...)`:

```php
'branchOptions' => Branch::active()->orderBy('name')->get(['id', 'name'])
    ->map(fn (Branch $b) => ['value' => $b->id, 'label' => $b->name])
    ->all(),
```

4. `edit()`: add `'branch_id' => $user->branch_id,` to the returned `user` array.

- [ ] **Step 7: Share the branch prop** — in `app/Http/Middleware/HandleInertiaRequests.php`, inside `auth.user` (after `role_label`):

```php
'branch' => $user->branch === null ? null : [
    'id' => $user->branch->id,
    'name' => $user->branch->name,
],
```

- [ ] **Step 8: Run tests** — `php artisan test --filter=UserBranchTest` → PASS.

- [ ] **Step 9: Regression** — `php artisan test --filter=UserManagementTest` → PASS.

- [ ] **Step 10: Commit**

```bash
git add app/Models/User.php app/Http/Requests/StoreUserRequest.php app/Http/Requests/UpdateUserRequest.php app/Http/Controllers/UserController.php app/Http/Middleware/HandleInertiaRequests.php database/migrations/2026_07_24_120200_add_branch_id_to_users_table.php tests/Feature/UserBranchTest.php
git commit -m "Assign a branch to each user"
```

---

## Task 4: Perfumes — capa de datos y política

**Files:**
- Create: `database/migrations/2026_07_24_120300_create_perfumes_table.php`
- Create: `app/Models/Perfume.php`
- Create: `database/factories/PerfumeFactory.php`
- Create: `app/Policies/PerfumePolicy.php`
- Modify: `app/Providers/AppServiceProvider.php`
- Test: `tests/Feature/PerfumeModelTest.php`

**Interfaces:**
- Produces: `App\Models\Perfume` with auto `uuid`, `scopeActive()`, `inventoryItems()`; `PerfumeFactory` (+`->inactive()`); `PerfumePolicy` (`viewAny/create/update/delete` = Superadmin+Admin).

- [ ] **Step 1: Write the failing test** — create `tests/Feature/PerfumeModelTest.php`:

```php
<?php

use App\Models\Perfume;
use App\Models\User;

it('generates a uuid automatically on creation', function () {
    $perfume = Perfume::factory()->create(['name' => 'Vainilla Noir']);

    expect($perfume->uuid)->not->toBeNull()->toBeString()
        ->and(strlen($perfume->uuid))->toBe(36);
});

it('gives each perfume a distinct uuid', function () {
    $a = Perfume::factory()->create();
    $b = Perfume::factory()->create();

    expect($a->uuid)->not->toBe($b->uuid);
});

it('lets superadmin and admin manage perfumes but not vendedor', function (string $ability) {
    $superadmin = User::factory()->superadmin()->create();
    $admin = User::factory()->admin()->create();
    $vendedor = User::factory()->vendedor()->create();

    expect($superadmin->can($ability, Perfume::class))->toBeTrue()
        ->and($admin->can($ability, Perfume::class))->toBeTrue()
        ->and($vendedor->can($ability, Perfume::class))->toBeFalse();
})->with(['viewAny', 'create']);
```

- [ ] **Step 2: Run it to confirm it fails** — `php artisan test --filter=PerfumeModelTest` → FAIL.

- [ ] **Step 3: Create the migration** `database/migrations/2026_07_24_120300_create_perfumes_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('perfumes', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('perfumes');
    }
};
```

- [ ] **Step 4: Create the model** `app/Models/Perfume.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

#[Fillable(['name', 'description', 'is_active'])]
class Perfume extends Model
{
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * Each extract gets a stable public UUID the moment it is created. It is
     * generated here (not fillable) so it can never be spoofed from a form.
     */
    protected static function booted(): void
    {
        static::creating(function (Perfume $perfume): void {
            $perfume->uuid ??= (string) Str::uuid();
        });
    }

    /** @param Builder<Perfume> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function inventoryItems(): HasMany
    {
        return $this->hasMany(InventoryItem::class);
    }
}
```

- [ ] **Step 5: Create the factory** `database/factories/PerfumeFactory.php`:

```php
<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\Perfume>
 */
class PerfumeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'description' => fake()->sentence(),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
```

- [ ] **Step 6: Create and register the policy** `app/Policies/PerfumePolicy.php` (identical shape to `BranchPolicy`, swap `Branch`→`Perfume`):

```php
<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Perfume;
use App\Models\User;

class PerfumePolicy
{
    private function manages(User $actor): bool
    {
        return in_array($actor->role, [Role::Superadmin, Role::Admin], true);
    }

    public function viewAny(User $actor): bool
    {
        return $this->manages($actor);
    }

    public function create(User $actor): bool
    {
        return $this->manages($actor);
    }

    public function update(User $actor, Perfume $perfume): bool
    {
        return $this->manages($actor);
    }

    public function delete(User $actor, Perfume $perfume): bool
    {
        return $this->manages($actor);
    }
}
```

In `app/Providers/AppServiceProvider.php` add `use App\Models\Perfume;`, `use App\Policies\PerfumePolicy;`, and `Gate::policy(Perfume::class, PerfumePolicy::class);`.

- [ ] **Step 7: Run tests** — `php artisan test --filter=PerfumeModelTest` → PASS.

- [ ] **Step 8: Commit**

```bash
git add app/Models/Perfume.php app/Policies/PerfumePolicy.php app/Providers/AppServiceProvider.php database/migrations/2026_07_24_120300_create_perfumes_table.php database/factories/PerfumeFactory.php tests/Feature/PerfumeModelTest.php
git commit -m "Add the Perfume model with an auto-generated UUID"
```

---

## Task 5: Perfumes — controlador, requests y rutas

**Files:**
- Create: `app/Http/Requests/StorePerfumeRequest.php`, `app/Http/Requests/UpdatePerfumeRequest.php`
- Create: `app/Http/Controllers/PerfumeController.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/PerfumeManagementTest.php`

**Interfaces:**
- Consumes: `Perfume`, `PerfumePolicy` (Task 4).
- Produces: routes `perfumes.index/create/store/edit/update/destroy`; pages `Perfumes/Index` (`perfumes` paginator + `filters`), `Perfumes/Create`, `Perfumes/Edit` (`perfume`).

- [ ] **Step 1: Write the failing feature test** — create `tests/Feature/PerfumeManagementTest.php`:

```php
<?php

use App\Models\Perfume;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->vendedor = User::factory()->vendedor()->create();
});

it('refuses the perfume list to a vendedor', function () {
    $this->actingAs($this->vendedor)->get('/perfumes')->assertForbidden();
});

it('shows the list to an admin', function () {
    Perfume::factory()->create(['name' => 'Ámbar Real']);

    $this->actingAs($this->admin)
        ->get('/perfumes')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Perfumes/Index')
            ->has('perfumes.data', 1)
            ->where('perfumes.data.0.name', 'Ámbar Real'));
});

it('lets an admin create a perfume and auto-assigns a uuid', function () {
    $this->actingAs($this->admin)->post('/perfumes', [
        'name' => 'Sándalo Místico',
        'description' => 'Amaderado intenso.',
        'is_active' => true,
    ])->assertRedirect(route('perfumes.index'));

    $perfume = Perfume::where('name', 'Sándalo Místico')->first();
    expect($perfume)->not->toBeNull()->and($perfume->uuid)->not->toBeNull();
});

it('validates the name is required', function () {
    $this->actingAs($this->admin)->post('/perfumes', ['name' => ''])->assertSessionHasErrors('name');
});

it('lets an admin update a perfume', function () {
    $perfume = Perfume::factory()->create();

    $this->actingAs($this->admin)
        ->patch("/perfumes/{$perfume->id}", ['name' => 'Nuevo Nombre', 'is_active' => false])
        ->assertRedirect(route('perfumes.index'));

    expect($perfume->fresh())->name->toBe('Nuevo Nombre')->is_active->toBeFalse();
});

it('soft deletes a perfume', function () {
    $perfume = Perfume::factory()->create();

    $this->actingAs($this->admin)->delete("/perfumes/{$perfume->id}")->assertRedirect();

    expect(Perfume::find($perfume->id))->toBeNull();
});
```

- [ ] **Step 2: Run it to confirm it fails** — `php artisan test --filter=PerfumeManagementTest` → FAIL (404).

- [ ] **Step 3: Create `app/Http/Requests/StorePerfumeRequest.php`:**

```php
<?php

namespace App\Http\Requests;

use App\Models\Perfume;
use Illuminate\Foundation\Http\FormRequest;

class StorePerfumeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Perfume::class);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['is_active' => $this->boolean('is_active')]);
    }
}
```

- [ ] **Step 4: Create `app/Http/Requests/UpdatePerfumeRequest.php`** — copy Step 3, rename class, drop the `use App\Models\Perfume;` import, and set:

```php
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('perfume'));
    }
```

- [ ] **Step 5: Create the controller** `app/Http/Controllers/PerfumeController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePerfumeRequest;
use App\Http\Requests\UpdatePerfumeRequest;
use App\Models\Perfume;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PerfumeController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Perfume::class);

        $search = trim((string) $request->string('search'));
        $status = $request->string('status')->toString() ?: 'activos';

        $perfumes = Perfume::query()
            ->when($status === 'activos', fn (Builder $q) => $q->where('is_active', true))
            ->when($status === 'inactivos', fn (Builder $q) => $q->where('is_active', false))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner
                ->where('name', 'like', "%{$search}%")
                ->orWhere('uuid', 'like', "%{$search}%")))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Perfume $perfume) => [
                'id' => $perfume->id,
                'uuid' => $perfume->uuid,
                'name' => $perfume->name,
                'description' => $perfume->description,
                'is_active' => $perfume->is_active,
                'created_at' => $perfume->created_at->toIso8601String(),
            ]);

        return Inertia::render('Perfumes/Index', [
            'perfumes' => $perfumes,
            'filters' => ['search' => $search, 'status' => $status],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Perfume::class);

        return Inertia::render('Perfumes/Create');
    }

    public function store(StorePerfumeRequest $request): RedirectResponse
    {
        Perfume::create($request->safe()->only(['name', 'description', 'is_active']));

        return to_route('perfumes.index')->with('success', 'Perfume creado.');
    }

    public function edit(Perfume $perfume): Response
    {
        $this->authorize('update', $perfume);

        return Inertia::render('Perfumes/Edit', [
            'perfume' => [
                'id' => $perfume->id,
                'uuid' => $perfume->uuid,
                'name' => $perfume->name,
                'description' => $perfume->description,
                'is_active' => $perfume->is_active,
            ],
        ]);
    }

    public function update(UpdatePerfumeRequest $request, Perfume $perfume): RedirectResponse
    {
        $perfume->update($request->safe()->only(['name', 'description', 'is_active']));

        return to_route('perfumes.index')->with('success', 'Perfume actualizado.');
    }

    public function destroy(Perfume $perfume): RedirectResponse
    {
        $this->authorize('delete', $perfume);

        $perfume->delete();

        return to_route('perfumes.index')->with('success', 'Perfume eliminado.');
    }
}
```

- [ ] **Step 6: Register the routes** — in `routes/web.php` add `use App\Http\Controllers\PerfumeController;` and:

```php
Route::resource('perfumes', PerfumeController::class)
    ->parameters(['perfumes' => 'perfume'])
    ->names('perfumes')
    ->except(['show']);
```

- [ ] **Step 7: Run tests** — `php artisan test --filter=PerfumeManagementTest` → PASS.

- [ ] **Step 8: Commit**

```bash
git add app/Http/Controllers/PerfumeController.php app/Http/Requests/StorePerfumeRequest.php app/Http/Requests/UpdatePerfumeRequest.php routes/web.php tests/Feature/PerfumeManagementTest.php
git commit -m "Add perfume management endpoints"
```

---

## Task 6: Inventario — items, logs y políticas

**Files:**
- Create migrations `2026_07_24_120400_create_inventory_items_table.php`, `2026_07_24_120500_create_inventory_logs_table.php`
- Create models `app/Models/InventoryItem.php`, `app/Models/InventoryLog.php`
- Create factories `database/factories/InventoryItemFactory.php`, `database/factories/InventoryLogFactory.php`
- Create policies `app/Policies/InventoryItemPolicy.php`, `app/Policies/InventoryLogPolicy.php`
- Modify: `app/Providers/AppServiceProvider.php`
- Test: `tests/Feature/InventoryPolicyTest.php`

**Interfaces:**
- Consumes: `Branch` (Task 1), `Perfume` (Task 4), `User`.
- Produces: `InventoryItem` (`branch()`,`perfume()`,`logs()`), `InventoryLog` (`inventoryItem()`,`user()`); `InventoryItemPolicy` (`viewAny` all roles; `restock` = Super/Admin always, Vendedor only if `branch_id !== null`); `InventoryLogPolicy::viewAny` (Superadmin only).

- [ ] **Step 1: Write the failing policy test** — create `tests/Feature/InventoryPolicyTest.php`:

```php
<?php

use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\InventoryLog;
use App\Models\User;

beforeEach(function () {
    $this->superadmin = User::factory()->superadmin()->create();
    $this->admin = User::factory()->admin()->create();
    $this->vendedorConSucursal = User::factory()->vendedor()->create(['branch_id' => Branch::factory()]);
    $this->vendedorSinSucursal = User::factory()->vendedor()->create(['branch_id' => null]);
});

it('lets every role view the stock', function () {
    expect($this->superadmin->can('viewAny', InventoryItem::class))->toBeTrue()
        ->and($this->admin->can('viewAny', InventoryItem::class))->toBeTrue()
        ->and($this->vendedorConSucursal->can('viewAny', InventoryItem::class))->toBeTrue();
});

it('lets superadmin, admin and a vendedor with a branch restock', function () {
    expect($this->superadmin->can('restock', InventoryItem::class))->toBeTrue()
        ->and($this->admin->can('restock', InventoryItem::class))->toBeTrue()
        ->and($this->vendedorConSucursal->can('restock', InventoryItem::class))->toBeTrue();
});

it('stops a vendedor with no branch from restocking', function () {
    expect($this->vendedorSinSucursal->can('restock', InventoryItem::class))->toBeFalse();
});

it('lets only the superadmin view movement logs', function () {
    expect($this->superadmin->can('viewAny', InventoryLog::class))->toBeTrue()
        ->and($this->admin->can('viewAny', InventoryLog::class))->toBeFalse()
        ->and($this->vendedorConSucursal->can('viewAny', InventoryLog::class))->toBeFalse();
});
```

- [ ] **Step 2: Run it to confirm it fails** — `php artisan test --filter=InventoryPolicyTest` → FAIL.

- [ ] **Step 3: Create migration** `2026_07_24_120400_create_inventory_items_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('perfume_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity_oz', 10, 2)->default(0);
            $table->timestamps();
            $table->unique(['branch_id', 'perfume_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_items');
    }
};
```

- [ ] **Step 4: Create migration** `2026_07_24_120500_create_inventory_logs_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventory_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('quantity_before', 10, 2);
            $table->decimal('quantity_after', 10, 2);
            $table->string('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_logs');
    }
};
```

- [ ] **Step 5: Create model** `app/Models/InventoryItem.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['branch_id', 'perfume_id', 'quantity_oz'])]
class InventoryItem extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['quantity_oz' => 'decimal:2'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function perfume(): BelongsTo
    {
        return $this->belongsTo(Perfume::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(InventoryLog::class);
    }
}
```

- [ ] **Step 6: Create model** `app/Models/InventoryLog.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['inventory_item_id', 'user_id', 'quantity_before', 'quantity_after', 'note'])]
class InventoryLog extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['quantity_before' => 'decimal:2', 'quantity_after' => 'decimal:2'];
    }

    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
```

- [ ] **Step 7: Create factory** `database/factories/InventoryItemFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Perfume;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\InventoryItem>
 */
class InventoryItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'perfume_id' => Perfume::factory(),
            'quantity_oz' => fake()->randomFloat(2, 0, 100),
        ];
    }
}
```

- [ ] **Step 8: Create factory** `database/factories/InventoryLogFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\InventoryItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\InventoryLog>
 */
class InventoryLogFactory extends Factory
{
    public function definition(): array
    {
        return [
            'inventory_item_id' => InventoryItem::factory(),
            'user_id' => User::factory(),
            'quantity_before' => 0,
            'quantity_after' => fake()->randomFloat(2, 1, 50),
        ];
    }
}
```

- [ ] **Step 9: Create policy** `app/Policies/InventoryItemPolicy.php`:

```php
<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

class InventoryItemPolicy
{
    /**
     * All three roles reach the stock screen. A Vendedor is narrowed to their
     * own branch in the controller, not here.
     */
    public function viewAny(User $actor): bool
    {
        return true;
    }

    /**
     * Superadmin and Admin may restock any branch. A Vendedor may restock, but
     * only once they have a branch assigned — the branch itself is forced to
     * theirs in RestockInventoryRequest.
     */
    public function restock(User $actor): bool
    {
        if (in_array($actor->role, [Role::Superadmin, Role::Admin], true)) {
            return true;
        }

        return $actor->role === Role::Vendedor && $actor->branch_id !== null;
    }
}
```

- [ ] **Step 10: Create policy** `app/Policies/InventoryLogPolicy.php`:

```php
<?php

namespace App\Policies;

use App\Models\User;

class InventoryLogPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isSuperadmin();
    }
}
```

In `app/Providers/AppServiceProvider.php` add the imports and:

```php
Gate::policy(InventoryItem::class, InventoryItemPolicy::class);
Gate::policy(InventoryLog::class, InventoryLogPolicy::class);
```

- [ ] **Step 11: Run tests** — `php artisan test --filter=InventoryPolicyTest` → PASS.

- [ ] **Step 12: Commit**

```bash
git add app/Models/InventoryItem.php app/Models/InventoryLog.php app/Policies/InventoryItemPolicy.php app/Policies/InventoryLogPolicy.php app/Providers/AppServiceProvider.php database/migrations/2026_07_24_120400_create_inventory_items_table.php database/migrations/2026_07_24_120500_create_inventory_logs_table.php database/factories/InventoryItemFactory.php database/factories/InventoryLogFactory.php tests/Feature/InventoryPolicyTest.php
git commit -m "Add inventory item and log models with policies"
```

---

## Task 7: Reabastecimiento — acción única con log atómico

**Files:**
- Create: `app/Http/Requests/RestockInventoryRequest.php`
- Create: `app/Http/Controllers/InventoryRestockController.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/RestockTest.php`

**Interfaces:**
- Consumes: `InventoryItem`, `InventoryLog`, `InventoryItemPolicy::restock` (Task 6), `Branch`, `Perfume`.
- Produces: route `inventory.restock` (POST `/stock/reabastecer`). On success increments `inventory_items.quantity_oz` and inserts one `inventory_logs` row.

- [ ] **Step 1: Write the failing test** — create `tests/Feature/RestockTest.php`:

```php
<?php

use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\InventoryLog;
use App\Models\Perfume;
use App\Models\User;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->perfume = Perfume::factory()->create();
    $this->admin = User::factory()->admin()->create();
});

it('creates the stock row and a log on the first restock', function () {
    $this->actingAs($this->admin)->post('/stock/reabastecer', [
        'branch_id' => $this->branch->id,
        'perfume_id' => $this->perfume->id,
        'ounces' => 12.5,
    ])->assertRedirect();

    $item = InventoryItem::where('branch_id', $this->branch->id)->where('perfume_id', $this->perfume->id)->first();
    expect((float) $item->quantity_oz)->toBe(12.5);

    $log = InventoryLog::where('inventory_item_id', $item->id)->first();
    expect($log)->not->toBeNull()
        ->and((float) $log->quantity_before)->toBe(0.0)
        ->and((float) $log->quantity_after)->toBe(12.5)
        ->and($log->user_id)->toBe($this->admin->id);
});

it('adds onto an existing quantity', function () {
    $item = InventoryItem::factory()->create([
        'branch_id' => $this->branch->id,
        'perfume_id' => $this->perfume->id,
        'quantity_oz' => 10,
    ]);

    $this->actingAs($this->admin)->post('/stock/reabastecer', [
        'branch_id' => $this->branch->id,
        'perfume_id' => $this->perfume->id,
        'ounces' => 5.25,
    ]);

    expect((float) $item->fresh()->quantity_oz)->toBe(15.25);
});

it('rejects a non-positive amount', function () {
    $this->actingAs($this->admin)->post('/stock/reabastecer', [
        'branch_id' => $this->branch->id,
        'perfume_id' => $this->perfume->id,
        'ounces' => 0,
    ])->assertSessionHasErrors('ounces');
});

it('forces the branch to the vendedor own branch', function () {
    $ownBranch = Branch::factory()->create();
    $otherBranch = Branch::factory()->create();
    $vendedor = User::factory()->vendedor()->create(['branch_id' => $ownBranch->id]);

    $this->actingAs($vendedor)->post('/stock/reabastecer', [
        'branch_id' => $otherBranch->id,
        'perfume_id' => $this->perfume->id,
        'ounces' => 3,
    ])->assertRedirect();

    expect(InventoryItem::where('branch_id', $ownBranch->id)->where('perfume_id', $this->perfume->id)->exists())->toBeTrue()
        ->and(InventoryItem::where('branch_id', $otherBranch->id)->where('perfume_id', $this->perfume->id)->exists())->toBeFalse();
});

it('refuses a vendedor with no branch', function () {
    $vendedor = User::factory()->vendedor()->create(['branch_id' => null]);

    $this->actingAs($vendedor)->post('/stock/reabastecer', [
        'branch_id' => $this->branch->id,
        'perfume_id' => $this->perfume->id,
        'ounces' => 3,
    ])->assertForbidden();
});
```

- [ ] **Step 2: Run it to confirm it fails** — `php artisan test --filter=RestockTest` → FAIL (404).

- [ ] **Step 3: Create the request** `app/Http/Requests/RestockInventoryRequest.php`:

```php
<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Models\InventoryItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RestockInventoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('restock', InventoryItem::class);
    }

    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'perfume_id' => ['required', 'integer', Rule::exists('perfumes', 'id')->where('is_active', true)],
            'ounces' => ['required', 'numeric', 'gt:0', 'max:99999.99', 'decimal:0,2'],
        ];
    }

    /**
     * A Vendedor may only ever restock their own branch. Overwrite whatever
     * branch the client submitted with their assigned one before validation,
     * so a crafted request cannot touch another branch. Admin/Super keep the
     * submitted branch.
     */
    protected function prepareForValidation(): void
    {
        if ($this->user()->role === Role::Vendedor) {
            $this->merge(['branch_id' => $this->user()->branch_id]);
        }
    }

    public function messages(): array
    {
        return ['ounces.gt' => 'Ingresá una cantidad de onzas mayor a cero.'];
    }
}
```

- [ ] **Step 4: Create the controller** `app/Http/Controllers/InventoryRestockController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Http\Requests\RestockInventoryRequest;
use App\Models\InventoryItem;
use App\Models\InventoryLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class InventoryRestockController extends Controller
{
    public function store(RestockInventoryRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $actorId = $request->user()->id;

        DB::transaction(function () use ($data, $actorId) {
            // Lock the row for the whole read-modify-write so two concurrent
            // restocks cannot both read the same "before" and clobber each
            // other. The unique(branch_id, perfume_id) index is the final
            // backstop against a duplicate row.
            $item = InventoryItem::query()
                ->where('branch_id', $data['branch_id'])
                ->where('perfume_id', $data['perfume_id'])
                ->lockForUpdate()
                ->first();

            $item ??= InventoryItem::create([
                'branch_id' => $data['branch_id'],
                'perfume_id' => $data['perfume_id'],
                'quantity_oz' => 0,
            ]);

            $before = (float) $item->quantity_oz;
            $after = round($before + (float) $data['ounces'], 2);

            $item->update(['quantity_oz' => $after]);

            InventoryLog::create([
                'inventory_item_id' => $item->id,
                'user_id' => $actorId,
                'quantity_before' => $before,
                'quantity_after' => $after,
            ]);
        });

        return back()->with('success', 'Reabastecimiento registrado.');
    }
}
```

- [ ] **Step 5: Register the route** — in `routes/web.php` add `use App\Http\Controllers\InventoryRestockController;` and:

```php
Route::post('/stock/reabastecer', [InventoryRestockController::class, 'store'])->name('inventory.restock');
```

- [ ] **Step 6: Run tests** — `php artisan test --filter=RestockTest` → PASS.

- [ ] **Step 7: Commit**

```bash
git add app/Http/Controllers/InventoryRestockController.php app/Http/Requests/RestockInventoryRequest.php routes/web.php tests/Feature/RestockTest.php
git commit -m "Add the inventory restock action with an atomic log"
```

---

## Task 8: Movimientos (logs) — controlador y ruta

**Files:**
- Create: `app/Http/Controllers/InventoryLogController.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/InventoryLogTest.php`

> The stock-screen controller (`InventoryController@index`) is created in **Task 13** with its screen. This task adds only the logs controller.

**Interfaces:**
- Consumes: `InventoryLog`, `InventoryLogPolicy` (Task 6), `Branch`, `Perfume`.
- Produces: route `inventory-logs.index` (GET `/stock/movimientos`); page `Inventory/Logs`.

- [ ] **Step 1: Write the failing test** — create `tests/Feature/InventoryLogTest.php`:

```php
<?php

use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\InventoryLog;
use App\Models\Perfume;
use App\Models\User;

beforeEach(function () {
    $this->superadmin = User::factory()->superadmin()->create();
    $this->admin = User::factory()->admin()->create();
});

it('shows the movement log to a superadmin', function () {
    $item = InventoryItem::factory()->create([
        'branch_id' => Branch::factory()->create(['name' => 'Centro']),
        'perfume_id' => Perfume::factory()->create(['name' => 'Vainilla']),
    ]);
    InventoryLog::factory()->create([
        'inventory_item_id' => $item->id,
        'user_id' => $this->superadmin->id,
        'quantity_before' => 0,
        'quantity_after' => 10,
    ]);

    $this->actingAs($this->superadmin)
        ->get('/stock/movimientos')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Inventory/Logs')
            ->has('logs.data', 1)
            ->where('logs.data.0.branch', 'Centro')
            ->where('logs.data.0.perfume', 'Vainilla')
            ->where('logs.data.0.delta', '10.00'));
});

it('refuses the movement log to an admin', function () {
    $this->actingAs($this->admin)->get('/stock/movimientos')->assertForbidden();
});
```

- [ ] **Step 2: Run it to confirm it fails** — `php artisan test --filter=InventoryLogTest` → FAIL (404).

- [ ] **Step 3: Create the controller** `app/Http/Controllers/InventoryLogController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\InventoryLog;
use App\Models\Perfume;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InventoryLogController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', InventoryLog::class);

        $branchId = (int) $request->integer('branch');
        $perfumeId = (int) $request->integer('perfume');

        $logs = InventoryLog::query()
            ->with([
                'user:id,name',
                'inventoryItem.branch:id,name',
                'inventoryItem.perfume:id,name,uuid',
            ])
            ->when($branchId > 0, fn ($q) => $q->whereHas('inventoryItem', fn ($i) => $i->where('branch_id', $branchId)))
            ->when($perfumeId > 0, fn ($q) => $q->whereHas('inventoryItem', fn ($i) => $i->where('perfume_id', $perfumeId)))
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (InventoryLog $log) => [
                'id' => $log->id,
                'user' => $log->user?->name ?? 'Usuario eliminado',
                'branch' => $log->inventoryItem->branch->name,
                'perfume' => $log->inventoryItem->perfume->name,
                'uuid' => $log->inventoryItem->perfume->uuid,
                'quantity_before' => $log->quantity_before,
                'quantity_after' => $log->quantity_after,
                'delta' => number_format((float) $log->quantity_after - (float) $log->quantity_before, 2, '.', ''),
                'created_at' => $log->created_at->toIso8601String(),
            ]);

        return Inertia::render('Inventory/Logs', [
            'logs' => $logs,
            'filters' => ['branch' => $branchId ?: null, 'perfume' => $perfumeId ?: null],
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'perfumes' => Perfume::orderBy('name')->get(['id', 'name']),
        ]);
    }
}
```

- [ ] **Step 4: Register the route** — in `routes/web.php` add `use App\Http\Controllers\InventoryLogController;` and:

```php
Route::get('/stock/movimientos', [InventoryLogController::class, 'index'])->name('inventory-logs.index');
```

- [ ] **Step 5: Run tests** — `php artisan test --filter=InventoryLogTest` → PASS.

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/InventoryLogController.php routes/web.php tests/Feature/InventoryLogTest.php
git commit -m "Add the Superadmin-only inventory movement log"
```

---

## Task 9: Gastos — módulo completo

**Files:**
- Create: `app/Enums/ExpenseCategory.php`, `database/migrations/2026_07_24_120600_create_expenses_table.php`, `app/Models/Expense.php`, `database/factories/ExpenseFactory.php`, `app/Policies/ExpensePolicy.php`, `app/Http/Requests/StoreExpenseRequest.php`, `app/Http/Requests/UpdateExpenseRequest.php`, `app/Http/Controllers/ExpenseController.php`
- Modify: `app/Models/User.php` (`expenses()` relation), `app/Providers/AppServiceProvider.php`, `routes/web.php`
- Test: `tests/Feature/ExpenseManagementTest.php`

**Interfaces:**
- Consumes: `Branch` (Task 1), `User`.
- Produces: `ExpenseCategory` (`label()`,`tone()`,`options()`); `Expense`; `ExpensePolicy` (Super/Admin); routes `expenses.index/create/store/edit/update/destroy`; pages `Expenses/Index` (`expenses`,`filters`,`branches`,`categories`), `Expenses/Create` / `Expenses/Edit` (`branches`,`categories`,+`expense` on edit).

- [ ] **Step 1: Write the failing feature test** — create `tests/Feature/ExpenseManagementTest.php`:

```php
<?php

use App\Models\Branch;
use App\Models\Expense;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->vendedor = User::factory()->vendedor()->create();
    $this->branch = Branch::factory()->create();
});

it('refuses the expense list to a vendedor', function () {
    $this->actingAs($this->vendedor)->get('/gastos')->assertForbidden();
});

it('shows the list to an admin', function () {
    Expense::factory()->create(['branch_id' => $this->branch->id, 'concept' => 'Alcohol etílico 5L']);

    $this->actingAs($this->admin)
        ->get('/gastos')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Expenses/Index')
            ->has('expenses.data', 1)
            ->where('expenses.data.0.concept', 'Alcohol etílico 5L'));
});

it('lets an admin record an expense with an optional quantity', function () {
    $this->actingAs($this->admin)->post('/gastos', [
        'branch_id' => $this->branch->id,
        'category' => 'alcohol',
        'concept' => 'Alcohol etílico',
        'amount' => 12500.50,
        'quantity' => 5,
        'unit' => 'L',
        'spent_at' => '2026-07-20',
    ])->assertRedirect(route('expenses.index'));

    $expense = Expense::where('concept', 'Alcohol etílico')->first();
    expect($expense)->not->toBeNull()
        ->and((float) $expense->amount)->toBe(12500.50)
        ->and($expense->user_id)->toBe($this->admin->id);
});

it('rejects an unknown category and a non-positive amount', function () {
    $this->actingAs($this->admin)->post('/gastos', [
        'branch_id' => $this->branch->id,
        'category' => 'inexistente',
        'concept' => 'X',
        'amount' => 0,
        'spent_at' => '2026-07-20',
    ])->assertSessionHasErrors(['category', 'amount']);
});

it('soft deletes an expense', function () {
    $expense = Expense::factory()->create(['branch_id' => $this->branch->id]);

    $this->actingAs($this->admin)->delete("/gastos/{$expense->id}")->assertRedirect();

    expect(Expense::find($expense->id))->toBeNull();
});
```

- [ ] **Step 2: Run it to confirm it fails** — `php artisan test --filter=ExpenseManagementTest` → FAIL.

- [ ] **Step 3: Create the enum** `app/Enums/ExpenseCategory.php`:

```php
<?php

namespace App\Enums;

enum ExpenseCategory: string
{
    case Alcohol = 'alcohol';
    case Feromonas = 'feromonas';
    case Insumo = 'insumo';
    case General = 'general';

    public function label(): string
    {
        return match ($this) {
            self::Alcohol => 'Alcohol',
            self::Feromonas => 'Feromonas',
            self::Insumo => 'Insumo',
            self::General => 'General',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Alcohol => 'info',
            self::Feromonas => 'secondary',
            self::Insumo => 'primary',
            self::General => 'warning',
        };
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $c): array => ['value' => $c->value, 'label' => $c->label()],
            self::cases(),
        );
    }
}
```

- [ ] **Step 4: Create the migration** `database/migrations/2026_07_24_120600_create_expenses_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category', 30)->index();
            $table->string('concept');
            $table->decimal('amount', 12, 2);
            $table->decimal('quantity', 10, 2)->nullable();
            $table->string('unit', 30)->nullable();
            $table->date('spent_at');
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
```

- [ ] **Step 5: Create the model** `app/Models/Expense.php`:

```php
<?php

namespace App\Models;

use App\Enums\ExpenseCategory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['branch_id', 'user_id', 'category', 'concept', 'amount', 'quantity', 'unit', 'spent_at'])]
class Expense extends Model
{
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'category' => ExpenseCategory::class,
            'amount' => 'decimal:2',
            'quantity' => 'decimal:2',
            'spent_at' => 'date',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
```

- [ ] **Step 6: Create the factory** `database/factories/ExpenseFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Enums\ExpenseCategory;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\Expense>
 */
class ExpenseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'user_id' => User::factory(),
            'category' => fake()->randomElement(ExpenseCategory::cases()),
            'concept' => fake()->sentence(3),
            'amount' => fake()->randomFloat(2, 100, 50000),
            'quantity' => null,
            'unit' => null,
            'spent_at' => fake()->dateTimeBetween('-1 month', 'now')->format('Y-m-d'),
        ];
    }
}
```

- [ ] **Step 7: Create and register the policy** `app/Policies/ExpensePolicy.php` (same shape as `BranchPolicy`, swap `Branch`→`Expense`). Then in `AppServiceProvider` add `use App\Models\Expense;`, `use App\Policies\ExpensePolicy;`, and `Gate::policy(Expense::class, ExpensePolicy::class);`.

```php
<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Expense;
use App\Models\User;

class ExpensePolicy
{
    private function manages(User $actor): bool
    {
        return in_array($actor->role, [Role::Superadmin, Role::Admin], true);
    }

    public function viewAny(User $actor): bool
    {
        return $this->manages($actor);
    }

    public function create(User $actor): bool
    {
        return $this->manages($actor);
    }

    public function update(User $actor, Expense $expense): bool
    {
        return $this->manages($actor);
    }

    public function delete(User $actor, Expense $expense): bool
    {
        return $this->manages($actor);
    }
}
```

- [ ] **Step 8: Create the requests** — `app/Http/Requests/StoreExpenseRequest.php`:

```php
<?php

namespace App\Http\Requests;

use App\Enums\ExpenseCategory;
use App\Models\Expense;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Expense::class);
    }

    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'category' => ['required', Rule::enum(ExpenseCategory::class)],
            'concept' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2'],
            'quantity' => ['nullable', 'numeric', 'gt:0', 'max:99999.99', 'decimal:0,2'],
            'unit' => ['nullable', 'string', 'max:30'],
            'spent_at' => ['required', 'date', 'before_or_equal:today'],
        ];
    }
}
```

`app/Http/Requests/UpdateExpenseRequest.php` — copy the file, rename the class, drop the `use App\Models\Expense;` import, and set `authorize()` to `return $this->user()->can('update', $this->route('expense'));`.

- [ ] **Step 9: Create the controller** `app/Http/Controllers/ExpenseController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Enums\ExpenseCategory;
use App\Http\Requests\StoreExpenseRequest;
use App\Http\Requests\UpdateExpenseRequest;
use App\Models\Branch;
use App\Models\Expense;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Expense::class);

        $search = trim((string) $request->string('search'));
        $branchId = (int) $request->integer('branch');
        $category = $request->string('category')->toString();

        $expenses = Expense::query()
            ->with(['branch:id,name', 'user:id,name'])
            ->when($search !== '', fn (Builder $q) => $q->where('concept', 'like', "%{$search}%"))
            ->when($branchId > 0, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when(ExpenseCategory::tryFrom($category) !== null, fn (Builder $q) => $q->where('category', $category))
            ->latest('spent_at')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Expense $expense) => [
                'id' => $expense->id,
                'branch' => $expense->branch->name,
                'user' => $expense->user?->name ?? '—',
                'category' => $expense->category->value,
                'category_label' => $expense->category->label(),
                'category_tone' => $expense->category->tone(),
                'concept' => $expense->concept,
                'amount' => $expense->amount,
                'quantity' => $expense->quantity,
                'unit' => $expense->unit,
                'spent_at' => $expense->spent_at->toIso8601String(),
            ]);

        return Inertia::render('Expenses/Index', [
            'expenses' => $expenses,
            'filters' => ['search' => $search, 'branch' => $branchId ?: null, 'category' => $category],
            'branches' => Branch::active()->orderBy('name')->get(['id', 'name']),
            'categories' => ExpenseCategory::options(),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Expense::class);

        return Inertia::render('Expenses/Create', [
            'branches' => Branch::active()->orderBy('name')->get(['id', 'name']),
            'categories' => ExpenseCategory::options(),
        ]);
    }

    public function store(StoreExpenseRequest $request): RedirectResponse
    {
        $request->user()->expenses()->create($request->validated());

        return to_route('expenses.index')->with('success', 'Gasto registrado.');
    }

    public function edit(Expense $expense): Response
    {
        $this->authorize('update', $expense);

        return Inertia::render('Expenses/Edit', [
            'expense' => [
                'id' => $expense->id,
                'branch_id' => $expense->branch_id,
                'category' => $expense->category->value,
                'concept' => $expense->concept,
                'amount' => $expense->amount,
                'quantity' => $expense->quantity,
                'unit' => $expense->unit,
                'spent_at' => $expense->spent_at->toDateString(),
            ],
            'branches' => Branch::active()->orderBy('name')->get(['id', 'name']),
            'categories' => ExpenseCategory::options(),
        ]);
    }

    public function update(UpdateExpenseRequest $request, Expense $expense): RedirectResponse
    {
        $expense->update($request->validated());

        return to_route('expenses.index')->with('success', 'Gasto actualizado.');
    }

    public function destroy(Expense $expense): RedirectResponse
    {
        $this->authorize('delete', $expense);

        $expense->delete();

        return to_route('expenses.index')->with('success', 'Gasto eliminado.');
    }
}
```

Note: `store()` uses `$request->user()->expenses()->create(...)` so `user_id` is stamped automatically. `update()` uses `$request->validated()`, which contains a client `branch_id` but never `user_id` — the original author is preserved.

- [ ] **Step 10: Add the `expenses()` relation to User** — in `app/Models/User.php`, near `branch()`:

```php
public function expenses(): \Illuminate\Database\Eloquent\Relations\HasMany
{
    return $this->hasMany(Expense::class);
}
```

- [ ] **Step 11: Register the routes** — in `routes/web.php` add `use App\Http\Controllers\ExpenseController;` and:

```php
Route::resource('gastos', ExpenseController::class)
    ->parameters(['gastos' => 'expense'])
    ->names('expenses')
    ->except(['show']);
```

- [ ] **Step 12: Run tests** — `php artisan test --filter=ExpenseManagementTest` → PASS.

- [ ] **Step 13: Commit**

```bash
git add app/Enums/ExpenseCategory.php app/Models/Expense.php app/Models/User.php app/Policies/ExpensePolicy.php app/Http/Requests/StoreExpenseRequest.php app/Http/Requests/UpdateExpenseRequest.php app/Http/Controllers/ExpenseController.php app/Providers/AppServiceProvider.php routes/web.php database/migrations/2026_07_24_120600_create_expenses_table.php database/factories/ExpenseFactory.php tests/Feature/ExpenseManagementTest.php
git commit -m "Add the per-branch expense ledger"
```

---

## Task 10: Frontend — base compartida (helpers, gates, sidebar)

**Files:**
- Modify: `resources/js/lib/format.js` (add `formatCurrency`, `formatOunces`)
- Create: `resources/js/Components/ui/textarea.jsx`
- Create: `resources/js/Components/ListSearch.jsx`
- Modify: `app/Http/Middleware/HandleInertiaRequests.php` (full `can` gate block)
- Modify: `resources/js/Components/AppSidebar.jsx` (activate real nav)
- Test: `tests/Feature/SharedPropsTest.php`

**Interfaces:**
- Produces: JS `formatCurrency(number)` → `"$ 12.500,50"`, `formatOunces(number|string)` → `"12,50 oz"`; `<Textarea>`; `<ListSearch routeName filters only placeholder label />`; shared prop `auth.user.can` with `viewBranches/viewPerfumes/viewStock/restock/viewInventoryLogs/viewExpenses` (plus existing `viewUsers/createUsers`).

- [ ] **Step 1: Write the failing test** — create `tests/Feature/SharedPropsTest.php`:

```php
<?php

use App\Models\User;

it('exposes the new capability gates to a superadmin', function () {
    $this->actingAs(User::factory()->superadmin()->create())
        ->get('/dashboard')
        ->assertInertia(fn ($page) => $page
            ->where('auth.user.can.viewBranches', true)
            ->where('auth.user.can.viewPerfumes', true)
            ->where('auth.user.can.viewStock', true)
            ->where('auth.user.can.viewInventoryLogs', true)
            ->where('auth.user.can.viewExpenses', true));
});

it('hides management gates from a vendedor but keeps stock', function () {
    $this->actingAs(User::factory()->vendedor()->create())
        ->get('/dashboard')
        ->assertInertia(fn ($page) => $page
            ->where('auth.user.can.viewBranches', false)
            ->where('auth.user.can.viewInventoryLogs', false)
            ->where('auth.user.can.viewStock', true));
});
```

- [ ] **Step 2: Run it to confirm it fails** — `php artisan test --filter=SharedPropsTest` → FAIL.

- [ ] **Step 3: Extend the shared `can` gates** — in `app/Http/Middleware/HandleInertiaRequests.php` add the imports and replace the `can` array inside `auth.user`:

```php
use App\Models\Branch;
use App\Models\Expense;
use App\Models\InventoryItem;
use App\Models\InventoryLog;
use App\Models\Perfume;
```

```php
'can' => [
    'viewUsers' => $user->can('viewAny', User::class),
    'createUsers' => $user->can('create', User::class),
    'viewBranches' => $user->can('viewAny', Branch::class),
    'viewPerfumes' => $user->can('viewAny', Perfume::class),
    'viewStock' => $user->can('viewAny', InventoryItem::class),
    'restock' => $user->can('restock', InventoryItem::class),
    'viewInventoryLogs' => $user->can('viewAny', InventoryLog::class),
    'viewExpenses' => $user->can('viewAny', Expense::class),
],
```

- [ ] **Step 4: Run the shared-props test** — `php artisan test --filter=SharedPropsTest` → PASS. (Frontend steps below have no PHP test; they are verified by the build in Step 8 and by the module feature tests.)

- [ ] **Step 5: Add the format helpers** — append to `resources/js/lib/format.js`:

```js
const CURRENCY = new Intl.NumberFormat('es-AR', {
    style: 'currency',
    currency: 'ARS',
    minimumFractionDigits: 2,
});

export function formatCurrency(value) {
    return CURRENCY.format(Number(value ?? 0));
}

const OUNCES = new Intl.NumberFormat('es-AR', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

export function formatOunces(value) {
    return `${OUNCES.format(Number(value ?? 0))} oz`;
}
```

- [ ] **Step 6: Create the Textarea** `resources/js/Components/ui/textarea.jsx`:

```jsx
import * as React from 'react';
import { cn } from '@/lib/utils';

function Textarea({ className, ...props }) {
    return (
        <textarea
            data-slot="textarea"
            className={cn(
                'flex min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50 md:text-sm dark:bg-input/30',
                'focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50',
                'aria-invalid:border-destructive aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40',
                className,
            )}
            {...props}
        />
    );
}

export { Textarea };
```

- [ ] **Step 7: Create the reusable search** `resources/js/Components/ListSearch.jsx`:

```jsx
import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Search } from 'lucide-react';
import { Input } from '@/Components/ui/input';

export default function ListSearch({ routeName, filters, only, placeholder, label }) {
    const [search, setSearch] = useState(filters.search ?? '');
    const first = useRef(true);

    // Debounced so typing does not fire a request per keystroke.
    useEffect(() => {
        if (first.current) {
            first.current = false;

            return;
        }

        const timer = setTimeout(() => {
            router.get(
                route(routeName),
                { ...filters, search, page: 1 },
                { preserveState: true, preserveScroll: true, replace: true, only },
            );
        }, 300);

        return () => clearTimeout(timer);
    }, [search]);

    return (
        <div className="relative min-w-[14rem] flex-1">
            <Search
                className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                aria-hidden="true"
            />
            <Input
                type="search"
                value={search}
                placeholder={placeholder}
                aria-label={label}
                className="pl-9"
                onChange={(event) => setSearch(event.target.value)}
            />
        </div>
    );
}
```

- [ ] **Step 8: Rewrite the sidebar** — replace `resources/js/Components/AppSidebar.jsx` entirely:

```jsx
import { Link, usePage } from '@inertiajs/react';
import {
    Boxes,
    Contact,
    LayoutDashboard,
    ReceiptText,
    ScrollText,
    SprayCan,
    Store,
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

const COMING_SOON = [
    { label: 'Ventas', icon: ReceiptText },
    { label: 'Clientes', icon: Contact },
];

function NavLink({ href, icon: Icon, label, active }) {
    return (
        <SidebarMenuItem>
            <SidebarMenuButton asChild isActive={active} tooltip={label}>
                <Link href={href}>
                    <Icon className="size-5" />
                    <span>{label}</span>
                </Link>
            </SidebarMenuButton>
            {active && (
                <span
                    className="pointer-events-none absolute inset-y-0 right-0 w-1.5 rounded bg-primary group-data-[collapsible=icon]:hidden"
                    aria-hidden="true"
                />
            )}
        </SidebarMenuItem>
    );
}

export default function AppSidebar() {
    const { props, url: current } = usePage();
    const can = props.auth.user?.can ?? {};

    const isActive = (prefix) => current === prefix || current.startsWith(`${prefix}/`);

    return (
        <Sidebar collapsible="icon">
            <SidebarHeader className="group-data-[collapsible=icon]:px-0">
                <Link
                    href={route('dashboard')}
                    className="flex items-center gap-2 px-2 py-1.5 group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0"
                >
                    <span
                        className="grid size-10 shrink-0 place-items-center rounded-xl rounded-bl-[4px] text-base font-bold text-primary-foreground"
                        style={{ background: 'var(--brand-gradient)' }}
                        aria-hidden="true"
                    >
                        A
                    </span>
                    <span className="text-lg font-semibold group-data-[collapsible=icon]:hidden">
                        Aroma<span className="text-primary">.</span>
                    </span>
                </Link>
            </SidebarHeader>

            <SidebarContent>
                <SidebarGroup>
                    <SidebarGroupLabel>Principal</SidebarGroupLabel>
                    <SidebarMenu>
                        <NavLink href={route('dashboard')} icon={LayoutDashboard} label="Dashboard" active={isActive('/dashboard')} />
                    </SidebarMenu>
                </SidebarGroup>

                {(can.viewUsers || can.viewBranches) && (
                    <SidebarGroup>
                        <SidebarGroupLabel>Administración</SidebarGroupLabel>
                        <SidebarMenu>
                            {can.viewUsers && (
                                <NavLink href={route('users.index')} icon={Users} label="Usuarios" active={isActive('/usuarios')} />
                            )}
                            {can.viewBranches && (
                                <NavLink href={route('branches.index')} icon={Store} label="Sucursales" active={isActive('/sucursales')} />
                            )}
                        </SidebarMenu>
                    </SidebarGroup>
                )}

                {(can.viewPerfumes || can.viewStock || can.viewInventoryLogs) && (
                    <SidebarGroup>
                        <SidebarGroupLabel>Inventario</SidebarGroupLabel>
                        <SidebarMenu>
                            {can.viewPerfumes && (
                                <NavLink href={route('perfumes.index')} icon={SprayCan} label="Perfumes" active={isActive('/perfumes')} />
                            )}
                            {can.viewStock && (
                                <NavLink href={route('inventory.index')} icon={Boxes} label="Stock" active={current === '/stock'} />
                            )}
                            {can.viewInventoryLogs && (
                                <NavLink href={route('inventory-logs.index')} icon={ScrollText} label="Movimientos" active={isActive('/stock/movimientos')} />
                            )}
                        </SidebarMenu>
                    </SidebarGroup>
                )}

                {can.viewExpenses && (
                    <SidebarGroup>
                        <SidebarGroupLabel>Finanzas</SidebarGroupLabel>
                        <SidebarMenu>
                            <NavLink href={route('expenses.index')} icon={Wallet} label="Gastos" active={isActive('/gastos')} />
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
                                    <Icon className="size-5" />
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
                    <NavLink href={route('profile.edit')} icon={UserCircle} label="Mi perfil" active={isActive('/perfil')} />
                </SidebarMenu>
            </SidebarFooter>
        </Sidebar>
    );
}
```

Note: the `Stock` link uses `current === '/stock'` (exact) so it does not also light up on `/stock/movimientos`.

- [ ] **Step 9: Build the frontend** — `npm run build` → completes with no errors.

- [ ] **Step 10: Commit**

```bash
git add resources/js/lib/format.js resources/js/Components/ui/textarea.jsx resources/js/Components/ListSearch.jsx resources/js/Components/AppSidebar.jsx app/Http/Middleware/HandleInertiaRequests.php tests/Feature/SharedPropsTest.php
git commit -m "Wire capability gates and inventory navigation into the shell"
```

---

## Task 11: Frontend — Sucursales (Index / Create / Edit)

**Files:**
- Create: `resources/js/Components/BranchForm.jsx`
- Create: `resources/js/Pages/Branches/Index.jsx`, `resources/js/Pages/Branches/Create.jsx`, `resources/js/Pages/Branches/Edit.jsx`

**Interfaces:**
- Consumes: `branches` paginator + `filters` (Task 2), `auth.user.can.viewBranches`; `ListSearch`, `PageHeader`, `EmptyState`, `Pagination`, `StatusBadge`, `ConfirmDialog`, `ui/*`.

- [ ] **Step 1: Create the shared form** `resources/js/Components/BranchForm.jsx`:

```jsx
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';

function Field({ id, label, error, children }) {
    return (
        <div className="space-y-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {error && <p role="alert" className="text-sm text-danger">{error}</p>}
        </div>
    );
}

export default function BranchForm({ form, onSubmit, submitLabel, footer = null }) {
    const { data, setData, processing, errors } = form;

    return (
        <form onSubmit={onSubmit} className="space-y-6">
            <div className="grid gap-6 sm:grid-cols-2">
                <Field id="name" label="Nombre" error={errors.name}>
                    <Input id="name" value={data.name} required aria-invalid={Boolean(errors.name)} onChange={(e) => setData('name', e.target.value)} />
                </Field>

                <Field id="phone" label="Teléfono" error={errors.phone}>
                    <Input id="phone" value={data.phone} onChange={(e) => setData('phone', e.target.value)} />
                </Field>

                <div className="sm:col-span-2">
                    <Field id="address" label="Dirección" error={errors.address}>
                        <Input id="address" value={data.address} onChange={(e) => setData('address', e.target.value)} />
                    </Field>
                </div>

                <div className="flex items-center gap-3">
                    <Switch id="is_active" checked={data.is_active} onCheckedChange={(v) => setData('is_active', v)} />
                    <Label htmlFor="is_active" className="font-normal">
                        Sucursal habilitada
                        <span className="block text-xs text-muted-foreground">Si está apagada, no se puede elegir para reabastecer ni cargar gastos.</span>
                    </Label>
                </div>
            </div>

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

- [ ] **Step 2: Create the list** `resources/js/Pages/Branches/Index.jsx`:

```jsx
import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { MoreHorizontal, Pencil, Plus, Store, Trash2 } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import StatusBadge from '@/Components/StatusBadge';
import ConfirmDialog from '@/Components/ConfirmDialog';
import ListSearch from '@/Components/ListSearch';
import Pagination from '@/Components/DataTable/Pagination';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/Components/ui/dropdown-menu';
import { Tabs, TabsList, TabsTrigger } from '@/Components/ui/tabs';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';

const STATUSES = [
    { value: 'activos', label: 'Activas' },
    { value: 'inactivos', label: 'Inactivas' },
    { value: 'todos', label: 'Todas' },
];

export default function Index({ branches, filters }) {
    const [confirming, setConfirming] = useState(null);

    const navigate = (overrides) =>
        router.get(route('branches.index'), { ...filters, ...overrides, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['branches', 'filters'] });

    const del = () => {
        router.delete(route('branches.destroy', confirming.id), { preserveScroll: true });
        setConfirming(null);
    };

    return (
        <AppLayout title="Sucursales" breadcrumbs={[{ label: 'Administración' }]}>
            <PageHeader
                title="Sucursales"
                description="Los locales donde se guarda el stock y se registran los gastos."
                action={
                    <Button asChild>
                        <Link href={route('branches.create')}><Plus className="size-4" />Nueva sucursal</Link>
                    </Button>
                }
            />

            <Card className="rounded-lg">
                <CardContent className="space-y-4 p-6 pb-0">
                    <div className="flex flex-wrap items-center gap-3">
                        <ListSearch routeName="branches.index" filters={filters} only={['branches', 'filters']} placeholder="Buscar por nombre" label="Buscar sucursales" />
                        <Tabs value={filters.status} onValueChange={(v) => navigate({ status: v })}>
                            <TabsList>
                                {STATUSES.map((s) => <TabsTrigger key={s.value} value={s.value}>{s.label}</TabsTrigger>)}
                            </TabsList>
                        </Tabs>
                    </div>
                </CardContent>

                {branches.data.length === 0 ? (
                    <EmptyState icon={Store} title="No hay sucursales que coincidan" description="Probá con otro término o creá una nueva." />
                ) : (
                    <>
                        <div className="mt-4 overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Sucursal</TableHead>
                                        <TableHead>Teléfono</TableHead>
                                        <TableHead>Usuarios</TableHead>
                                        <TableHead>Estado</TableHead>
                                        <TableHead className="w-12"><span className="sr-only">Acciones</span></TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {branches.data.map((branch) => (
                                        <TableRow key={branch.id}>
                                            <TableCell>
                                                <p className="font-medium">{branch.name}</p>
                                                {branch.address && <p className="truncate text-xs text-muted-foreground">{branch.address}</p>}
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">{branch.phone ?? '—'}</TableCell>
                                            <TableCell className="tabular-nums text-muted-foreground">{branch.users_count}</TableCell>
                                            <TableCell><StatusBadge isActive={branch.is_active} deletedAt={null} /></TableCell>
                                            <TableCell>
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger asChild>
                                                        <Button variant="ghost" size="icon" aria-label={`Acciones para ${branch.name}`}><MoreHorizontal className="size-4" /></Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end" className="w-48">
                                                        <DropdownMenuItem asChild>
                                                            <Link href={route('branches.edit', branch.id)}><Pencil className="size-4" />Editar</Link>
                                                        </DropdownMenuItem>
                                                        <DropdownMenuSeparator />
                                                        <DropdownMenuItem className="text-danger focus:text-danger" onSelect={() => setConfirming(branch)}>
                                                            <Trash2 className="size-4" />Eliminar
                                                        </DropdownMenuItem>
                                                    </DropdownMenuContent>
                                                </DropdownMenu>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                        <Pagination meta={branches} />
                    </>
                )}
            </Card>

            {confirming && (
                <ConfirmDialog
                    open
                    onOpenChange={() => setConfirming(null)}
                    title="¿Eliminar sucursal?"
                    description={`${confirming.name} sale del listado. El stock y los gastos históricos se conservan.`}
                    confirmLabel="Eliminar"
                    variant="danger"
                    onConfirm={del}
                />
            )}
        </AppLayout>
    );
}
```

- [ ] **Step 3: Create** `resources/js/Pages/Branches/Create.jsx`:

```jsx
import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import BranchForm from '@/Components/BranchForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Create() {
    const form = useForm({ name: '', address: '', phone: '', is_active: true });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('branches.store'));
    };

    return (
        <AppLayout title="Nueva sucursal" breadcrumbs={[{ label: 'Administración' }, { label: 'Sucursales', href: route('branches.index') }]}>
            <PageHeader title="Nueva sucursal" description="Cargá los datos del local." />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <BranchForm
                        form={form}
                        onSubmit={submit}
                        submitLabel="Crear sucursal"
                        footer={<Button asChild variant="ghost"><Link href={route('branches.index')}>Cancelar</Link></Button>}
                    />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
```

- [ ] **Step 4: Create** `resources/js/Pages/Branches/Edit.jsx`:

```jsx
import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import BranchForm from '@/Components/BranchForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Edit({ branch }) {
    const form = useForm({
        name: branch.name,
        address: branch.address ?? '',
        phone: branch.phone ?? '',
        is_active: branch.is_active,
    });

    const submit = (e) => {
        e.preventDefault();
        form.patch(route('branches.update', branch.id));
    };

    return (
        <AppLayout title="Editar sucursal" breadcrumbs={[{ label: 'Administración' }, { label: 'Sucursales', href: route('branches.index') }]}>
            <PageHeader title="Editar sucursal" description={branch.name} />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <BranchForm
                        form={form}
                        onSubmit={submit}
                        submitLabel="Guardar cambios"
                        footer={<Button asChild variant="ghost"><Link href={route('branches.index')}>Cancelar</Link></Button>}
                    />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
```

- [ ] **Step 5: Build** — `npm run build` → no errors. Then re-run the branch suite to confirm the Inertia render assertions still pass: `php artisan test --filter=BranchManagementTest` → PASS.

- [ ] **Step 6: Commit**

```bash
git add resources/js/Components/BranchForm.jsx resources/js/Pages/Branches/
git commit -m "Add the branches screens"
```

---

## Task 12: Frontend — Perfumes (Index / Create / Edit)

**Files:**
- Create: `resources/js/Components/PerfumeForm.jsx`
- Create: `resources/js/Pages/Perfumes/Index.jsx`, `resources/js/Pages/Perfumes/Create.jsx`, `resources/js/Pages/Perfumes/Edit.jsx`

**Interfaces:**
- Consumes: `perfumes` paginator + `filters` (Task 5); `ListSearch`, `Textarea`, `PageHeader`, `EmptyState`, `Pagination`, `StatusBadge`, `ConfirmDialog`, `ui/*`.

- [ ] **Step 1: Create the shared form** `resources/js/Components/PerfumeForm.jsx`:

```jsx
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { Textarea } from '@/Components/ui/textarea';

function Field({ id, label, error, children }) {
    return (
        <div className="space-y-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {error && <p role="alert" className="text-sm text-danger">{error}</p>}
        </div>
    );
}

export default function PerfumeForm({ form, onSubmit, submitLabel, footer = null }) {
    const { data, setData, processing, errors } = form;

    return (
        <form onSubmit={onSubmit} className="space-y-6">
            <Field id="name" label="Nombre del extracto" error={errors.name}>
                <Input id="name" value={data.name} required aria-invalid={Boolean(errors.name)} onChange={(e) => setData('name', e.target.value)} />
            </Field>

            <Field id="description" label="Descripción" error={errors.description}>
                <Textarea id="description" value={data.description} rows={3} onChange={(e) => setData('description', e.target.value)} />
            </Field>

            <div className="flex items-center gap-3">
                <Switch id="is_active" checked={data.is_active} onCheckedChange={(v) => setData('is_active', v)} />
                <Label htmlFor="is_active" className="font-normal">
                    Perfume activo
                    <span className="block text-xs text-muted-foreground">Solo los activos se pueden reabastecer.</span>
                </Label>
            </div>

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

- [ ] **Step 2: Create the list** `resources/js/Pages/Perfumes/Index.jsx`:

```jsx
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { MoreHorizontal, Pencil, Plus, SprayCan, Trash2 } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import StatusBadge from '@/Components/StatusBadge';
import ConfirmDialog from '@/Components/ConfirmDialog';
import ListSearch from '@/Components/ListSearch';
import Pagination from '@/Components/DataTable/Pagination';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/Components/ui/dropdown-menu';
import { Tabs, TabsList, TabsTrigger } from '@/Components/ui/tabs';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';

const STATUSES = [
    { value: 'activos', label: 'Activos' },
    { value: 'inactivos', label: 'Inactivos' },
    { value: 'todos', label: 'Todos' },
];

export default function Index({ perfumes, filters }) {
    const [confirming, setConfirming] = useState(null);

    const navigate = (overrides) =>
        router.get(route('perfumes.index'), { ...filters, ...overrides, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['perfumes', 'filters'] });

    const del = () => {
        router.delete(route('perfumes.destroy', confirming.id), { preserveScroll: true });
        setConfirming(null);
    };

    return (
        <AppLayout title="Perfumes" breadcrumbs={[{ label: 'Inventario' }]}>
            <PageHeader
                title="Perfumes"
                description="El catálogo de extractos. Cada uno lleva un código único."
                action={
                    <Button asChild>
                        <Link href={route('perfumes.create')}><Plus className="size-4" />Nuevo perfume</Link>
                    </Button>
                }
            />

            <Card className="rounded-lg">
                <CardContent className="space-y-4 p-6 pb-0">
                    <div className="flex flex-wrap items-center gap-3">
                        <ListSearch routeName="perfumes.index" filters={filters} only={['perfumes', 'filters']} placeholder="Buscar por nombre o código" label="Buscar perfumes" />
                        <Tabs value={filters.status} onValueChange={(v) => navigate({ status: v })}>
                            <TabsList>{STATUSES.map((s) => <TabsTrigger key={s.value} value={s.value}>{s.label}</TabsTrigger>)}</TabsList>
                        </Tabs>
                    </div>
                </CardContent>

                {perfumes.data.length === 0 ? (
                    <EmptyState icon={SprayCan} title="No hay perfumes que coincidan" description="Probá con otro término o creá uno nuevo." />
                ) : (
                    <>
                        <div className="mt-4 overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Código</TableHead>
                                        <TableHead>Perfume</TableHead>
                                        <TableHead>Estado</TableHead>
                                        <TableHead className="w-12"><span className="sr-only">Acciones</span></TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {perfumes.data.map((perfume) => (
                                        <TableRow key={perfume.id}>
                                            <TableCell><code className="rounded bg-muted px-1.5 py-0.5 text-xs text-muted-foreground">{perfume.uuid.slice(0, 8)}</code></TableCell>
                                            <TableCell>
                                                <p className="font-medium">{perfume.name}</p>
                                                {perfume.description && <p className="max-w-md truncate text-xs text-muted-foreground">{perfume.description}</p>}
                                            </TableCell>
                                            <TableCell><StatusBadge isActive={perfume.is_active} deletedAt={null} /></TableCell>
                                            <TableCell>
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger asChild>
                                                        <Button variant="ghost" size="icon" aria-label={`Acciones para ${perfume.name}`}><MoreHorizontal className="size-4" /></Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end" className="w-48">
                                                        <DropdownMenuItem asChild>
                                                            <Link href={route('perfumes.edit', perfume.id)}><Pencil className="size-4" />Editar</Link>
                                                        </DropdownMenuItem>
                                                        <DropdownMenuSeparator />
                                                        <DropdownMenuItem className="text-danger focus:text-danger" onSelect={() => setConfirming(perfume)}>
                                                            <Trash2 className="size-4" />Eliminar
                                                        </DropdownMenuItem>
                                                    </DropdownMenuContent>
                                                </DropdownMenu>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                        <Pagination meta={perfumes} />
                    </>
                )}
            </Card>

            {confirming && (
                <ConfirmDialog
                    open
                    onOpenChange={() => setConfirming(null)}
                    title="¿Eliminar perfume?"
                    description={`${confirming.name} sale del catálogo. El stock histórico se conserva.`}
                    confirmLabel="Eliminar"
                    variant="danger"
                    onConfirm={del}
                />
            )}
        </AppLayout>
    );
}
```

- [ ] **Step 3: Create** `resources/js/Pages/Perfumes/Create.jsx`:

```jsx
import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import PerfumeForm from '@/Components/PerfumeForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Create() {
    const form = useForm({ name: '', description: '', is_active: true });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('perfumes.store'));
    };

    return (
        <AppLayout title="Nuevo perfume" breadcrumbs={[{ label: 'Inventario' }, { label: 'Perfumes', href: route('perfumes.index') }]}>
            <PageHeader title="Nuevo perfume" description="El código único se genera solo." />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <PerfumeForm form={form} onSubmit={submit} submitLabel="Crear perfume" footer={<Button asChild variant="ghost"><Link href={route('perfumes.index')}>Cancelar</Link></Button>} />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
```

- [ ] **Step 4: Create** `resources/js/Pages/Perfumes/Edit.jsx`:

```jsx
import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import PerfumeForm from '@/Components/PerfumeForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Edit({ perfume }) {
    const form = useForm({
        name: perfume.name,
        description: perfume.description ?? '',
        is_active: perfume.is_active,
    });

    const submit = (e) => {
        e.preventDefault();
        form.patch(route('perfumes.update', perfume.id));
    };

    return (
        <AppLayout title="Editar perfume" breadcrumbs={[{ label: 'Inventario' }, { label: 'Perfumes', href: route('perfumes.index') }]}>
            <PageHeader title="Editar perfume" description={`Código ${perfume.uuid}`} />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <PerfumeForm form={form} onSubmit={submit} submitLabel="Guardar cambios" footer={<Button asChild variant="ghost"><Link href={route('perfumes.index')}>Cancelar</Link></Button>} />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
```

- [ ] **Step 5: Build** — `npm run build` → no errors. `php artisan test --filter=PerfumeManagementTest` → PASS.

- [ ] **Step 6: Commit**

```bash
git add resources/js/Components/PerfumeForm.jsx resources/js/Pages/Perfumes/
git commit -m "Add the perfumes screens"
```

---

## Task 13: Stock — la vista central (reabastecer + crear perfume)

This is the item-4 screen: one view where users see the stock of the selected branch and can either add ounces or create a new perfume.

**Files:**
- Create: `app/Http/Controllers/InventoryController.php`
- Modify: `routes/web.php`
- Create: `resources/js/Pages/Inventory/Index.jsx`
- Create: `resources/js/Components/RestockDialog.jsx`
- Create: `resources/js/Components/NewPerfumeDialog.jsx`
- Test: `tests/Feature/StockScreenTest.php`

**Interfaces:**
- Consumes: `InventoryItem`, `InventoryItemPolicy::viewAny`, `Branch`, `Perfume`, `Role`; route `inventory.restock` (Task 7), `perfumes.store` (Task 5); `StatCard`, `formatOunces`, `ui/dialog`, `ui/select`.
- Produces: route `inventory.index` (GET `/stock`); page `Inventory/Index` with props `branches`, `selectedBranchId`, `items[]` (`{perfume_id,uuid,name,quantity_oz,is_active}`), `stats`, `filters`, `canManagePerfumes`, `canSwitchBranch`, `restock`.

- [ ] **Step 1: Write the failing test** — create `tests/Feature/StockScreenTest.php`:

```php
<?php

use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\Perfume;
use App\Models\User;

it('shows the stock of the selected branch to an admin', function () {
    $branch = Branch::factory()->create(['name' => 'Centro']);
    $perfume = Perfume::factory()->create(['name' => 'Vainilla']);
    InventoryItem::factory()->create(['branch_id' => $branch->id, 'perfume_id' => $perfume->id, 'quantity_oz' => 12.5]);

    $this->actingAs(User::factory()->admin()->create())
        ->get("/stock?branch={$branch->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Inventory/Index')
            ->where('selectedBranchId', $branch->id)
            ->where('canSwitchBranch', true)
            ->has('items', 1)
            ->where('items.0.name', 'Vainilla')
            ->where('items.0.quantity_oz', '12.50'));
});

it('locks a vendedor to their own branch', function () {
    $own = Branch::factory()->create();
    $other = Branch::factory()->create();
    $vendedor = User::factory()->vendedor()->create(['branch_id' => $own->id]);

    // Even asking for another branch, the screen resolves to their own.
    $this->actingAs($vendedor)
        ->get("/stock?branch={$other->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('selectedBranchId', $own->id)
            ->where('canSwitchBranch', false));
});
```

- [ ] **Step 2: Run it to confirm it fails** — `php artisan test --filter=StockScreenTest` → FAIL (404).

- [ ] **Step 3: Create the controller** `app/Http/Controllers/InventoryController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\Perfume;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', InventoryItem::class);

        $actor = $request->user();
        $canSwitchBranch = in_array($actor->role, [Role::Superadmin, Role::Admin], true);

        // Admin/Super pick from all active branches; a Vendedor is confined to
        // their own, whatever the query string asks for.
        $branches = $canSwitchBranch
            ? Branch::active()->orderBy('name')->get(['id', 'name'])
            : Branch::active()->whereKey($actor->branch_id)->get(['id', 'name']);

        $requested = (int) $request->integer('branch');
        $selectedBranch = $canSwitchBranch
            ? ($branches->firstWhere('id', $requested) ?? $branches->first())
            : $branches->first();

        $search = trim((string) $request->string('search'));
        $items = collect();
        $stats = ['perfumes' => 0, 'total_oz' => '0.00', 'out_of_stock' => 0];

        if ($selectedBranch !== null) {
            $perfumes = Perfume::query()
                ->active()
                ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('uuid', 'like', "%{$search}%")))
                ->with(['inventoryItems' => fn ($q) => $q->where('branch_id', $selectedBranch->id)])
                ->orderBy('name')
                ->get();

            $items = $perfumes->map(fn (Perfume $perfume) => [
                'perfume_id' => $perfume->id,
                'uuid' => $perfume->uuid,
                'name' => $perfume->name,
                'quantity_oz' => number_format((float) ($perfume->inventoryItems->first()->quantity_oz ?? 0), 2, '.', ''),
            ]);

            $stats = [
                'perfumes' => $items->count(),
                'total_oz' => number_format($items->sum(fn ($i) => (float) $i['quantity_oz']), 2, '.', ''),
                'out_of_stock' => $items->filter(fn ($i) => (float) $i['quantity_oz'] <= 0)->count(),
            ];
        }

        return Inertia::render('Inventory/Index', [
            'branches' => $branches->values(),
            'selectedBranchId' => $selectedBranch?->id,
            'items' => $items->values(),
            'stats' => $stats,
            'filters' => ['search' => $search],
            'canSwitchBranch' => $canSwitchBranch,
            'canManagePerfumes' => $actor->can('create', Perfume::class),
            'restock' => $actor->can('restock', InventoryItem::class),
        ]);
    }
}
```

- [ ] **Step 4: Register the route** — in `routes/web.php` add `use App\Http\Controllers\InventoryController;` and (place above the `/stock/movimientos` route):

```php
Route::get('/stock', [InventoryController::class, 'index'])->name('inventory.index');
```

- [ ] **Step 5: Run tests** — `php artisan test --filter=StockScreenTest` → PASS.

- [ ] **Step 6: Create the restock dialog** `resources/js/Components/RestockDialog.jsx`:

```jsx
import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { formatOunces } from '@/lib/format';

export default function RestockDialog({ branchId, perfume, onClose }) {
    const form = useForm({ branch_id: branchId, perfume_id: perfume?.perfume_id, ounces: '' });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('inventory.restock'), {
            preserveScroll: true,
            onSuccess: () => onClose(),
        });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Reabastecer</DialogTitle>
                    <DialogDescription>
                        {perfume?.name} — stock actual {formatOunces(perfume?.quantity_oz)}.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-4" id="restock-form">
                    <div className="space-y-2">
                        <Label htmlFor="ounces">Onzas a sumar</Label>
                        <Input
                            id="ounces"
                            type="number"
                            step="0.01"
                            min="0.01"
                            inputMode="decimal"
                            value={form.data.ounces}
                            autoFocus
                            required
                            aria-invalid={Boolean(form.errors.ounces)}
                            onChange={(e) => form.setData('ounces', e.target.value)}
                        />
                        {form.errors.ounces && <p role="alert" className="text-sm text-danger">{form.errors.ounces}</p>}
                    </div>
                </form>

                <DialogFooter>
                    <Button variant="ghost" type="button" onClick={onClose} disabled={form.processing}>Cancelar</Button>
                    <Button type="submit" form="restock-form" disabled={form.processing}>
                        {form.processing && <Loader2 className="size-4 animate-spin" />}
                        Sumar onzas
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
```

- [ ] **Step 7: Create the new-perfume dialog** `resources/js/Components/NewPerfumeDialog.jsx`:

```jsx
import { router, useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';

export default function NewPerfumeDialog({ branchId, onClose }) {
    const form = useForm({ name: '', description: '', is_active: true });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('perfumes.store'), {
            // perfumes.store redirects to the catalog; bounce back to the stock
            // screen (same branch) so the new extract shows at 0 oz, ready to
            // restock.
            onSuccess: () => {
                onClose();
                router.get(route('inventory.index'), branchId ? { branch: branchId } : {}, { preserveScroll: true });
            },
        });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Nuevo perfume</DialogTitle>
                    <DialogDescription>Se agrega al catálogo con un código único.</DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-4" id="new-perfume-form">
                    <div className="space-y-2">
                        <Label htmlFor="np-name">Nombre</Label>
                        <Input id="np-name" value={form.data.name} autoFocus required aria-invalid={Boolean(form.errors.name)} onChange={(e) => form.setData('name', e.target.value)} />
                        {form.errors.name && <p role="alert" className="text-sm text-danger">{form.errors.name}</p>}
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="np-desc">Descripción</Label>
                        <Textarea id="np-desc" rows={3} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                    </div>
                </form>

                <DialogFooter>
                    <Button variant="ghost" type="button" onClick={onClose} disabled={form.processing}>Cancelar</Button>
                    <Button type="submit" form="new-perfume-form" disabled={form.processing}>
                        {form.processing && <Loader2 className="size-4 animate-spin" />}
                        Crear perfume
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
```

- [ ] **Step 8: Create the stock page** `resources/js/Pages/Inventory/Index.jsx`:

```jsx
import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Boxes, PackageX, Plus, SprayCan } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import StatCard from '@/Components/StatCard';
import ListSearch from '@/Components/ListSearch';
import RestockDialog from '@/Components/RestockDialog';
import NewPerfumeDialog from '@/Components/NewPerfumeDialog';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { formatOunces } from '@/lib/format';

export default function Index({ branches, selectedBranchId, items, stats, filters, canSwitchBranch, canManagePerfumes, restock }) {
    const [restocking, setRestocking] = useState(null);
    const [creating, setCreating] = useState(false);

    const changeBranch = (value) => router.get(route('inventory.index'), { branch: value }, { preserveState: false });

    return (
        <AppLayout title="Stock" breadcrumbs={[{ label: 'Inventario' }]}>
            <PageHeader
                title="Stock"
                description="Onzas de cada extracto en la sucursal."
                action={
                    <div className="flex flex-wrap items-center gap-3">
                        {canSwitchBranch && branches.length > 0 && (
                            <Select value={selectedBranchId ? String(selectedBranchId) : undefined} onValueChange={changeBranch}>
                                <SelectTrigger className="w-52" aria-label="Elegir sucursal"><SelectValue placeholder="Elegí una sucursal" /></SelectTrigger>
                                <SelectContent>
                                    {branches.map((b) => <SelectItem key={b.id} value={String(b.id)}>{b.name}</SelectItem>)}
                                </SelectContent>
                            </Select>
                        )}
                        {canManagePerfumes && (
                            <Button onClick={() => setCreating(true)}><Plus className="size-4" />Nuevo perfume</Button>
                        )}
                    </div>
                }
            />

            {selectedBranchId == null ? (
                <Card className="rounded-lg">
                    <EmptyState icon={Boxes} title="Sin sucursal" description="No tenés una sucursal asignada. Pedí a un administrador que te asigne una para ver y cargar stock." />
                </Card>
            ) : (
                <>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <StatCard label="Extractos" value={stats.perfumes} icon={SprayCan} tone="primary" />
                        <StatCard label="Total en onzas" value={formatOunces(stats.total_oz)} icon={Boxes} tone="info" />
                        <StatCard label="Sin stock" value={stats.out_of_stock} icon={PackageX} tone="warning" />
                    </div>

                    <Card className="rounded-lg">
                        <CardContent className="space-y-4 p-6 pb-0">
                            <ListSearch routeName="inventory.index" filters={{ search: filters.search, branch: selectedBranchId }} only={['items', 'stats', 'filters']} placeholder="Buscar por nombre o código" label="Buscar en el stock" />
                        </CardContent>

                        {items.length === 0 ? (
                            <EmptyState icon={SprayCan} title="No hay extractos" description="Creá un perfume para empezar a cargar onzas." />
                        ) : (
                            <div className="mt-4 overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Código</TableHead>
                                            <TableHead>Perfume</TableHead>
                                            <TableHead className="text-right">Onzas</TableHead>
                                            {restock && <TableHead className="w-32 text-right"><span className="sr-only">Reabastecer</span></TableHead>}
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {items.map((item) => (
                                            <TableRow key={item.perfume_id}>
                                                <TableCell><code className="rounded bg-muted px-1.5 py-0.5 text-xs text-muted-foreground">{item.uuid.slice(0, 8)}</code></TableCell>
                                                <TableCell className="font-medium">{item.name}</TableCell>
                                                <TableCell className="text-right tabular-nums">{formatOunces(item.quantity_oz)}</TableCell>
                                                {restock && (
                                                    <TableCell className="text-right">
                                                        <Button size="sm" variant="outline" onClick={() => setRestocking(item)}>
                                                            <Plus className="size-4" />Reabastecer
                                                        </Button>
                                                    </TableCell>
                                                )}
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        )}
                    </Card>
                </>
            )}

            {restocking && <RestockDialog branchId={selectedBranchId} perfume={restocking} onClose={() => setRestocking(null)} />}
            {creating && <NewPerfumeDialog branchId={selectedBranchId} onClose={() => setCreating(false)} />}
        </AppLayout>
    );
}
```

- [ ] **Step 9: Build** — `npm run build` → no errors. `php artisan test --filter=StockScreenTest` → PASS.

- [ ] **Step 10: Commit**

```bash
git add app/Http/Controllers/InventoryController.php routes/web.php resources/js/Pages/Inventory/Index.jsx resources/js/Components/RestockDialog.jsx resources/js/Components/NewPerfumeDialog.jsx tests/Feature/StockScreenTest.php
git commit -m "Add the Stock screen with restock and new-perfume dialogs"
```

---

## Task 14: Frontend — Movimientos (logs, solo Superadmin)

**Files:**
- Create: `resources/js/Pages/Inventory/Logs.jsx`

**Interfaces:**
- Consumes: `logs` paginator, `filters`, `branches`, `perfumes` (Task 8); `formatDate`, `Pagination`, `ui/select`, `ui/table`.

- [ ] **Step 1: Create the page** `resources/js/Pages/Inventory/Logs.jsx`:

```jsx
import { router } from '@inertiajs/react';
import { ArrowRight, ScrollText } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import Pagination from '@/Components/DataTable/Pagination';
import { Card, CardContent } from '@/Components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { formatDate } from '@/lib/format';

export default function Logs({ logs, filters, branches, perfumes }) {
    const navigate = (overrides) =>
        router.get(route('inventory-logs.index'), { ...filters, ...overrides, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['logs', 'filters'] });

    const val = (v) => (v ? String(v) : 'todos');

    return (
        <AppLayout title="Movimientos" breadcrumbs={[{ label: 'Inventario' }]}>
            <PageHeader title="Movimientos de stock" description="Cada reabastecimiento: quién, cuándo y cuánto. Solo lectura." />

            <Card className="rounded-lg">
                <CardContent className="flex flex-wrap items-center gap-3 p-6 pb-0">
                    <Select value={val(filters.branch)} onValueChange={(v) => navigate({ branch: v === 'todos' ? null : v })}>
                        <SelectTrigger className="w-52" aria-label="Filtrar por sucursal"><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="todos">Todas las sucursales</SelectItem>
                            {branches.map((b) => <SelectItem key={b.id} value={String(b.id)}>{b.name}</SelectItem>)}
                        </SelectContent>
                    </Select>
                    <Select value={val(filters.perfume)} onValueChange={(v) => navigate({ perfume: v === 'todos' ? null : v })}>
                        <SelectTrigger className="w-52" aria-label="Filtrar por perfume"><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="todos">Todos los perfumes</SelectItem>
                            {perfumes.map((p) => <SelectItem key={p.id} value={String(p.id)}>{p.name}</SelectItem>)}
                        </SelectContent>
                    </Select>
                </CardContent>

                {logs.data.length === 0 ? (
                    <EmptyState icon={ScrollText} title="Sin movimientos" description="Todavía no se registraron reabastecimientos con estos filtros." />
                ) : (
                    <>
                        <div className="mt-4 overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Fecha</TableHead>
                                        <TableHead>Usuario</TableHead>
                                        <TableHead>Sucursal</TableHead>
                                        <TableHead>Perfume</TableHead>
                                        <TableHead>Antes → Después</TableHead>
                                        <TableHead className="text-right">Δ</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {logs.data.map((log) => (
                                        <TableRow key={log.id}>
                                            <TableCell className="tabular-nums text-muted-foreground">{formatDate(log.created_at)}</TableCell>
                                            <TableCell>{log.user}</TableCell>
                                            <TableCell className="text-muted-foreground">{log.branch}</TableCell>
                                            <TableCell>
                                                <span className="font-medium">{log.perfume}</span>
                                                <code className="ml-2 rounded bg-muted px-1.5 py-0.5 text-xs text-muted-foreground">{log.uuid.slice(0, 8)}</code>
                                            </TableCell>
                                            <TableCell className="tabular-nums text-muted-foreground">
                                                <span className="inline-flex items-center gap-1">
                                                    {log.quantity_before}
                                                    <ArrowRight className="size-3" aria-hidden="true" />
                                                    {log.quantity_after}
                                                </span>
                                            </TableCell>
                                            <TableCell className="text-right font-medium tabular-nums text-success">+{log.delta}</TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                        <Pagination meta={logs} />
                    </>
                )}
            </Card>
        </AppLayout>
    );
}
```

- [ ] **Step 2: Build** — `npm run build` → no errors. `php artisan test --filter=InventoryLogTest` → PASS.

- [ ] **Step 3: Commit**

```bash
git add resources/js/Pages/Inventory/Logs.jsx
git commit -m "Add the movement log screen"
```

---

## Task 15: Frontend — Gastos (Index / Create / Edit)

**Files:**
- Create: `resources/js/Components/ExpenseForm.jsx`
- Create: `resources/js/Pages/Expenses/Index.jsx`, `resources/js/Pages/Expenses/Create.jsx`, `resources/js/Pages/Expenses/Edit.jsx`

**Interfaces:**
- Consumes: `expenses` paginator, `filters`, `branches`, `categories` (Task 9); `formatCurrency`, `formatDate`, `Badge`, `ui/select`, `ui/table`.

- [ ] **Step 1: Create the form** `resources/js/Components/ExpenseForm.jsx`:

```jsx
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';

function Field({ id, label, error, children }) {
    return (
        <div className="space-y-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {error && <p role="alert" className="text-sm text-danger">{error}</p>}
        </div>
    );
}

export default function ExpenseForm({ form, branches, categories, onSubmit, submitLabel, footer = null }) {
    const { data, setData, processing, errors } = form;

    return (
        <form onSubmit={onSubmit} className="space-y-6">
            <div className="grid gap-6 sm:grid-cols-2">
                <Field id="branch_id" label="Sucursal" error={errors.branch_id}>
                    <Select value={data.branch_id ? String(data.branch_id) : undefined} onValueChange={(v) => setData('branch_id', Number(v))}>
                        <SelectTrigger id="branch_id" aria-invalid={Boolean(errors.branch_id)}><SelectValue placeholder="Elegí una sucursal" /></SelectTrigger>
                        <SelectContent>{branches.map((b) => <SelectItem key={b.id} value={String(b.id)}>{b.name}</SelectItem>)}</SelectContent>
                    </Select>
                </Field>

                <Field id="category" label="Categoría" error={errors.category}>
                    <Select value={data.category} onValueChange={(v) => setData('category', v)}>
                        <SelectTrigger id="category" aria-invalid={Boolean(errors.category)}><SelectValue placeholder="Elegí una categoría" /></SelectTrigger>
                        <SelectContent>{categories.map((c) => <SelectItem key={c.value} value={c.value}>{c.label}</SelectItem>)}</SelectContent>
                    </Select>
                </Field>

                <div className="sm:col-span-2">
                    <Field id="concept" label="Concepto" error={errors.concept}>
                        <Input id="concept" value={data.concept} required aria-invalid={Boolean(errors.concept)} onChange={(e) => setData('concept', e.target.value)} />
                    </Field>
                </div>

                <Field id="amount" label="Monto (ARS)" error={errors.amount}>
                    <Input id="amount" type="number" step="0.01" min="0.01" inputMode="decimal" value={data.amount} required aria-invalid={Boolean(errors.amount)} onChange={(e) => setData('amount', e.target.value)} />
                </Field>

                <Field id="spent_at" label="Fecha" error={errors.spent_at}>
                    <Input id="spent_at" type="date" value={data.spent_at} required aria-invalid={Boolean(errors.spent_at)} onChange={(e) => setData('spent_at', e.target.value)} />
                </Field>

                <Field id="quantity" label="Cantidad (opcional)" error={errors.quantity}>
                    <Input id="quantity" type="number" step="0.01" min="0.01" inputMode="decimal" value={data.quantity} onChange={(e) => setData('quantity', e.target.value)} />
                </Field>

                <Field id="unit" label="Unidad (opcional)" error={errors.unit}>
                    <Input id="unit" value={data.unit} placeholder="L, ml, unidades…" onChange={(e) => setData('unit', e.target.value)} />
                </Field>
            </div>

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

- [ ] **Step 2: Create the list** `resources/js/Pages/Expenses/Index.jsx`:

```jsx
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { MoreHorizontal, Pencil, Plus, Trash2, Wallet } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import ConfirmDialog from '@/Components/ConfirmDialog';
import ListSearch from '@/Components/ListSearch';
import Pagination from '@/Components/DataTable/Pagination';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/Components/ui/dropdown-menu';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { formatCurrency, formatDate } from '@/lib/format';

const TONE_CLASS = {
    primary: 'bg-primary-soft text-primary',
    secondary: 'bg-secondary-soft text-secondary',
    info: 'bg-info-soft text-info',
    warning: 'bg-warning-soft text-warning',
};

export default function Index({ expenses, filters, branches, categories }) {
    const [confirming, setConfirming] = useState(null);

    const navigate = (overrides) =>
        router.get(route('expenses.index'), { ...filters, ...overrides, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['expenses', 'filters'] });

    const del = () => {
        router.delete(route('expenses.destroy', confirming.id), { preserveScroll: true });
        setConfirming(null);
    };

    return (
        <AppLayout title="Gastos" breadcrumbs={[{ label: 'Finanzas' }]}>
            <PageHeader
                title="Gastos"
                description="Alcohol, feromonas, insumos y otros gastos por sucursal."
                action={<Button asChild><Link href={route('expenses.create')}><Plus className="size-4" />Nuevo gasto</Link></Button>}
            />

            <Card className="rounded-lg">
                <CardContent className="flex flex-wrap items-center gap-3 p-6 pb-0">
                    <ListSearch routeName="expenses.index" filters={filters} only={['expenses', 'filters']} placeholder="Buscar por concepto" label="Buscar gastos" />
                    <Select value={filters.branch ? String(filters.branch) : 'todos'} onValueChange={(v) => navigate({ branch: v === 'todos' ? null : v })}>
                        <SelectTrigger className="w-48" aria-label="Filtrar por sucursal"><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="todos">Todas las sucursales</SelectItem>
                            {branches.map((b) => <SelectItem key={b.id} value={String(b.id)}>{b.name}</SelectItem>)}
                        </SelectContent>
                    </Select>
                    <Select value={filters.category || 'todos'} onValueChange={(v) => navigate({ category: v === 'todos' ? '' : v })}>
                        <SelectTrigger className="w-44" aria-label="Filtrar por categoría"><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="todos">Todas las categorías</SelectItem>
                            {categories.map((c) => <SelectItem key={c.value} value={c.value}>{c.label}</SelectItem>)}
                        </SelectContent>
                    </Select>
                </CardContent>

                {expenses.data.length === 0 ? (
                    <EmptyState icon={Wallet} title="No hay gastos que coincidan" description="Probá con otros filtros o registrá uno nuevo." />
                ) : (
                    <>
                        <div className="mt-4 overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Fecha</TableHead>
                                        <TableHead>Concepto</TableHead>
                                        <TableHead>Categoría</TableHead>
                                        <TableHead>Sucursal</TableHead>
                                        <TableHead className="text-right">Monto</TableHead>
                                        <TableHead className="w-12"><span className="sr-only">Acciones</span></TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {expenses.data.map((expense) => (
                                        <TableRow key={expense.id}>
                                            <TableCell className="tabular-nums text-muted-foreground">{formatDate(expense.spent_at)}</TableCell>
                                            <TableCell>
                                                <p className="font-medium">{expense.concept}</p>
                                                {expense.quantity && <p className="text-xs text-muted-foreground">{expense.quantity} {expense.unit}</p>}
                                            </TableCell>
                                            <TableCell>
                                                <Badge variant="outline" className={TONE_CLASS[expense.category_tone] ?? TONE_CLASS.primary}>{expense.category_label}</Badge>
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">{expense.branch}</TableCell>
                                            <TableCell className="text-right font-medium tabular-nums">{formatCurrency(expense.amount)}</TableCell>
                                            <TableCell>
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger asChild>
                                                        <Button variant="ghost" size="icon" aria-label={`Acciones para ${expense.concept}`}><MoreHorizontal className="size-4" /></Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end" className="w-48">
                                                        <DropdownMenuItem asChild>
                                                            <Link href={route('expenses.edit', expense.id)}><Pencil className="size-4" />Editar</Link>
                                                        </DropdownMenuItem>
                                                        <DropdownMenuSeparator />
                                                        <DropdownMenuItem className="text-danger focus:text-danger" onSelect={() => setConfirming(expense)}>
                                                            <Trash2 className="size-4" />Eliminar
                                                        </DropdownMenuItem>
                                                    </DropdownMenuContent>
                                                </DropdownMenu>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                        <Pagination meta={expenses} />
                    </>
                )}
            </Card>

            {confirming && (
                <ConfirmDialog
                    open
                    onOpenChange={() => setConfirming(null)}
                    title="¿Eliminar gasto?"
                    description={`Se borra "${confirming.concept}" del registro.`}
                    confirmLabel="Eliminar"
                    variant="danger"
                    onConfirm={del}
                />
            )}
        </AppLayout>
    );
}
```

- [ ] **Step 3: Create** `resources/js/Pages/Expenses/Create.jsx`:

```jsx
import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import ExpenseForm from '@/Components/ExpenseForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Create({ branches, categories }) {
    const today = new Date().toISOString().slice(0, 10);
    const form = useForm({ branch_id: branches[0]?.id ?? '', category: categories[0]?.value ?? '', concept: '', amount: '', quantity: '', unit: '', spent_at: today });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('expenses.store'));
    };

    return (
        <AppLayout title="Nuevo gasto" breadcrumbs={[{ label: 'Finanzas' }, { label: 'Gastos', href: route('expenses.index') }]}>
            <PageHeader title="Nuevo gasto" description="Registrá un gasto o insumo de la sucursal." />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <ExpenseForm form={form} branches={branches} categories={categories} onSubmit={submit} submitLabel="Registrar gasto" footer={<Button asChild variant="ghost"><Link href={route('expenses.index')}>Cancelar</Link></Button>} />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
```

- [ ] **Step 4: Create** `resources/js/Pages/Expenses/Edit.jsx`:

```jsx
import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import ExpenseForm from '@/Components/ExpenseForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Edit({ expense, branches, categories }) {
    const form = useForm({
        branch_id: expense.branch_id,
        category: expense.category,
        concept: expense.concept,
        amount: expense.amount,
        quantity: expense.quantity ?? '',
        unit: expense.unit ?? '',
        spent_at: expense.spent_at,
    });

    const submit = (e) => {
        e.preventDefault();
        form.patch(route('expenses.update', expense.id));
    };

    return (
        <AppLayout title="Editar gasto" breadcrumbs={[{ label: 'Finanzas' }, { label: 'Gastos', href: route('expenses.index') }]}>
            <PageHeader title="Editar gasto" description={expense.concept} />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <ExpenseForm form={form} branches={branches} categories={categories} onSubmit={submit} submitLabel="Guardar cambios" footer={<Button asChild variant="ghost"><Link href={route('expenses.index')}>Cancelar</Link></Button>} />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
```

- [ ] **Step 5: Build** — `npm run build` → no errors. `php artisan test --filter=ExpenseManagementTest` → PASS.

- [ ] **Step 6: Commit**

```bash
git add resources/js/Components/ExpenseForm.jsx resources/js/Pages/Expenses/
git commit -m "Add the expenses screens"
```

---

## Task 16: Frontend — selector de sucursal en el formulario de usuario

**Files:**
- Modify: `resources/js/Components/UserForm.jsx` (add a branch select)
- Modify: `resources/js/Pages/Users/Create.jsx`, `resources/js/Pages/Users/Edit.jsx` (pass `branchOptions`, seed `branch_id`)

> Backend already accepts and persists `branch_id` and passes `branchOptions` (Task 3). This task only wires the UI.

**Interfaces:**
- Consumes: `branchOptions` (`array<{value:int,label:string}>`) from `UserController@create/edit` (Task 3); `ui/select`.

- [ ] **Step 1: Add the branch field to `resources/js/Components/UserForm.jsx`** — add `branchOptions = []` to the destructured props, and insert this `<Field>` inside the `grid` (e.g. after the role field). A `"none"` sentinel represents "no branch", mapped to `null` on change:

```jsx
<Field id="branch_id" label="Sucursal" hint="Opcional. Define la sucursal por defecto del usuario.">
    <Select
        value={data.branch_id ? String(data.branch_id) : 'none'}
        onValueChange={(value) => setData('branch_id', value === 'none' ? null : Number(value))}
    >
        <SelectTrigger id="branch_id">
            <SelectValue placeholder="Sin sucursal" />
        </SelectTrigger>
        <SelectContent>
            <SelectItem value="none">Sin sucursal</SelectItem>
            {branchOptions.map((option) => (
                <SelectItem key={option.value} value={String(option.value)}>{option.label}</SelectItem>
            ))}
        </SelectContent>
    </Select>
</Field>
```

(The `Select`, `SelectContent`, `SelectItem`, `SelectTrigger`, `SelectValue` imports already exist in `UserForm.jsx`. The `Field` component already supports a `hint`.)

- [ ] **Step 2: Update `resources/js/Pages/Users/Create.jsx`** — accept `branchOptions`, add `branch_id: null` to the `useForm` initial data, and pass `branchOptions` to `<UserForm>`:

```jsx
export default function Create({ roleOptions, branchOptions }) {
    const form = useForm({
        name: '',
        email: '',
        role: roleOptions.at(-1)?.value ?? '',
        branch_id: null,
        password: '',
        password_confirmation: '',
        is_active: true,
    });
```

And on the `<UserForm ... />` element add the prop: `branchOptions={branchOptions}`.

- [ ] **Step 3: Update `resources/js/Pages/Users/Edit.jsx`** — accept `branchOptions`, seed `branch_id` from the user, and pass the prop. Read the file first; add `branch_id: user.branch_id ?? null` to the `useForm` initial data, add `branchOptions` to the destructured page props, and add `branchOptions={branchOptions}` to `<UserForm>`.

- [ ] **Step 4: Build** — `npm run build` → no errors. `php artisan test --filter=UserBranchTest` → PASS.

- [ ] **Step 5: Commit**

```bash
git add resources/js/Components/UserForm.jsx resources/js/Pages/Users/Create.jsx resources/js/Pages/Users/Edit.jsx
git commit -m "Add a branch selector to the user form"
```

---

## Task 17: Seeders de demo y suite completa

**Files:**
- Create: `database/seeders/DemoSeeder.php`
- Modify: `database/seeders/DatabaseSeeder.php`
- Test: `tests/Feature/DemoSeederTest.php`

**Interfaces:**
- Consumes: `Branch`, `Perfume`, `InventoryItem`, `User` factories/models; the test users `admin@aroma.test` / `vendedor@aroma.test` seeded by `UserSeeder` in the local environment.

- [ ] **Step 1: Write the failing test** — create `tests/Feature/DemoSeederTest.php`:

```php
<?php

use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\Perfume;
use Database\Seeders\DemoSeeder;

it('seeds branches, perfumes and stock', function () {
    $this->seed(DemoSeeder::class);

    expect(Branch::count())->toBeGreaterThanOrEqual(3)
        ->and(Perfume::count())->toBeGreaterThanOrEqual(5)
        ->and(InventoryItem::count())->toBeGreaterThan(0);
});
```

- [ ] **Step 2: Run it to confirm it fails** — `php artisan test --filter=DemoSeederTest` → FAIL (`Class "Database\Seeders\DemoSeeder" not found`).

- [ ] **Step 3: Create the seeder** `database/seeders/DemoSeeder.php`:

```php
<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\Perfume;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $branches = collect(['Centro', 'Norte', 'Shopping'])
            ->map(fn (string $name) => Branch::factory()->create(['name' => "Sucursal {$name}"]));

        // Give the local sample accounts a home branch so restock flows work.
        User::where('email', 'admin@aroma.test')->update(['branch_id' => $branches->first()->id]);
        User::where('email', 'vendedor@aroma.test')->update(['branch_id' => $branches->first()->id]);

        $perfumes = collect([
            'Vainilla Noir', 'Ámbar Real', 'Sándalo Místico',
            'Cítrico Fresh', 'Oud Intenso', 'Rosa Absoluta',
        ])->map(fn (string $name) => Perfume::factory()->create(['name' => $name]));

        // Stock the first branch with a few extracts so the Stock screen and
        // movement log have something to show out of the box.
        foreach ($perfumes->take(4) as $perfume) {
            InventoryItem::factory()->create([
                'branch_id' => $branches->first()->id,
                'perfume_id' => $perfume->id,
                'quantity_oz' => fake()->randomFloat(2, 5, 60),
            ]);
        }
    }
}
```

- [ ] **Step 4: Wire it into `database/seeders/DatabaseSeeder.php`** — run it only in the local environment, after `UserSeeder`:

```php
<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(UserSeeder::class);

        if (app()->environment('local')) {
            $this->call(DemoSeeder::class);
        }
    }
}
```

- [ ] **Step 5: Run the seeder test** — `php artisan test --filter=DemoSeederTest` → PASS.

- [ ] **Step 6: Run the FULL suite** — `php artisan test` → all green (Phase 1 + Phase 2).

- [ ] **Step 7: Full build** — `npm run build` → no errors.

- [ ] **Step 8: Commit**

```bash
git add database/seeders/DemoSeeder.php database/seeders/DatabaseSeeder.php tests/Feature/DemoSeederTest.php
git commit -m "Seed demo branches, perfumes and stock for local development"
```

---

## Cierre

Al terminar la Task 17, la Fase 2 queda completa: sucursales, catálogo de perfumes con UUID, stock por sucursal con reabastecimiento y log inmutable, movimientos solo-Superadmin, y gastos por sucursal — todo con su suite Pest en verde y el frontend construido. La rama `feat/branches-catalog-inventory` está lista para PR.

**Verificación final sugerida antes del PR:**
- `php artisan test` → todo verde.
- `npm run build` → sin errores.
- Repaso manual con `php artisan migrate:fresh --seed` (entorno local) y recorrido por `/sucursales`, `/perfumes`, `/stock`, `/stock/movimientos`, `/gastos` con cada rol (Superadmin, Admin, Vendedor) confirmando la matriz de acceso.
