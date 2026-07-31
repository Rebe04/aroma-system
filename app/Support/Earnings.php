<?php

namespace App\Support;

use App\Enums\CommissionType;
use App\Enums\CompensationType;
use App\Models\CommissionTier;
use App\Models\CompensationProfile;

/**
 * Convierte un esquema de pago y lo que se vendio en el ciclo en lo que se le
 * debe al vendedor, con el desglose que lo explica.
 *
 * Es una funcion pura: no consulta la base de datos. El perfil tiene que
 * llegar con sus topes ya cargados. Asi la aritmetica del dinero se prueba
 * con numeros sueltos, sin montar turnos ni ventas.
 */
class Earnings
{
    /**
     * @return array{
     *     sales_total: float,
     *     base_salary: float,
     *     commission_total: float,
     *     total: float,
     *     breakdown: array<int, array{concepto: string, detalle: ?string, monto: float}>
     * }
     */
    public static function for(CompensationProfile $profile, CycleSales $sales): array
    {
        $salesTotal = $sales->salesTotal;
        $breakdown = [];
        $base = 0.0;
        $commission = 0.0;

        if ($profile->type === CompensationType::Commission) {
            $rate = (float) $profile->commission_rate;
            $commission = round($salesTotal * $rate / 100, 2);

            $breakdown[] = [
                'concepto' => 'Comisión sobre ventas',
                'detalle' => self::percent($rate).' sobre '.self::money($salesTotal),
                'monto' => $commission,
            ];

            // Y nada mas: al de comision pura no se le paga la comision por
            // unidad del producto. Su porcentaje sobre el volumen ya cubre esa
            // venta, porque el producto ya esta dentro de $salesTotal.
        } else {
            $base = round((float) $profile->base_salary, 2);
            $breakdown[] = ['concepto' => 'Salario base', 'detalle' => null, 'monto' => $base];

            // La comision por producto va antes de los topes, y suma al mismo
            // commission_total: ese campo sigue significando "todo lo que no
            // es salario base", asi que payroll_payments no necesita columnas
            // nuevas ni el desprendible campos nuevos.
            $productCommission = round($sales->productCommission, 2);

            // Sin comision no se emite linea: una de $0 sugiere un error de
            // calculo donde solo faltaron ventas. Misma postura que el
            // excedente de abajo.
            if ($productCommission > 0) {
                // Suma, no asigna: aunque hoy $commission vale 0.0 en este
                // punto, asignar aqui es la misma trampa que el comentario de
                // mas abajo advierte evitar. Un bloque futuro insertado antes
                // de este no debe poder borrar en silencio lo acumulado.
                $commission = round($commission + $productCommission, 2);
                $units = $sales->commissionedUnits;

                $breakdown[] = [
                    'concepto' => 'Comisión por productos',
                    'detalle' => $units === 1 ? '1 unidad' : "{$units} unidades",
                    'monto' => $productCommission,
                ];
            }

            // Ordena aqui tambien, ademas de en la relacion: un perfil armado
            // en memoria (pruebas, o un futuro consumidor) no pasa por el
            // orderBy de tiers(), y el calculo acumulativo depende del orden.
            $tiers = $profile->tiers->sortBy(fn (CommissionTier $tier): float => (float) $tier->threshold_amount)->values();

            if ($profile->tier_type === CommissionType::Percent) {
                $tier = $tiers->first();

                if ($tier !== null) {
                    // El producto tambien entra aqui: su valor esta dentro de
                    // $salesTotal, asi que engorda el excedente. Ese tramo
                    // paga dos veces —por unidad y por porcentaje— y es
                    // intencional: es el mismo trato que en el tope fijo.
                    $excess = max(0.0, $salesTotal - (float) $tier->threshold_amount);

                    if ($excess > 0) {
                        $rate = (float) $tier->reward_value;
                        $tierCommission = round($excess * $rate / 100, 2);
                        // Suma, no asigna: si asignara, borraria la comision
                        // por productos que ya esta acumulada arriba.
                        $commission = round($commission + $tierCommission, 2);

                        $breakdown[] = [
                            'concepto' => 'Comisión sobre el excedente',
                            'detalle' => self::percent($rate).' sobre '.self::money($excess),
                            'monto' => $tierCommission,
                        ];
                    }
                }
            } elseif ($profile->tier_type === CommissionType::Fixed) {
                foreach ($tiers as $tier) {
                    $threshold = (float) $tier->threshold_amount;

                    if ($salesTotal < $threshold) {
                        continue;
                    }

                    // Acumulables: quien llega al segundo tope cobra tambien
                    // el primero.
                    $reward = round((float) $tier->reward_value, 2);
                    $commission = round($commission + $reward, 2);

                    $breakdown[] = [
                        'concepto' => 'Tope alcanzado',
                        'detalle' => 'Ventas ≥ '.self::money($threshold),
                        'monto' => $reward,
                    ];
                }
            }
        }

        return [
            'sales_total' => round($salesTotal, 2),
            'base_salary' => $base,
            'commission_total' => $commission,
            'total' => round($base + $commission, 2),
            'breakdown' => $breakdown,
        ];
    }

    /** Los montos del desglose se congelan ya escritos: el desprendible los imprime tal cual. */
    private static function money(float $value): string
    {
        return '$'.number_format($value, 0, ',', '.');
    }

    private static function percent(float $value): string
    {
        return number_format($value, 2, ',', '.').'%';
    }
}
