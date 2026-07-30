<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductInventoryLog;
use App\Models\User;
use App\Support\BusinessDay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

class ProductInventoryLogController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', ProductInventoryLog::class);

        // Sin $request->validate(): redirige y pierde los demas filtros en
        // cualquier GET de Inertia. Mismo criterio que las otras bitacoras.
        $validator = Validator::make($request->query(), [
            'branch' => ['nullable', 'integer'],
            'product' => ['nullable', 'integer'],
            'user' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], [
            'to.after_or_equal' => 'La fecha "Hasta" no puede ser anterior a "Desde".',
            'from.date_format' => 'Ingresa una fecha válida en "Desde".',
            'to.date_format' => 'Ingresa una fecha válida en "Hasta".',
        ]);

        $fieldErrors = $validator->errors();

        $valid = fn (string $key): ?string => $fieldErrors->has($key) ? null : $request->query($key);

        $branchId = (int) ($valid('branch') ?? 0);
        $productId = (int) ($valid('product') ?? 0);
        $userId = (int) ($valid('user') ?? 0);
        [$from, $to] = BusinessDay::range($valid('from'), $valid('to'));

        $logs = ProductInventoryLog::query()
            ->with(['user:id,name', 'item.branch:id,name', 'item.product:id,name'])
            ->when($branchId > 0, fn ($q) => $q->whereHas('item', fn ($i) => $i->where('branch_id', $branchId)))
            ->when($productId > 0, fn ($q) => $q->whereHas('item', fn ($i) => $i->where('product_id', $productId)))
            ->when($userId > 0, fn ($q) => $q->where('product_inventory_logs.user_id', $userId))
            ->when($from !== null, fn ($q) => $q->where('product_inventory_logs.created_at', '>=', $from))
            ->when($to !== null, fn ($q) => $q->where('product_inventory_logs.created_at', '<=', $to))
            ->latest('product_inventory_logs.created_at')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (ProductInventoryLog $log) => [
                'id' => $log->id,
                'user' => $log->user?->name ?? 'Usuario eliminado',
                'branch' => $log->item->branch?->name ?? 'Sucursal eliminada',
                'product' => $log->item->product?->name ?? 'Producto eliminado',
                'quantity_before' => (int) $log->quantity_before,
                'quantity_after' => (int) $log->quantity_after,
                'note' => $log->note,
                'created_at' => $log->created_at->toIso8601String(),
            ]);

        return Inertia::render('ProductInventory/Logs', [
            'logs' => $logs,
            'filters' => [
                'branch' => $branchId ?: null,
                'product' => $productId ?: null,
                'user' => $userId ?: null,
                'from' => $request->query('from') ?: null,
                'to' => $request->query('to') ?: null,
            ],
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'products' => Product::orderBy('name')->get(['id', 'name']),
            'users' => User::query()->active()->orderBy('name')->get(['id', 'name']),
            'today' => BusinessDay::today(),
            'filterErrors' => Inertia::always(
                collect($fieldErrors->messages())->map(fn (array $messages) => $messages[0])->all()
            ),
        ]);
    }
}
