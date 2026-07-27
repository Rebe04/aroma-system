<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Supply;
use App\Models\SupplyInventoryLog;
use App\Models\User;
use App\Support\BusinessDay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

class SupplyInventoryLogController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', SupplyInventoryLog::class);

        // Ver la nota de permisos/validacion de Task 11: sin $request->validate(),
        // que redirige y pierde los demas filtros en cualquier GET de Inertia.
        $validator = Validator::make($request->query(), [
            'branch' => ['nullable', 'integer'],
            'supply' => ['nullable', 'integer'],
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
        $supplyId = (int) ($valid('supply') ?? 0);
        $userId = (int) ($valid('user') ?? 0);
        [$from, $to] = BusinessDay::range($valid('from'), $valid('to'));

        $logs = SupplyInventoryLog::query()
            ->with(['user:id,name', 'item.branch:id,name', 'item.supply:id,name'])
            ->when($branchId > 0, fn ($q) => $q->whereHas('item', fn ($i) => $i->where('branch_id', $branchId)))
            ->when($supplyId > 0, fn ($q) => $q->whereHas('item', fn ($i) => $i->where('supply_id', $supplyId)))
            ->when($userId > 0, fn ($q) => $q->where('supply_inventory_logs.user_id', $userId))
            ->when($from !== null, fn ($q) => $q->where('supply_inventory_logs.created_at', '>=', $from))
            ->when($to !== null, fn ($q) => $q->where('supply_inventory_logs.created_at', '<=', $to))
            ->latest('supply_inventory_logs.created_at')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (SupplyInventoryLog $log) => [
                'id' => $log->id,
                'user' => $log->user?->name ?? 'Usuario eliminado',
                'branch' => $log->item->branch?->name ?? 'Sucursal eliminada',
                'supply' => $log->item->supply?->name ?? 'Insumo eliminado',
                'quantity_before' => (float) $log->quantity_before,
                'quantity_after' => (float) $log->quantity_after,
                'note' => $log->note,
                'created_at' => $log->created_at->toIso8601String(),
            ]);

        return Inertia::render('SupplyInventory/Logs', [
            'logs' => $logs,
            'filters' => [
                'branch' => $branchId ?: null,
                'supply' => $supplyId ?: null,
                'user' => $userId ?: null,
                'from' => $request->query('from') ?: null,
                'to' => $request->query('to') ?: null,
            ],
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'supplies' => Supply::orderBy('name')->get(['id', 'name']),
            'users' => User::query()->active()->orderBy('name')->get(['id', 'name']),
            'today' => BusinessDay::today(),
            'filterErrors' => Inertia::always(
                collect($fieldErrors->messages())->map(fn (array $messages) => $messages[0])->all()
            ),
        ]);
    }
}
