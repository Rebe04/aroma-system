<?php

namespace App\Support;

use App\Models\PayrollPayment;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Que ciclos cerrados le quedan sin liquidar a un vendedor.
 *
 * Vive aparte del controlador porque lo preguntan dos pantallas: la nomina,
 * para el aviso de ciclos atrasados, y la de configurar el esquema, para
 * advertir que cambiarlo ahora mueve la plata de esos meses.
 */
class Arrears
{
    /** Hasta doce ciclos atras: mas alla no hay nomina que cobrar. */
    public const LOOKBACK = 11;

    /** @return array<int, string> */
    public static function forSeller(User $seller): array
    {
        return self::forSellers(collect([$seller]))->get($seller->id, []);
    }

    /**
     * Indexado por id de vendedor. Resuelve todos los pagos en una consulta;
     * el perfil sale de la relacion, asi que conviene llegar con
     * with('compensationProfile') ya cargado.
     *
     * @param  Collection<int, User>  $sellers
     * @return Collection<int, array<int, string>>
     */
    public static function forSellers(Collection $sellers): Collection
    {
        $lastClosed = PayCycle::lastClosed();
        $floor = PayCycle::shift($lastClosed, -self::LOOKBACK);

        $paid = PayrollPayment::query()->live()
            ->whereIn('user_id', $sellers->pluck('id'))
            ->get(['user_id', 'cycle'])
            ->map(fn (PayrollPayment $payment): string => "{$payment->user_id}:{$payment->cycle}")
            ->flip();

        return $sellers->mapWithKeys(function (User $seller) use ($paid, $floor, $lastClosed): array {
            $profile = $seller->compensationProfile;

            if ($profile === null) {
                return [$seller->id => []];
            }

            // Cuenta desde el mes en que el vendedor quedo configurado: antes
            // de eso no habia nada que pagarle.
            $from = max($floor, $profile->created_at
                ->setTimezone(config('aroma.timezone'))
                ->format(PayCycle::FORMAT));

            $owed = array_filter(
                PayCycle::range($from, $lastClosed),
                fn (string $cycle): bool => ! $paid->has("{$seller->id}:{$cycle}"),
            );

            return [$seller->id => array_reverse(array_values($owed))];
        });
    }
}
