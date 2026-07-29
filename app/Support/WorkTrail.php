<?php

namespace App\Support;

use App\Models\Sale;
use App\Models\Shift;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * El rastro de trabajo de cada vendedor: el primer y el ultimo ciclo en que
 * vendio o abrio un turno.
 *
 * Un turno sin ventas cuenta igual, porque abrir la caja es trabajar.
 *
 * Vive aparte porque lo preguntan dos cosas con alcances distintos: la mora,
 * por vendedor, para saber desde y hasta cuando reclamarle; y el selector de
 * meses de la nomina, global, para no ofrecer meses anteriores al negocio.
 */
class WorkTrail
{
    /**
     * Indexado por id de vendedor. Quien no dejo rastro no aparece: no tiene
     * ventana, y no aparecer es la respuesta.
     *
     * Dos consultas agregadas, una por tabla, sin importar cuantos vendedores
     * lleguen.
     *
     * @param  Collection<int, User>  $sellers
     * @return Collection<int, array{first: string, last: string}>
     */
    public static function spans(Collection $sellers): Collection
    {
        $ids = $sellers->pluck('id');
        $trail = collect();

        foreach ([[Sale::query(), 'created_at'], [Shift::query(), 'opened_at']] as [$query, $column]) {
            $edges = $query
                ->selectRaw("user_id, MIN({$column}) as first_at, MAX({$column}) as last_at")
                ->whereIn('user_id', $ids)
                ->groupBy('user_id')
                ->get();

            foreach ($edges as $edge) {
                $first = self::cycleOf($edge->first_at);
                $last = self::cycleOf($edge->last_at);
                $known = $trail->get($edge->user_id);

                $trail[$edge->user_id] = $known === null
                    ? ['first' => $first, 'last' => $last]
                    : ['first' => min($known['first'], $first), 'last' => max($known['last'], $last)];
            }
        }

        return $trail;
    }

    /**
     * El ciclo del rastro mas antiguo del negocio entero, o null si no hay ni
     * una venta ni un turno.
     *
     * No filtra por vendedor a proposito: de aqui sale el piso del selector de
     * meses, que es una sola lista para todos.
     */
    public static function firstCycle(): ?string
    {
        return collect([Sale::query()->min('created_at'), Shift::query()->min('opened_at')])
            ->filter()
            ->map(fn (string $at): string => self::cycleOf($at))
            ->min();
    }

    /**
     * El ciclo al que pertenece un instante guardado.
     *
     * La conversion de huso se hace aqui y no en SQL: la aplicacion corre
     * sobre PostgreSQL y las pruebas sobre SQLite, y sus funciones de fecha no
     * coinciden. Son dos valores por vendedor y por tabla; convertirlos en PHP
     * no cuesta nada.
     */
    private static function cycleOf(string $at): string
    {
        return CarbonImmutable::parse($at, 'UTC')
            ->setTimezone(config('aroma.timezone'))
            ->format(PayCycle::FORMAT);
    }
}
