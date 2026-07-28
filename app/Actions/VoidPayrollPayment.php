<?php

namespace App\Actions;

use App\Models\PayrollPayment;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class VoidPayrollPayment
{
    /**
     * Deja un pago sin efecto sin borrarlo.
     *
     * Corregir un pago equivocado se hace anulando y volviendo a pagar, no
     * editando: el desprendible que ya circulo tiene que poder mostrarse
     * como anulado en vez de cambiar de contenido a espaldas de quien lo
     * recibio.
     *
     * @throws ValidationException si el pago ya estaba anulado.
     */
    public function handle(User $actor, PayrollPayment $payment, string $reason): PayrollPayment
    {
        if ($payment->isVoided()) {
            throw ValidationException::withMessages([
                'void_reason' => 'Este pago ya está anulado.',
            ]);
        }

        $payment->update([
            'voided_at' => now(),
            'voided_by_id' => $actor->id,
            'void_reason' => trim($reason),
        ]);

        return $payment;
    }
}
