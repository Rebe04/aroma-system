<?php

namespace App\Http\Controllers;

use App\Actions\CloseShift;
use App\Actions\OpenShift;
use App\Enums\Role;
use App\Http\Requests\CloseShiftRequest;
use App\Http\Requests\OpenShiftRequest;
use App\Models\Branch;
use App\Models\Shift;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ShiftController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Shift::class);

        $user = $request->user();
        $isManager = in_array($user->role, [Role::Superadmin, Role::Admin], true);
        $branchId = $request->integer('branch');

        $shifts = Shift::query()
            ->with(['user:id,name', 'branch:id,name'])
            ->when(! $isManager, fn (Builder $q) => $q->where('user_id', $user->id))
            ->when($isManager && $branchId > 0, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->latest('opened_at')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Shift $s) => [
                'id' => $s->id,
                'uuid' => $s->uuid,
                'user' => $s->user?->name ?? '—',
                'branch' => $s->branch?->name ?? 'Sucursal eliminada',
                'opened_at' => $s->opened_at->toIso8601String(),
                'closed_at' => $s->closed_at?->toIso8601String(),
                'is_open' => $s->isOpen(),
                'sales_count' => $s->sales_count,
                'sales_total' => $s->sales_total,
                'counted_amount' => $s->counted_amount,
                'difference' => $s->difference,
            ]);

        return Inertia::render('Shifts/Index', [
            'shifts' => $shifts,
            'filters' => ['branch' => $branchId ?: null],
            'branches' => $isManager ? Branch::active()->orderBy('name')->get(['id', 'name']) : [],
            'canFilterBranch' => $isManager,
        ]);
    }

    public function show(Request $request, Shift $shift): Response
    {
        $this->authorize('view', $shift);

        $shift->load(['user:id,name', 'branch:id,name', 'sales' => fn ($q) => $q->latest('id'), 'sales.items.perfume:id,name', 'sales.items.container:id,name', 'sales.productItems.product:id,name', 'sales.payments.paymentMethod:id,name']);

        // For open shifts, compute live sales figures from the relationship.
        // For closed shifts, use the persisted arqueo values.
        if ($shift->isOpen()) {
            $salesCount = $shift->sales()->count();
            $salesTotal = (float) $shift->sales()->sum('total');
        } else {
            $salesCount = $shift->sales_count;
            $salesTotal = (float) $shift->sales_total;
        }

        return Inertia::render('Shifts/Show', [
            'shift' => [
                'id' => $shift->id,
                'uuid' => $shift->uuid,
                'user' => $shift->user?->name ?? '—',
                'branch' => $shift->branch?->name ?? 'Sucursal eliminada',
                'opened_at' => $shift->opened_at->toIso8601String(),
                'closed_at' => $shift->closed_at?->toIso8601String(),
                'is_open' => $shift->isOpen(),
                'can_close' => $shift->isOpen() && $request->user()->can('close', $shift),
                'opening_float' => (float) $shift->opening_float,
                'sales_count' => $salesCount,
                'sales_total' => $salesTotal,
                'cash_total' => $shift->cash_total === null ? null : (float) $shift->cash_total,
                'breakdown' => $shift->paymentBreakdown(),
                'counted_amount' => $shift->counted_amount === null ? null : (float) $shift->counted_amount,
                'difference' => $shift->difference === null ? null : (float) $shift->difference,
                'note' => $shift->note,
                'sales' => $shift->sales->map(fn ($sale) => [
                    'id' => $sale->id,
                    'uuid' => $sale->uuid,
                    'total' => (float) $sale->total,
                    'surcharge_total' => (float) $sale->surcharge_total,
                    'payments' => $sale->payments->map(fn ($p): array => [
                        'method' => $p->paymentMethod?->name ?? 'Medio eliminado',
                        'amount' => (float) $p->amount,
                        'surcharge_amount' => (float) $p->surcharge_amount,
                        'reference' => $p->reference,
                    ]),
                    'created_at' => $sale->created_at->toIso8601String(),
                    'items' => $sale->items->map(fn ($i) => [
                        'perfume' => $i->perfume?->name ?? '—',
                        'container' => $i->container?->name ?? '—',
                        'ounces' => (float) $i->ounces,
                        'pheromone_drops' => $i->pheromone_drops,
                        'line_total' => (float) $i->line_total,
                    ]),
                    'product_items' => $sale->productItems->map(fn ($i) => [
                        'product' => $i->product?->name ?? 'Producto eliminado',
                        'quantity' => $i->quantity,
                        'unit_price' => (float) $i->unit_price,
                        'line_total' => (float) $i->line_total,
                    ]),
                ]),
            ],
        ]);
    }

    public function open(OpenShiftRequest $request, OpenShift $opener): RedirectResponse
    {
        $opener->handle($request->user(), (float) $request->validated('opening_float'));

        return to_route('pos.index')->with('success', 'Turno abierto.');
    }

    public function close(CloseShiftRequest $request, Shift $shift, CloseShift $closer): RedirectResponse
    {
        $this->authorize('close', $shift);

        $closer->handle($request->user(), $shift, (float) $request->validated('counted_amount'), $request->validated('note'));

        return to_route('shifts.show', $shift)->with('success', 'Turno cerrado.');
    }
}
