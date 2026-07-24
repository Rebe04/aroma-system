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

        $branchId = $request->integer('branch');
        $perfumeId = $request->integer('perfume');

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
            'filters' => ['branch' => $branchId ?: null, 'perfume' => $perfumeId ?: null],
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'perfumes' => Perfume::orderBy('name')->get(['id', 'name']),
        ]);
    }
}
