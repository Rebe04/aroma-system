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
 * no trabaje aqui. Fuera de esa ventana no se le reclama nada, y adentro le
 * falta un pedazo si el vendedor se fue y volvio.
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
        return PayCycle::shift(PayCycle::of($profile->created_at), -1);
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
     * Al reactivar a un vendedor el techo vuelve a ser el ultimo ciclo
     * cerrado mientras el piso sigue siendo su primer rastro historico, o sea
     * que la ventana se le abre entera. Por eso se le resta la ausencia: es lo
     * unico que sabe que entre esos dos extremos hubo meses en que no estuvo.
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
            // detiene en su ultimo mes trabajado y no en la fecha de la baja,
            // que tambien esta a mano: donde no hay rastro no hay de que
            // responder, y el boton de pagar sigue vivo por si lo hay.
            $to = $seller->is_active ? $lastClosed : min($lastClosed, $trail['last']);

            $away = self::absence($seller);

            // range() devuelve vacio cuando los extremos vienen al reves, que
            // es justo lo que pasa si el piso supera al techo.
            $owed = array_filter(
                PayCycle::range($from, $to),
                fn (string $cycle): bool => ! $paid->has("{$seller->id}:{$cycle}")
                    && ! in_array($cycle, $away, true),
            );

            return [$seller->id => array_reverse(array_values($owed))];
        });
    }

    /**
     * Los ciclos que el vendedor paso enteros afuera, entre una baja y su
     * regreso.
     *
     * Es un hueco y no un piso a proposito. El mes en que se fue y el mes en
     * que volvio los trabajo en parte, asi que se le siguen reclamando y el
     * ajuste sale de pagarle por debajo; los de en medio no los trabajo ni un
     * dia. Un piso puesto en el mes del regreso borraria tambien el de la
     * salida.
     *
     * De paso ahorra tener que adivinar cuanto silencio es una renuncia y
     * cuanto unas vacaciones: un interruptor movido por error y devuelto el
     * mismo mes deja los dos extremos en el mismo ciclo, y entre dos ciclos
     * iguales no hay nada.
     *
     * Solo queda registrada la ultima ausencia, porque las dos fechas se
     * sobreescriben: a quien se fue y volvio dos veces dentro del alcance se
     * le descuenta unicamente el hueco mas reciente.
     *
     * @return array<int, string>
     */
    private static function absence(User $seller): array
    {
        // Sin las dos puntas no hay hueco que cerrar: al que todavia esta
        // afuera lo detiene el techo, y al que nunca se fue no hay que
        // restarle nada.
        if ($seller->deactivated_at === null || $seller->reactivated_at === null) {
            return [];
        }

        // Un regreso anterior a la baja es la baja mas reciente de alguien que
        // habia vuelto antes: esta afuera otra vez, y de eso se encarga el
        // techo.
        if ($seller->reactivated_at->lessThan($seller->deactivated_at)) {
            return [];
        }

        return PayCycle::range(
            PayCycle::shift(PayCycle::of($seller->deactivated_at), 1),
            PayCycle::shift(PayCycle::of($seller->reactivated_at), -1),
        );
    }
}
