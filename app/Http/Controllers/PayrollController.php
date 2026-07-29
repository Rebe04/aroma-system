<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\CompensationProfile;
use App\Models\PayrollPayment;
use App\Models\Sale;
use App\Models\User;
use App\Support\Arrears;
use App\Support\Earnings;
use App\Support\PayCycle;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PayrollController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', CompensationProfile::class);

        // query() puede devolver un arreglo con "?cycle[]=x": resolveCycle()
        // solo sabe leer una cadena o nulo.
        $requestedCycle = $request->query('cycle');
        $cycle = $this->resolveCycle(is_string($requestedCycle) ? $requestedCycle : null);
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
                $payment = $payments->get($seller->id);

                return [
                    'id' => $seller->id,
                    'name' => $seller->name,
                    'branch' => $seller->branch?->name,
                    'is_active' => $seller->is_active,
                    ...($payment !== null
                        ? $this->frozenRow($payment)
                        : $this->openRow(
                            $seller->compensationProfile,
                            (float) ($sales->get($seller->id) ?? 0),
                            $isOpen,
                        )),
                ];
            })->all(),
            'pendingCycles' => Arrears::forSellers($sellers)
                ->flatten()
                ->unique()
                ->sortDesc()
                ->values()
                ->map(fn (string $cycle): array => ['value' => $cycle, 'label' => PayCycle::label($cycle)])
                ->all(),
        ]);
    }

    /**
     * Lo que dice el pago, no lo que diria el esquema de hoy.
     *
     * El esquema pudo cambiar tres veces desde que se liquido, y el
     * desprendible que ya circulo sigue diciendo lo de aquel dia. Recalcular
     * aqui es contradecirlo en pantalla: por eso Earnings ni se llama.
     *
     * @return array<string, mixed>
     */
    private function frozenRow(PayrollPayment $payment): array
    {
        return [
            'scheme' => $payment->compensation_type->label(),
            'scheme_tone' => $payment->compensation_type->tone(),
            'sales_total' => (float) $payment->sales_total,
            'calculated' => (float) $payment->calculated_amount,
            'breakdown' => $payment->breakdown,
            'status' => 'pagado',
            'payment' => [
                'id' => $payment->id,
                'folio' => $payment->folio(),
                'paid_amount' => (float) $payment->paid_amount,
            ],
        ];
    }

    /**
     * Lo que se le debe segun el esquema vigente.
     *
     * Sin pago no hay nada congelado, asi que el esquema de hoy es lo unico
     * que el sistema sabe del ciclo. Un pago anulado no llega hasta aqui
     * porque la consulta de index() ya lo filtro con live().
     *
     * @return array<string, mixed>
     */
    private function openRow(?CompensationProfile $profile, float $salesTotal, bool $isOpen): array
    {
        $earnings = $profile === null ? null : Earnings::for($profile, $salesTotal);

        return [
            'scheme' => $profile?->type->label(),
            'scheme_tone' => $profile?->type->tone(),
            'sales_total' => $salesTotal,
            'calculated' => $earnings['total'] ?? null,
            'breakdown' => $earnings['breakdown'] ?? null,
            'status' => match (true) {
                $profile === null => 'sin_configurar',
                $isOpen => 'en_curso',
                default => 'pendiente',
            },
            'payment' => null,
        ];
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
        $floor = PayCycle::shift($current, -Arrears::LOOKBACK);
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
}
