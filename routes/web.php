<?php

use App\Http\Controllers\BranchController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CompensationProfileController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\InventoryAdjustmentController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\InventoryLogController;
use App\Http\Controllers\InventoryRestockController;
use App\Http\Controllers\PaymentMethodController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\PayrollExportController;
use App\Http\Controllers\PayrollPaymentController;
use App\Http\Controllers\PayrollPaymentVoidController;
use App\Http\Controllers\PayStubController;
use App\Http\Controllers\PerfumeController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductInventoryAdjustmentController;
use App\Http\Controllers\ProductInventoryController;
use App\Http\Controllers\ProductInventoryLogController;
use App\Http\Controllers\ProductRestockController;
use App\Http\Controllers\ProductTypeController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\SupplyController;
use App\Http\Controllers\SupplyInventoryAdjustmentController;
use App\Http\Controllers\SupplyInventoryController;
use App\Http\Controllers\SupplyInventoryLogController;
use App\Http\Controllers\SupplyRestockController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserPasswordController;
use App\Http\Controllers\UserRestoreController;
use App\Http\Controllers\UserStatusController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return Auth::check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/perfil', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/perfil', [ProfileController::class, 'update'])->name('profile.update');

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

    Route::resource('sucursales', BranchController::class)
        ->parameters(['sucursales' => 'branch'])
        ->names('branches')
        ->except(['show']);

    Route::resource('perfumes', PerfumeController::class)
        ->parameters(['perfumes' => 'perfume'])
        ->names('perfumes')
        ->except(['show']);

    Route::resource('categorias', CategoryController::class)
        ->parameters(['categorias' => 'category'])
        ->names('categories')
        ->except(['show']);

    Route::resource('productos', ProductController::class)
        ->parameters(['productos' => 'product'])
        ->names('products')
        ->except(['show']);

    Route::resource('tipos-de-producto', ProductTypeController::class)
        ->parameters(['tipos-de-producto' => 'productType'])
        ->names('product-types')
        ->except(['show']);

    Route::resource('medios-de-pago', PaymentMethodController::class)
        ->parameters(['medios-de-pago' => 'paymentMethod'])
        ->names('payment-methods')
        ->except(['show']);

    Route::resource('insumos', SupplyController::class)
        ->parameters(['insumos' => 'supply'])
        ->names('supplies')
        ->except(['show']);

    Route::get('/stock', [InventoryController::class, 'index'])->name('inventory.index');
    Route::post('/stock/reabastecer', [InventoryRestockController::class, 'store'])->name('inventory.restock');
    Route::post('/stock/ajustar', [InventoryAdjustmentController::class, 'store'])->name('inventory.adjust');
    Route::get('/stock/movimientos', [InventoryLogController::class, 'index'])->name('inventory-logs.index');
    Route::get('/stock/insumos', [SupplyInventoryController::class, 'index'])->name('supply-inventory.index');
    Route::post('/stock/insumos/reabastecer', [SupplyRestockController::class, 'store'])->name('supply-inventory.restock');
    Route::post('/stock/insumos/ajustar', [SupplyInventoryAdjustmentController::class, 'store'])->name('supply-inventory.adjust');
    Route::get('/stock/insumos/movimientos', [SupplyInventoryLogController::class, 'index'])->name('supply-inventory-logs.index');
    Route::get('/stock/productos', [ProductInventoryController::class, 'index'])->name('product-inventory.index');
    Route::post('/stock/productos/reabastecer', [ProductRestockController::class, 'store'])->name('product-inventory.restock');
    Route::post('/stock/productos/ajustar', [ProductInventoryAdjustmentController::class, 'store'])->name('product-inventory.adjust');
    Route::get('/stock/productos/movimientos', [ProductInventoryLogController::class, 'index'])->name('product-inventory-logs.index');

    Route::resource('gastos', ExpenseController::class)
        ->parameters(['gastos' => 'expense'])
        ->names('expenses')
        ->except(['show']);

    Route::get('/nomina', [PayrollController::class, 'index'])->name('payroll.index');

    Route::get('/nomina/{user}/configuracion', [CompensationProfileController::class, 'edit'])->name('compensation.edit');
    // PUT y no PATCH como el resto del proyecto: reemplaza el perfil junto
    // con toda su lista de topes, no fusiona campos sueltos.
    Route::put('/nomina/{user}/configuracion', [CompensationProfileController::class, 'update'])->name('compensation.update');

    Route::post('/nomina/{user}/pagar', [PayrollPaymentController::class, 'store'])->name('payroll-payments.store');
    Route::get('/pagos', [PayrollPaymentController::class, 'index'])->name('payroll-payments.index');
    Route::get('/pagos/exportar', [PayrollExportController::class, 'show'])->name('payroll-payments.export');
    Route::get('/pagos/{payrollPayment}/desprendible', [PayStubController::class, 'show'])->name('payroll-payments.stub');
    Route::patch('/pagos/{payrollPayment}/anular', [PayrollPaymentVoidController::class, 'update'])->name('payroll-payments.void');

    Route::get('/ajustes', [SettingController::class, 'edit'])->name('settings.edit');
    Route::patch('/ajustes', [SettingController::class, 'update'])->name('settings.update');

    Route::get('/turnos', [ShiftController::class, 'index'])->name('shifts.index');
    Route::post('/turnos/abrir', [ShiftController::class, 'open'])->name('shifts.open');
    Route::get('/turnos/{shift}', [ShiftController::class, 'show'])->name('shifts.show');
    Route::patch('/turnos/{shift}/cerrar', [ShiftController::class, 'close'])->name('shifts.close');

    Route::get('/ventas', [PosController::class, 'index'])->name('pos.index');
    Route::post('/ventas', [SaleController::class, 'store'])->name('sales.store');
});

require __DIR__.'/auth.php';
