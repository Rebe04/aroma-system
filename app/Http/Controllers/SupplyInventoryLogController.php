<?php

namespace App\Http\Controllers;

use App\Models\SupplyInventoryLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SupplyInventoryLogController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', SupplyInventoryLog::class);

        $logs = SupplyInventoryLog::query()
            ->with(['user:id,name', 'item.branch:id,name', 'item.supply:id,name'])
            ->latest()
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
        ]);
    }
}
