<?php

namespace App\Support;

use Carbon\CarbonImmutable;

class BusinessDay
{
    /**
     * Convierte un par de fechas Y-m-d de un formulario de filtros en los
     * instantes UTC que delimitan esos dias en el huso del negocio.
     *
     * No cambiamos el huso de la aplicacion: hacerlo reinterpretaria el
     * significado de todas las filas ya guardadas sin tocarlas.
     *
     * @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable}
     */
    public static function range(?string $from, ?string $to): array
    {
        $tz = config('aroma.timezone');

        return [
            self::parse($from, $tz)?->startOfDay()->utc(),
            self::parse($to, $tz)?->endOfDay()->utc(),
        ];
    }

    /**
     * La fecha de hoy en el huso del negocio, en formato Y-m-d.
     *
     * La envia el servidor en vez de dejar que el navegador la calcule: el
     * boton "Hoy" tiene que marcar el mismo dia que consulta el backend,
     * aunque el equipo este configurado en otro huso.
     */
    public static function today(): string
    {
        return CarbonImmutable::now(config('aroma.timezone'))->toDateString();
    }

    private static function parse(?string $date, string $tz): ?CarbonImmutable
    {
        if ($date === null || trim($date) === '') {
            return null;
        }

        return CarbonImmutable::parse(trim($date), $tz);
    }
}
