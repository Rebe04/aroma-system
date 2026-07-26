<?php

namespace App\Actions;

use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OpenShift
{
    /**
     * Open a new shift for the actor. The real concurrency backstop is the
     * partial unique index `shifts_user_id_open_unique` (user_id WHERE
     * closed_at IS NULL) added in the shifts migration — it's what actually
     * stops two concurrent opens from both succeeding on Postgres, since a
     * lockForUpdate() over "existing open shifts for this user" locks
     * nothing when there are zero matching rows yet. The lockForUpdate +
     * existence check below is only the friendly-error fast path: it turns
     * the common case into a clean ValidationException instead of letting
     * the rare race fall through to a raw QueryException from the index.
     */
    public function handle(User $actor, float $openingFloat): Shift
    {
        return DB::transaction(function () use ($actor, $openingFloat) {
            if ($actor->branch_id === null) {
                throw ValidationException::withMessages([
                    'opening_float' => 'Necesitas una sucursal asignada para abrir turno.',
                ]);
            }

            $hasOpen = Shift::query()
                ->where('user_id', $actor->id)
                ->whereNull('closed_at')
                ->lockForUpdate()
                ->exists();

            if ($hasOpen) {
                throw ValidationException::withMessages([
                    'opening_float' => 'Ya tienes un turno abierto.',
                ]);
            }

            return Shift::create([
                'user_id' => $actor->id,
                'branch_id' => $actor->branch_id,
                'opened_at' => now(),
                'opening_float' => $openingFloat,
            ]);
        });
    }
}
