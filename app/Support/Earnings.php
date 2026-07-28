<?php

namespace App\Support;

use App\Enums\CommissionType;
use App\Enums\CompensationType;
use App\Models\CommissionTier;
use App\Models\CompensationProfile;

/**
 * Convierte un esquema de pago y un total de ventas en lo que se le debe al
 * vendedor, con el desglose que lo explica.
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
    public static function for(CompensationProfile $profile, float $salesTotal): array
    {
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
        } else {
            $base = round((float) $profile->base_salary, 2);
            $breakdown[] = ['concepto' => 'Salario base', 'detalle' => null, 'monto' => $base];

            // Ordena aqui tambien, ademas de en la relacion: un perfil armado
            // en memoria (pruebas, o un futuro consumidor) no pasa por el
            // orderBy de tiers(), y el calculo acumulativo depende del orden.
            $tiers = $profile->tiers->sortBy(fn (CommissionTier $tier): float => (float) $tier->threshold_amount)->values();

            if ($profile->tier_type === CommissionType::Percent) {
                $tier = $tiers->first();

                if ($tier !== null) {
                    $excess = max(0.0, $salesTotal - (float) $tier->threshold_amount);

                    // Sin excedente no se emite linea: una de $0 sugiere un
                    // error de calculo donde solo faltaron ventas.
                    if ($excess > 0) {
                        $rate = (float) $tier->reward_value;
                        $commission = round($excess * $rate / 100, 2);

                        $breakdown[] = [
                            'concepto' => 'Comisión sobre el excedente',
                            'detalle' => self::percent($rate).' sobre '.self::money($excess),
                            'monto' => $commission,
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
