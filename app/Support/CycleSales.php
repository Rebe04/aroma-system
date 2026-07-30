<?php

namespace App\Support;

/**
 * Las tres cifras que la nomina necesita de un vendedor en un ciclo.
 *
 * Van juntas y no como parametros sueltos de Earnings::for() porque tres
 * numeros del mismo orden de magnitud en fila son tres numeros que alguien
 * va a cruzar sin que el compilador diga nada.
 */
final class CycleSales
{
    public function __construct(
        /** Todo lo vendido, en subtotales: decantados y productos. */
        public readonly float $salesTotal,
        /** Unidades de productos que si comisionan (comision congelada > 0). */
        public readonly int $commissionedUnits,
        /** Suma de cantidad x comision congelada. */
        public readonly float $productCommission,
    ) {}

    /**
     * Un ciclo sin nada vendido.
     *
     * Existe para que un vendedor sin ventas y uno con ventas en cero
     * recorran exactamente el mismo camino: sin esto, cada consumidor
     * inventaria su propio null y tarde o temprano uno de ellos lo trataria
     * distinto.
     */
    public static function empty(): self
    {
        return new self(0.0, 0, 0.0);
    }
}
