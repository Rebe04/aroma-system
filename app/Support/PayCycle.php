<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Str;

/**
 * Un ciclo de nomina es un mes calendario en el huso del negocio,
 * identificado con la cadena 'YYYY-MM'.
 *
 * Lo delimita el calendario, no la fecha de pago: que el empleador liquide
 * el 3 o el 20 del mes siguiente no mueve el corte. Hermano de BusinessDay,
 * que hace lo mismo para un rango de dias.
 */
class PayCycle
{
    public const FORMAT = 'Y-m';

    /**
     * Los instantes UTC que delimitan el ciclo en el huso del negocio.
     *
     * No cambiamos el huso de la aplicacion: una venta de las 11:50 p.m. del
     * 31 de julio en Bogota esta guardada como 2026-08-01 04:50 UTC, y
     * recortando por fecha plana se le pagaria al vendedor un mes tarde.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function bounds(string $cycle): array
    {
        $start = self::parse($cycle);

        return [$start->utc(), $start->endOfMonth()->utc()];
    }

    /**
     * El ciclo al que pertenece un instante guardado.
     *
     * La conversion de huso se hace en PHP y no en SQL a proposito: la
     * aplicacion corre sobre PostgreSQL y las pruebas sobre SQLite, y sus
     * funciones de fecha no coinciden.
     *
     * Vive aqui porque son tres los que preguntan lo mismo —el rastro de
     * trabajo, desde cuando rige un esquema y cuanto duro la ausencia de un
     * vendedor— y con una sola copia no hay forma de que a alguna se le
     * olvide el setTimezone() y termine corriendole el mes a un pago.
     */
    public static function of(DateTimeInterface $at): string
    {
        return CarbonImmutable::instance($at)
            ->setTimezone(config('aroma.timezone'))
            ->format(self::FORMAT);
    }

    public static function current(): string
    {
        return CarbonImmutable::now(config('aroma.timezone'))->format(self::FORMAT);
    }

    public static function lastClosed(): string
    {
        return self::shift(self::current(), -1);
    }

    /**
     * Un ciclo esta cerrado cuando ya paso por completo.
     *
     * La comparacion de cadenas alcanza porque 'YYYY-MM' esta rellenado con
     * ceros: '2026-07' < '2026-08' y '2025-12' < '2026-01' ordenan bien.
     */
    public static function isClosed(string $cycle): bool
    {
        return $cycle < self::current();
    }

    public static function label(string $cycle): string
    {
        return Str::ucfirst(self::parse($cycle)->locale('es')->isoFormat('MMMM YYYY'));
    }

    /**
     * Corre un ciclo la cantidad de meses indicada, hacia adelante o atras.
     *
     * parse() normaliza al primero del mes antes de sumar: restarle un mes al
     * 31 de marzo cae en el 3 de marzo y devolveria el ciclo del que salio.
     */
    public static function shift(string $cycle, int $months): string
    {
        return self::parse($cycle)->addMonths($months)->format(self::FORMAT);
    }

    /**
     * Todos los ciclos entre dos extremos, inclusive. Vacio si estan al reves.
     *
     * @return array<int, string>
     */
    public static function range(string $from, string $to): array
    {
        $cycles = [];
        $cursor = self::parse($from);
        $end = self::parse($to);

        while ($cursor <= $end) {
            $cycles[] = $cursor->format(self::FORMAT);
            $cursor = $cursor->addMonth();
        }

        return $cycles;
    }

    private static function parse(string $cycle): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $cycle.'-01 00:00:00',
            config('aroma.timezone'),
        )->startOfMonth();
    }
}
