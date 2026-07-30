<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\CompensationProfile;
use App\Models\PayrollPayment;
use App\Models\Sale;
use App\Models\User;
use App\Support\Arrears;
use App\Support\CycleSales;
use App\Support\Earnings;
use App\Support\PayCycle;
use App\Support\WorkTrail;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PayrollController extends Controller
{
    /**
     * El piso de la pantalla, resuelto una sola vez por peticion.
     *
     * Lo preguntan resolveCycle() y cycleOptions(), y calcularlo cuesta dos
     * barridos agregados de sales y shifts. El controlador se instancia por
     * peticion, asi que este recuerdo no sobrevive a la siguiente.
     */
    private ?string $floor = null;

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

        $sales = Sale::summariesByUser($cycle);

        $payments = PayrollPayment::query()->live()
            ->where('cycle', $cycle)
            ->whereIn('user_id', $sellers->pluck('id'))
            ->get()
            ->keyBy('user_id');

        // Una sola lista de deuda para las dos mitades de la pantalla: el
        // aviso de arriba y el estado de cada fila. Que salgan de la misma
        // fuente es lo que les impide contradecirse.
        $owed = Arrears::forSellers($sellers);

        return Inertia::render('Payroll/Index', [
            'cycle' => [
                'value' => $cycle,
                'label' => PayCycle::label($cycle),
                'is_open' => $isOpen,
            ],
            'cycleOptions' => $this->cycleOptions(),
            'rows' => $sellers->map(function (User $seller) use ($sales, $payments, $owed, $cycle, $isOpen): array {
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
                            $sales->get($seller->id) ?? CycleSales::empty(),
                            $cycle,
                            $isOpen,
                            in_array($cycle, $owed->get($seller->id, []), true),
                        )),
                ];
            })->all(),
            'pendingCycles' => $owed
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
            'can_pay' => false,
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
     * El estado no lo decide esta funcion: lo decide $isOwed, que sale de la
     * misma lista que alimenta el aviso de ciclos atrasados. Cuando el ciclo
     * queda fuera de esa lista hay que decir por que, y una sola etiqueta
     * mentiria: "Sin actividad" con ochocientos mil pesos en la columna de
     * ventas es falso. Por eso el mes anterior al esquema se separa, y va
     * primero: cuando las dos razones coinciden, esa es la que el empleador
     * puede corregir.
     *
     * @return array<string, mixed>
     */
    private function openRow(
        ?CompensationProfile $profile,
        CycleSales $sales,
        string $cycle,
        bool $isOpen,
        bool $isOwed,
    ): array {
        $earnings = $profile === null ? null : Earnings::for($profile, $sales);

        return [
            'scheme' => $profile?->type->label(),
            'scheme_tone' => $profile?->type->tone(),
            'sales_total' => $sales->salesTotal,
            'calculated' => $earnings['total'] ?? null,
            'breakdown' => $earnings['breakdown'] ?? null,
            'status' => match (true) {
                $profile === null => 'sin_configurar',
                $isOpen => 'en_curso',
                $isOwed => 'pendiente',
                $cycle < Arrears::schemeFloor($profile) => 'sin_esquema',
                default => 'sin_actividad',
            },
            // Se avisa, no se prohibe: el estado dice que piensa el sistema
            // del mes, y esto dice que se puede hacer. Un mes fuera de la
            // ventana se puede liquidar igual, que es como se pagan unas
            // vacaciones o una incapacidad.
            'can_pay' => $profile !== null && ! $isOpen,
            'payment' => null,
        ];
    }

    /**
     * El ciclo pedido, o el ciclo por omision si viene ausente, mal escrito,
     * en el futuro o por debajo del piso. Un mes en curso se acepta: se puede
     * mirar, no liquidar.
     *
     * El piso es el mismo que arma el selector, y eso sostiene el invariante
     * de la pantalla: el ciclo que se muestra siempre esta entre las opciones
     * que el selector ofrece. Sin esa atadura, un ?cycle= viejisimo escrito a
     * mano —o el ultimo cerrado en una instalacion recien estrenada— deja el
     * <Select> con un value que ningun <SelectItem> iguala, y Radix pinta el
     * disparador en blanco: la pantalla muestra las filas de un mes sin decir
     * en ninguna parte cual es.
     *
     * Por eso el ciclo por omision es el mayor entre el ultimo cerrado y el
     * piso. En una instalacion nueva eso deja la pantalla en el mes en curso,
     * que esta abierto y por tanto no ofrece pagos: correcto.
     */
    private function resolveCycle(?string $requested): string
    {
        $floor = $this->floor();
        $default = max(PayCycle::lastClosed(), $floor);

        if ($requested === null || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $requested) !== 1) {
            return $default;
        }

        return $requested > PayCycle::current() || $requested < $floor ? $default : $requested;
    }

    /**
     * El ciclo mas viejo que la pantalla puede abrir.
     *
     * Lo pone Arrears y no una constante propia. Las dos profundidades tienen
     * que ser la misma o el aviso de mora termina nombrando un mes que el
     * selector no ofrece, que es exactamente lo que pasaba cuando cada uno
     * contaba desde su propia ancla.
     *
     * Y no baja del primer mes con rastro de trabajo: antes de eso el negocio
     * no habia vendido ni abierto caja.
     */
    private function floor(): string
    {
        if ($this->floor !== null) {
            return $this->floor;
        }

        $floor = Arrears::floor();
        $first = WorkTrail::firstCycle();

        return $this->floor = $first === null ? $floor : max($floor, $first);
    }

    /**
     * Los ciclos que la pantalla puede abrir, del mas nuevo al mas viejo: los
     * doce cerrados que la mora alcanza, mas el mes en curso.
     *
     * @return array<int, array{value: string, label: string}>
     */
    private function cycleOptions(): array
    {
        $current = PayCycle::current();

        return collect(PayCycle::range($this->floor(), $current))
            ->reverse()
            ->map(fn (string $option): array => [
                'value' => $option,
                'label' => PayCycle::label($option).($option === $current ? ' · En curso' : ''),
            ])
            ->values()
            ->all();
    }
}
