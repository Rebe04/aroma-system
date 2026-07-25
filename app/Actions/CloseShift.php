<?php

namespace App\Actions;

use App\Models\Sale;
use App\Models\Shift;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CloseShift
{
    public function handle(Shift $shift, float $countedAmount, ?string $note): Shift
    {
        return DB::transaction(function () use ($shift, $countedAmount, $note) {
            $shift = Shift::query()->whereKey($shift->id)->lockForUpdate()->firstOrFail();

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
