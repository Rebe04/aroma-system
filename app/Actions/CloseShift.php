<?php

namespace App\Actions;

use App\Models\Sale;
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
            $difference = round($countedAmount - ((float) $shift->opening_float + $salesTotal), 2);

            $shift->update([
                'closed_at' => now(),
                'counted_amount' => $countedAmount,
                'sales_total' => $salesTotal,
                'sales_count' => $salesCount,
                'difference' => $difference,
                'note' => $note,
            ]);

            return $shift;
        });
    }
}
