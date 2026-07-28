<?php

namespace App\Http\Controllers;

use App\Actions\RegisterPayrollPayment;
use App\Enums\Role;
use App\Http\Requests\StorePayrollPaymentRequest;
use App\Models\PayrollPayment;
use App\Models\User;
use App\Support\PayCycle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PayrollPaymentController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', PayrollPayment::class);

        $isManager = $request->user()->can('create', PayrollPayment::class);

        $filters = $request->validate([
            'seller' => ['nullable', 'integer'],
            'from' => ['nullable', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            // Un rango invertido devuelve un error de validacion en vez de
            // una lista vacia sin explicacion, igual que los filtros de
            // movimientos de Fase 4.
            //
            // after_or_equal, no gte: gte compara por longitud de cadena
            // cuando el valor no es numerico, y 'YYYY-MM' siempre mide 7
            // caracteres, asi que gte:from nunca rechazaria nada.
            // after_or_equal si interpreta ambos lados como fecha.
            'to' => ['nullable', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/', 'after_or_equal:from'],
            'voided' => ['nullable', 'boolean'],
        ]);

        $payments = PayrollPayment::query()
            ->with(['user:id,name', 'paidBy:id,name'])
            // El alcance lo decide el rol en el servidor. Un vendedor que
            // mande ?seller=otro sigue viendo solo los suyos.
            ->when(! $isManager, fn (Builder $query) => $query->where('user_id', $request->user()->id))
            ->when($isManager && isset($filters['seller']), fn (Builder $query) => $query->where('user_id', $filters['seller']))
            ->when(isset($filters['from']), fn (Builder $query) => $query->where('cycle', '>=', $filters['from']))
            ->when(isset($filters['to']), fn (Builder $query) => $query->where('cycle', '<=', $filters['to']))
            ->unless($filters['voided'] ?? false, fn (Builder $query) => $query->live())
            ->orderByDesc('cycle')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (PayrollPayment $payment): array => [
                'id' => $payment->id,
                'folio' => $payment->folio(),
                'seller' => $payment->user->name,
                'cycle' => $payment->cycle,
                'cycle_label' => PayCycle::label($payment->cycle),
                'scheme' => $payment->compensation_type->label(),
                'sales_total' => (float) $payment->sales_total,
                'calculated_amount' => (float) $payment->calculated_amount,
                'paid_amount' => (float) $payment->paid_amount,
                'difference' => $payment->difference(),
                'note' => $payment->note,
                'is_voided' => $payment->isVoided(),
                'void_reason' => $payment->void_reason,
                'paid_at' => $payment->paid_at->toIso8601String(),
                'paid_by' => $payment->paidBy?->name,
            ]);

        return Inertia::render('PayrollPayments/Index', [
            'payments' => $payments,
            'filters' => [
                'seller' => $filters['seller'] ?? null,
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
                'voided' => (bool) ($filters['voided'] ?? false),
            ],
            'isManager' => $isManager,
            // Lista todos los vendedores, no solo los que tienen pagos: una
            // lista que cambia con los datos hace imposible distinguir "a
            // este no le he pagado" de "este no existe".
            'sellers' => $isManager
                ? User::query()->where('role', Role::Vendedor)->orderBy('name')
                    ->get(['id', 'name'])
                    ->map(fn (User $seller): array => ['value' => $seller->id, 'label' => $seller->name])
                : [],
        ]);
    }

    public function store(
        StorePayrollPaymentRequest $request,
        User $user,
        RegisterPayrollPayment $action,
    ): RedirectResponse {
        abort_unless($user->role === Role::Vendedor, 404);

        $data = $request->validated();

        $payment = $action->handle(
            $request->user(),
            $user,
            $data['cycle'],
            (float) $data['paid_amount'],
            $data['note'] ?? null,
        );

        return back()->with('success', "Pago registrado con folio {$payment->folio()}.");
    }
}
