<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\InventoryLog;
use App\Models\Perfume;
use App\Models\User;
use App\Support\BusinessDay;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InventoryLogController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', InventoryLog::class);

        // Se valida en vez de leerse con integer()/string() por el rango
        // invertido: sin esto, "desde el 28 hasta el 27" devuelve una lista
        // vacia sin decir por que.
        $filters = $request->validate([
            'branch' => ['nullable', 'integer'],
            'perfume' => ['nullable', 'integer'],
            'user' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], [
            'to.after_or_equal' => 'La fecha "Hasta" no puede ser anterior a "Desde".',
            'from.date_format' => 'Ingresa una fecha válida en "Desde".',
            'to.date_format' => 'Ingresa una fecha válida en "Hasta".',
        ]);

        $branchId = (int) ($filters['branch'] ?? 0);
        $perfumeId = (int) ($filters['perfume'] ?? 0);
        $userId = (int) ($filters['user'] ?? 0);
        [$from, $to] = BusinessDay::range($filters['from'] ?? null, $filters['to'] ?? null);

        $logs = InventoryLog::query()
            ->with([
                'user:id,name',
                'inventoryItem.branch:id,name',
                'inventoryItem.perfume:id,name,uuid',
            ])
            ->when($branchId > 0, fn ($q) => $q->whereHas('inventoryItem', fn ($i) => $i->where('branch_id', $branchId)))
            ->when($perfumeId > 0, fn ($q) => $q->whereHas('inventoryItem', fn ($i) => $i->where('perfume_id', $perfumeId)))
            ->when($userId > 0, fn ($q) => $q->where('user_id', $userId))
            ->when($from !== null, fn ($q) => $q->where('inventory_logs.created_at', '>=', $from))
            ->when($to !== null, fn ($q) => $q->where('inventory_logs.created_at', '<=', $to))
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (InventoryLog $log) => [
                'id' => $log->id,
                'user' => $log->user?->name ?? 'Usuario eliminado',
                'branch' => $log->inventoryItem->branch?->name ?? 'Sucursal eliminada',
                'perfume' => $log->inventoryItem->perfume?->name ?? 'Perfume eliminado',
                'uuid' => $log->inventoryItem->perfume?->uuid,
                'quantity_before' => $log->quantity_before,
                'quantity_after' => $log->quantity_after,
                'delta' => number_format((float) $log->quantity_after - (float) $log->quantity_before, 2, '.', ''),
                'created_at' => $log->created_at->toIso8601String(),
            ]);

        return Inertia::render('Inventory/Logs', [
            'logs' => $logs,
            'filters' => [
                'branch' => $branchId ?: null,
                'perfume' => $perfumeId ?: null,
                'user' => $userId ?: null,
                'from' => $filters['from'] ?? null,
                'to' => $filters['to'] ?? null,
            ],
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'perfumes' => Perfume::orderBy('name')->get(['id', 'name']),
            // Todos los usuarios activos, no solo los que movieron algo: una
            // lista que cambia con los datos hace imposible distinguir "este
            // usuario no movio nada" de "este usuario no existe".
            'users' => User::query()->active()->orderBy('name')->get(['id', 'name']),
            'today' => BusinessDay::today(),
        ]);
    }
}
