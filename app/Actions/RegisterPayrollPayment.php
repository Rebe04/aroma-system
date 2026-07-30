<?php

namespace App\Actions;

use App\Models\PayrollPayment;
use App\Models\Sale;
use App\Models\User;
use App\Support\CycleSales;
use App\Support\Earnings;
use App\Support\PayCycle;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegisterPayrollPayment
{
    /**
     * Liquida un ciclo cerrado y congela el resultado.
     *
     * El monto calculado nunca llega del navegador: se vuelve a computar
     * aqui con el esquema vigente. Si alguien manipulara la cifra en
     * pantalla, lo unico que lograria es una diferencia que exige
     * justificacion.
     *
     * @throws ValidationException si el ciclo sigue abierto, el vendedor no
     *                             tiene esquema, ya hay un pago vigente o
     *                             falta la justificacion del ajuste.
     */
    public function handle(User $actor, User $seller, string $cycle, float $paidAmount, ?string $note): PayrollPayment
    {
        if (! PayCycle::isClosed($cycle)) {
            throw ValidationException::withMessages([
                'cycle' => 'Solo puedes liquidar un ciclo que ya cerró.',
            ]);
        }

        $profile = $seller->compensationProfile()->with('tiers')->first();

        if ($profile === null) {
            throw ValidationException::withMessages([
                'cycle' => 'Este vendedor todavía no tiene un esquema de pago configurado.',
            ]);
        }

        $sales = Sale::summariesByUser($cycle, $seller->id)->get($seller->id) ?? CycleSales::empty();
        $earnings = Earnings::for($profile, $sales);

        $paid = round($paidAmount, 2);
        $note = trim((string) $note);

        // El medio centavo de holgura es el mismo criterio con el que
        // RegisterSale compara los pagos contra el subtotal.
        if (abs($paid - $earnings['total']) >= 0.005 && $note === '') {
            throw ValidationException::withMessages([
                'note' => 'Escribe por qué el monto pagado es distinto del calculado.',
            ]);
        }

        return DB::transaction(function () use ($actor, $seller, $cycle, $earnings, $profile, $paid, $note): PayrollPayment {
            // La comprobacion va dentro de la transaccion: hacerla antes deja
            // una ventana en la que dos pestanas abiertas pagan el mismo
            // ciclo dos veces.
            $taken = PayrollPayment::query()->live()
                ->where('user_id', $seller->id)
                ->where('cycle', $cycle)
                ->lockForUpdate()
                ->exists();

            if ($taken) {
                throw ValidationException::withMessages([
                    'cycle' => 'Este ciclo ya tiene un pago registrado. Anúlalo si necesitas corregirlo.',
                ]);
            }

            return PayrollPayment::create([
                'user_id' => $seller->id,
                'cycle' => $cycle,
                'compensation_type' => $profile->type,
                'sales_total' => $earnings['sales_total'],
                'base_salary' => $earnings['base_salary'],
                'commission_total' => $earnings['commission_total'],
                'calculated_amount' => $earnings['total'],
                'paid_amount' => $paid,
                'breakdown' => $earnings['breakdown'],
                'note' => $note === '' ? null : $note,
                // La fecha la pone el servidor: una fecha de pago editable
                // convierte el historial en algo que no sirve para probar
                // cuando se pago.
                'paid_at' => now(),
                'paid_by_id' => $actor->id,
            ]);
        });
    }
}
