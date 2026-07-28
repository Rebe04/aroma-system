<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\CompensationProfile;
use App\Models\PayrollPayment;
use App\Models\Sale;
use App\Models\User;
use App\Support\Earnings;
use App\Support\PayCycle;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class PayrollController extends Controller
{
    /** Hasta doce ciclos atras: mas alla no hay nomina que cobrar. */
    private const LOOKBACK = 11;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', CompensationProfile::class);

        $cycle = $this->resolveCycle($request->query('cycle'));
        $isOpen = ! PayCycle::isClosed($cycle);

        $sellers = User::query()
            ->where('role', Role::Vendedor)
            ->with(['branch:id,name', 'compensationProfile.tiers'])
            ->orderBy('name')
            ->get();

        $sales = Sale::subtotalsByUser($cycle);

        $payments = PayrollPayment::query()->live()
            ->where('cycle', $cycle)
            ->whereIn('user_id', $sellers->pluck('id'))
            ->get()
            ->keyBy('user_id');

        return Inertia::render('Payroll/Index', [
            'cycle' => [
                'value' => $cycle,
                'label' => PayCycle::label($cycle),
                'is_open' => $isOpen,
            ],
            'cycleOptions' => $this->cycleOptions(),
            'rows' => $sellers->map(function (User $seller) use ($sales, $payments, $isOpen): array {
                $profile = $seller->compensationProfile;
                $salesTotal = (float) ($sales->get($seller->id) ?? 0);
                $payment = $payments->get($seller->id);
                $earnings = $profile === null ? null : Earnings::for($profile, $salesTotal);

                return [
                    'id' => $seller->id,
                    'name' => $seller->name,
                    'branch' => $seller->branch?->name,
                    'is_active' => $seller->is_active,
                    'scheme' => $profile?->type->label(),
                    'scheme_tone' => $profile?->type->tone(),
                    'sales_total' => $salesTotal,
                    'calculated' => $earnings['total'] ?? null,
                    'breakdown' => $earnings['breakdown'] ?? null,
                    'status' => match (true) {
                        $profile === null => 'sin_configurar',
                        $payment !== null => 'pagado',
                        $isOpen => 'en_curso',
                        default => 'pendiente',
                    },
                    'payment' => $payment === null ? null : [
                        'id' => $payment->id,
                        'folio' => $payment->folio(),
                        'paid_amount' => (float) $payment->paid_amount,
                    ],
                ];
            })->all(),
            'pendingCycles' => $this->pendingCycles($sellers),
        ]);
    }

    /**
     * El ciclo pedido, o el ultimo cerrado si viene ausente, mal escrito o en
     * el futuro. Un mes en curso se acepta: se puede mirar, no liquidar.
     */
    private function resolveCycle(?string $requested): string
    {
        $default = PayCycle::lastClosed();

        if ($requested === null || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $requested) !== 1) {
            return $default;
        }

        return $requested > PayCycle::current() ? $default : $requested;
    }

    /**
     * Los doce ciclos mas recientes, del mas nuevo al mas viejo, sin bajar
     * del mes de la primera venta registrada.
     *
     * @return array<int, array{value: string, label: string}>
     */
    private function cycleOptions(): array
    {
        $current = PayCycle::current();
        $floor = PayCycle::shift($current, -self::LOOKBACK);
        $firstSale = Sale::query()->min('created_at');

        if ($firstSale !== null) {
            $floor = max($floor, CarbonImmutable::parse($firstSale)
                ->setTimezone(config('aroma.timezone'))
                ->format(PayCycle::FORMAT));
        }

        return collect(PayCycle::range($floor, $current))
            ->reverse()
            ->map(fn (string $option): array => [
                'value' => $option,
                'label' => PayCycle::label($option).($option === $current ? ' · En curso' : ''),
            ])
            ->values()
            ->all();
    }

    /**
     * Ciclos cerrados que algun vendedor todavia tiene sin liquidar, del mas
     * reciente al mas viejo.
     *
     * Cuenta desde el mes en que cada vendedor quedo configurado: antes de
     * eso no habia nada que pagarle. Un ciclo anulado vuelve a aparecer aqui,
     * que es exactamente lo que debe pasar.
     *
     * @param  Collection<int, User>  $sellers
     * @return array<int, string>
     */
    private function pendingCycles(Collection $sellers): array
    {
        $lastClosed = PayCycle::lastClosed();
        $floor = PayCycle::shift($lastClosed, -self::LOOKBACK);

        $paid = PayrollPayment::query()->live()
            ->whereIn('user_id', $sellers->pluck('id'))
            ->get(['user_id', 'cycle'])
            ->map(fn (PayrollPayment $payment): string => "{$payment->user_id}:{$payment->cycle}")
            ->flip();

        $pending = [];

        foreach ($sellers as $seller) {
            $profile = $seller->compensationProfile;

            if ($profile === null) {
                continue;
            }

            $from = max($floor, $profile->created_at
                ->setTimezone(config('aroma.timezone'))
                ->format(PayCycle::FORMAT));

            foreach (PayCycle::range($from, $lastClosed) as $cycle) {
                if (! $paid->has("{$seller->id}:{$cycle}")) {
                    $pending[$cycle] = true;
                }
            }
        }

        krsort($pending);

        return array_keys($pending);
    }
}
