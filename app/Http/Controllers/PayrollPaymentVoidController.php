<?php

namespace App\Http\Controllers;

use App\Actions\VoidPayrollPayment;
use App\Http\Requests\VoidPayrollPaymentRequest;
use App\Models\PayrollPayment;
use Illuminate\Http\RedirectResponse;

class PayrollPaymentVoidController extends Controller
{
    public function update(
        VoidPayrollPaymentRequest $request,
        PayrollPayment $payrollPayment,
        VoidPayrollPayment $action,
    ): RedirectResponse {
        $action->handle($request->user(), $payrollPayment, $request->validated()['void_reason']);

        return back()->with('success', "Pago {$payrollPayment->folio()} anulado.");
    }
}
