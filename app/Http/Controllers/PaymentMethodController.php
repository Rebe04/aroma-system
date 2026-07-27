<?php

namespace App\Http\Controllers;

use App\Enums\SurchargeType;
use App\Http\Requests\StorePaymentMethodRequest;
use App\Http\Requests\UpdatePaymentMethodRequest;
use App\Models\PaymentMethod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PaymentMethodController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', PaymentMethod::class);

        $methods = PaymentMethod::query()
            ->withCount('payments')
            ->inPosOrder()
            ->get()
            ->map(fn (PaymentMethod $m): array => [
                ...self::toArray($m),
                'payments_count' => $m->payments_count,
            ]);

        return Inertia::render('PaymentMethods/Index', [
            'methods' => $methods,
            'can' => ['create' => $request->user()->can('create', PaymentMethod::class)],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', PaymentMethod::class);

        return Inertia::render('PaymentMethods/Create', [
            'surchargeTypes' => SurchargeType::options(),
        ]);
    }

    public function store(StorePaymentMethodRequest $request): RedirectResponse
    {
        PaymentMethod::create($request->validated());

        return to_route('payment-methods.index')->with('success', 'Medio de pago creado.');
    }

    public function edit(PaymentMethod $paymentMethod): Response
    {
        $this->authorize('update', $paymentMethod);

        return Inertia::render('PaymentMethods/Edit', [
            'method' => self::toArray($paymentMethod),
            'surchargeTypes' => SurchargeType::options(),
        ]);
    }

    public function update(UpdatePaymentMethodRequest $request, PaymentMethod $paymentMethod): RedirectResponse
    {
        $paymentMethod->update($request->validated());

        return to_route('payment-methods.index')->with('success', 'Medio de pago actualizado.');
    }

    public function destroy(PaymentMethod $paymentMethod): RedirectResponse
    {
        $this->authorize('delete', $paymentMethod);

        // Sin soft deletes en esta tabla, borrar un medio con pagos romperia
        // la clave foranea de sale_payments. Se bloquea aqui para dar un
        // mensaje util en vez de una QueryException.
        if ($paymentMethod->payments()->exists()) {
            return back()->with('error', 'No puedes eliminar un medio de pago que ya tiene ventas registradas. Desactívalo para dejar de usarlo.');
        }

        $paymentMethod->delete();

        return to_route('payment-methods.index')->with('success', 'Medio de pago eliminado.');
    }

    /** @return array<string, mixed> */
    private static function toArray(PaymentMethod $method): array
    {
        return [
            'id' => $method->id,
            'name' => $method->name,
            'is_active' => $method->is_active,
            'counts_as_cash' => $method->counts_as_cash,
            'collects_reference' => $method->collects_reference,
            'reference_required' => $method->reference_required,
            'surcharge_type' => $method->surcharge_type?->value,
            'surcharge_value' => $method->surcharge_value === null ? null : (float) $method->surcharge_value,
            'sort_order' => $method->sort_order,
        ];
    }
}
