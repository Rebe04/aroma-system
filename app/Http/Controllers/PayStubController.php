<?php

namespace App\Http\Controllers;

use App\Models\PayrollPayment;
use App\Support\Branding;
use App\Support\PayCycle;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class PayStubController extends Controller
{
    public function show(PayrollPayment $payrollPayment): Response
    {
        $this->authorize('view', $payrollPayment);

        // Se arma con el desglose congelado, no recalculando: reimprimir el
        // desprendible de marzo en diciembre tiene que dar el mismo papel.
        $pdf = Pdf::loadView('pdf.pay-stub', [
            'payment' => $payrollPayment->load('user', 'paidBy'),
            'branding' => Branding::current(),
            'cycleLabel' => PayCycle::label($payrollPayment->cycle),
        ]);

        return $pdf->stream("desprendible-{$payrollPayment->folio()}.pdf");
    }
}
