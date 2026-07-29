<?php

namespace App\Support;

use App\Models\CompensationProfile;
use App\Models\PayrollPayment;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Que ciclos cerrados le quedan sin liquidar a un vendedor.
 *
 * Vive aparte del controlador porque lo preguntan dos pantallas: la nomina,
 * para el aviso de ciclos atrasados y para el estado de cada fila, y la de
 * configurar el esquema, para advertir que cambiarlo ahora mueve la plata de
 * esos meses.
 *
 * La deuda de un vendedor vive dentro de una ventana. Por abajo, el mas alto
 * de tres pisos; por arriba, el ultimo ciclo cerrado, salvo que el vendedor ya
 * no trabaje aqui. Fuera de esa ventana no se le reclama nada.
 */
class Arrears
{
    /** Hasta doce ciclos atras: mas alla no hay nomina que cobrar. */
    private const LOOKBACK = 11;

    /**
     * El ciclo mas viejo que la nomina puede reclamarle a nadie.
     *
     * Publico porque el selector de meses tiene que llegar por lo menos hasta
     * aqui: si ofreciera menos, el aviso de mora podria nombrar un mes que la
     * pantalla no sabe abrir. Se comparte el piso ya calculado y no la
     * constante suelta, que es como los dos se separaron la vez pasada.
     */
    public static function floor(): string
    {
        return PayCycle::shift(PayCycle::lastClosed(), -self::LOOKBACK);
    }

    /**
     * Desde que ciclo rige un esquema.
     *
     * created_at dice cuando se escribio el esquema, no desde cuando rige, y
     * uno configura a alguien justamente para liquidarle el mes que tiene en
     * la mano. Por eso el piso es el ultimo ciclo cerrado de aquel momento y
     * no el mes en que se guardo.
     */
    public static function schemeFloor(CompensationProfile $profile): string
    {
        return PayCycle::shift(
            $profile->created_at->setTimezone(config('aroma.timezone'))->format(PayCycle::FORMAT),
            -1,
        );
    }

    /** @return array<int, string> */
    public static function forSeller(User $seller): array
    {
        return self::forSellers(collect([$seller]))->get($seller->id, []);
    }

    /**
     * Indexado por id de vendedor. Resuelve los pagos en una consulta y los
     * rastros en dos; el perfil sale de la relacion, asi que conviene llegar
     * con with('compensationProfile') ya cargado.
     *
     * El techo por inactividad se desactiva al reactivar, y eso es conocido:
     * a un vendedor que se fue en marzo la mora se le detiene en marzo, pero
     * si vuelve en julio el techo vuelve a ser lastClosed mientras el piso
     * sigue siendo su primer rastro historico, asi que la mora reclama otra
     * vez abril, mayo y junio, meses en que no trabajo. Arreglarlo pide
     * guardar historia de activacion —una fecha de baja en users—, que el
     * spec de la ventana de trabajo declara fuera de alcance. Mientras tanto
     * esos meses se liquidan como cualquier otro: se avisa, no se prohibe.
     *
     * @param  Collection<int, User>  $sellers
     * @return Collection<int, array<int, string>>
     */
    public static function forSellers(Collection $sellers): Collection
    {
        $lastClosed = PayCycle::lastClosed();
        $floor = self::floor();

        $paid = PayrollPayment::query()->live()
            ->whereIn('user_id', $sellers->pluck('id'))
            ->get(['user_id', 'cycle'])
            ->map(fn (PayrollPayment $payment): string => "{$payment->user_id}:{$payment->cycle}")
            ->flip();

        $trails = WorkTrail::spans($sellers);

        return $sellers->mapWithKeys(function (User $seller) use ($paid, $trails, $floor, $lastClosed): array {
            $profile = $seller->compensationProfile;
            $trail = $trails->get($seller->id);

            // Sin esquema no hay con que liquidarlo, y sin rastro no trabajo
            // aqui. Cualquiera de las dos cosas basta para no deberle nada.
            if ($profile === null || $trail === null) {
                return [$seller->id => []];
            }

            $from = max($floor, self::schemeFloor($profile), $trail['first']);

            // Al que sigue trabajando no se le baja el techo: unas vacaciones
            // no lo sacan de la nomina. Al que ya no esta, la mora se le
            // detiene en su ultimo mes trabajado. is_active no tiene fecha,
            // asi que dice si el vendedor se fue y el rastro dice cuando.
            $to = $seller->is_active ? $lastClosed : min($lastClosed, $trail['last']);

            // range() devuelve vacio cuando los extremos vienen al reves, que
            // es justo lo que pasa si el piso supera al techo.
            $owed = array_filter(
                PayCycle::range($from, $to),
                fn (string $cycle): bool => ! $paid->has("{$seller->id}:{$cycle}"),
            );

            return [$seller->id => array_reverse(array_values($owed))];
        });
    }
}
