<?php

namespace App\Http\Controllers;

use App\Actions\RegisterPayrollPayment;
use App\Enums\Role;
use App\Http\Requests\StorePayrollPaymentRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

class PayrollPaymentController extends Controller
{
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
