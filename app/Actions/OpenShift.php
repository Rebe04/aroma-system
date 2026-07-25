<?php

namespace App\Actions;

use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OpenShift
{
    public function handle(User $actor, float $openingFloat): Shift
    {
        return DB::transaction(function () use ($actor, $openingFloat) {
            if ($actor->branch_id === null) {
                throw ValidationException::withMessages([
                    'opening_float' => 'Necesitás una sucursal asignada para abrir turno.',
                ]);
            }

            $hasOpen = Shift::query()
                ->where('user_id', $actor->id)
                ->whereNull('closed_at')
                ->lockForUpdate()
                ->exists();

            if ($hasOpen) {
                throw ValidationException::withMessages([
                    'opening_float' => 'Ya tenés un turno abierto.',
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
