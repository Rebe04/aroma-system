<?php

namespace App\Actions;

use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CloseShift
{
    public function handle(User $actor, Shift $shift, float $countedAmount, ?string $note): Shift
    {
        return DB::transaction(function () use ($actor, $shift, $countedAmount, $note) {
            $shift = Shift::query()->whereKey($shift->id)->lockForUpdate()->firstOrFail();

            // Defence in depth behind ShiftPolicy::close() — the policy is
            // what actually gates the HTTP request, but the action must not
            // trust callers to have checked it first.
            if ($shift->user_id !== $actor->id) {
                throw ValidationException::withMessages([
                    'counted_amount' => 'No puedes cerrar un turno ajeno.',
                ]);
            }

            if (! $shift->isOpen()) {
                throw ValidationException::withMessages([
                    'counted_amount' => 'Este turno ya fue cerrado.',
                ]);
            }

            $aggregate = Sale::query()
                ->where('shift_id', $shift->id)
                ->selectRaw('COUNT(*) as sales_count, COALESCE(SUM(total), 0) as sales_total')
                ->first();

            $salesCount = (int) $aggregate->sales_count;
            $salesTotal = (float) $aggregate->sales_total;

            // Solo el dinero que fisicamente llega al cajon. Una transferencia
            // o un pago con tarjeta son parte de sales_total pero nunca de lo
            // que el cajero cuenta. Se suma amount + surcharge_amount porque
            // un medio en efectivo que cobrara recargo tambien se lo lleva en
            // efectivo.
            $cashTotal = (float) SalePayment::query()
                ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
                ->join('payment_methods', 'payment_methods.id', '=', 'sale_payments.payment_method_id')
                ->where('sales.shift_id', $shift->id)
                ->where('payment_methods.counts_as_cash', true)
                ->sum(DB::raw('sale_payments.amount + sale_payments.surcharge_amount'));

            $difference = round($countedAmount - ((float) $shift->opening_float + $cashTotal), 2);

            $shift->update([
                'closed_at' => now(),
                'counted_amount' => $countedAmount,
                'sales_total' => $salesTotal,
                'sales_count' => $salesCount,
                'cash_total' => $cashTotal,
                'difference' => $difference,
                'note' => $note,
            ]);

            return $shift;
        });
    }
}
