<?php

namespace Database\Seeders;

use App\Actions\RegisterPayrollPayment;
use App\Actions\VoidPayrollPayment;
use App\Enums\CommissionType;
use App\Enums\CompensationType;
use App\Enums\Role;
use App\Models\Branch;
use App\Models\CommissionTier;
use App\Models\CompensationProfile;
use App\Models\PaymentMethod;
use App\Models\PayrollPayment;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\Sale;
use App\Models\SaleProductItem;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\User;
use App\Support\CycleSales;
use App\Support\Earnings;
use App\Support\PayCycle;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Vendedores con la nomina en todos los estados que sabe pintar la pantalla:
 * sin configurar, en curso, pendiente de pago, pagado, antes del esquema y
 * sin actividad, mas un pago con ajuste justificado y otro anulado.
 *
 * Los dos ultimos estados no salen solos: hay que sembrar a alguien
 * configurado despues de haber empezado a vender, y a alguien que se fue y
 * dejo de dejar rastro. Sin ellos, la ventana de trabajo que decide la mora
 * no se puede ver corriendo el seeder.
 *
 * Siembra tres ciclos cerrados hacia atras y el mes en curso. Las ventas
 * llevan fecha propia y retrocedida: PayCycle recorta por created_at, asi
 * que sin eso todo caeria en el mes actual y no habria nada que liquidar.
 */
class PayrollDemoSeeder extends Seeder
{
    /** Ciclos cerrados hacia atras que se siembran, ademas del mes en curso. */
    private const HISTORY = 3;

    /** El adelanto que explica la diferencia del pago ajustado. */
    private const ADVANCE = 105_000;

    public function run(): void
    {
        $roster = $this->roster();

        $this->reset(array_column($roster, 'email'));

        $actor = $this->actor();
        $branches = $this->branches();
        $cashMethodId = PaymentMethod::query()->where('name', 'Efectivo')->value('id');
        $product = $this->commissionedProduct();

        // Del ciclo mas viejo al mes en curso, que va de ultimo.
        $cycles = PayCycle::range(PayCycle::shift(PayCycle::current(), -self::HISTORY), PayCycle::current());

        // El desprendible imprime estos dos datos en el encabezado; sin
        // ellos el PDF sale con un hueco que parece un error del generador.
        // Solo se escriben si faltan: son ajustes del usuario en Settings, y
        // este seeder no es dueno de pisarlos.
        if (Setting::get('business_name') === null) {
            Setting::set('business_name', 'Perfumería Aroma');
        }
        if (Setting::get('business_nit') === null) {
            Setting::set('business_nit', '901.456.789-3');
        }

        foreach ($roster as $index => $spec) {
            $seller = User::factory()->vendedor()->create([
                'name' => $spec['name'],
                'email' => $spec['email'],
                'branch_id' => $branches[$index % count($branches)]->id,
                'is_active' => $spec['is_active'] ?? true,
            ]);

            $this->sell($seller, $cycles, $spec['sales'], $index, $cashMethodId, $product, $spec['sells_products'] ?? false);

            if ($spec['profile'] === null) {
                continue;
            }

            $profile = $this->configure($seller, $spec['profile'], $cycles[$spec['configured'] ?? 0]);

            $this->settle($actor, $seller, $profile, $cycles, $spec['cycles']);
        }

        $this->command->info(sprintf(
            'Nómina de ejemplo lista: %d vendedores, ciclos %s a %s.',
            count($roster),
            PayCycle::label($cycles[0]),
            PayCycle::label(end($cycles)),
        ));
    }

    /**
     * Borra lo que dejo una corrida anterior de este mismo seeder.
     *
     * Un plantel de ejemplo que solo sirve la primera vez no sirve: despues
     * de liquidarle a todo el mundo hay que poder volver al punto de
     * partida. Alcanza con borrar, en vez de saltarse la siembra, porque
     * estos correos son de este seeder y de nadie mas; sembrar encima
     * duplicaria las ventas y la nomina contaria el doble.
     *
     * @param  array<int, string>  $emails
     */
    private function reset(array $emails): void
    {
        $sellers = User::query()->withTrashed()->whereIn('email', $emails)->pluck('id');

        if ($sellers->isEmpty()) {
            return;
        }

        $profiles = CompensationProfile::query()->whereIn('user_id', $sellers)->pluck('id');

        CommissionTier::query()->whereIn('compensation_profile_id', $profiles)->delete();
        CompensationProfile::query()->whereIn('id', $profiles)->delete();
        PayrollPayment::query()->whereIn('user_id', $sellers)->delete();
        Sale::query()->whereIn('user_id', $sellers)->delete();
        Shift::query()->whereIn('user_id', $sellers)->delete();
        User::query()->withTrashed()->whereIn('id', $sellers)->forceDelete();

        $this->command->warn('Se borró la nómina de ejemplo anterior antes de volver a sembrarla.');
    }

    /**
     * Quien registra y anula los pagos.
     *
     * Tiene que ser un administrador: la politica no deja que un vendedor
     * liquide nomina, ni siquiera la propia.
     */
    private function actor(): User
    {
        $actor = User::query()
            ->whereIn('role', [Role::Superadmin, Role::Admin])
            ->orderBy('id')
            ->first();

        return $actor ?? User::factory()->admin()->create([
            'name' => 'Admin de nómina',
            'email' => 'nomina@aroma.test',
        ]);
    }

    /** @return array<int, Branch> */
    private function branches(): array
    {
        $branches = Branch::query()->orderBy('id')->get();

        if ($branches->isEmpty()) {
            $branches->push(Branch::factory()->create(['name' => 'Sucursal Centro']));
        }

        return $branches->all();
    }

    /**
     * Un producto que comisiona, sembrado una sola vez para todo el plantel.
     *
     * Vive aparte del catalogo de DemoSeeder porque este seeder se corre
     * suelto: no puede depender de que el otro haya pasado antes.
     */
    private function commissionedProduct(): Product
    {
        return Product::firstOrCreate(
            ['sku' => 'NOM-001'],
            [
                'product_type_id' => ProductType::firstOrCreate(['name' => 'Original'])->id,
                'name' => 'Original de nómina',
                'price' => 200_000,
                'commission_per_unit' => 20_000,
            ],
        );
    }

    /**
     * El esquema de pago del vendedor, fechado en el ciclo que le toque.
     *
     * La pantalla cuenta los ciclos por cobrar desde que el esquema existe:
     * con un created_at de hoy, ningun mes anterior apareceria pendiente y
     * la mitad de los estados sembrados serian invisibles. Por eso casi todo
     * el elenco se fecha en el ciclo mas viejo.
     *
     * La excepcion es el vendedor configurado hace poco, que se fecha en el
     * mes en curso justamente para que sus meses viejos salgan "Antes del
     * esquema": es la unica manera de ver esa insignia sin editar la base.
     *
     * @param  array<string, mixed>  $spec
     */
    private function configure(User $seller, array $spec, string $writtenIn): CompensationProfile
    {
        $profile = CompensationProfile::create([
            'user_id' => $seller->id,
            'type' => $spec['type'],
            // El salario no admite nulos: una comision pura lleva 0, igual
            // que hace CompensationProfileFactory.
            'base_salary' => $spec['base_salary'] ?? 0,
            'commission_rate' => $spec['commission_rate'] ?? null,
            'tier_type' => $spec['tier_type'] ?? null,
            'shows_widget' => $spec['shows_widget'] ?? true,
        ]);

        foreach ($spec['tiers'] ?? [] as [$threshold, $reward]) {
            CommissionTier::create([
                'compensation_profile_id' => $profile->id,
                'threshold_amount' => $threshold,
                'reward_value' => $reward,
            ]);
        }

        $profile->created_at = PayCycle::bounds($writtenIn)[0];
        $profile->save();

        return $profile->load('tiers');
    }

    /**
     * Un dia de ventas por ciclo, con su turno cerrado.
     *
     * Cada venta lleva su linea de pago en efectivo: sin eso, RegisterSale
     * nunca la habria dejado pasar, y el arqueo se queda sin desglose por
     * medio de pago aunque el turno si cuadre en total.
     *
     * Un ciclo en cero no es un dia flojo: es un mes en que el vendedor no
     * vino. Se salta entero, porque un turno con tres ventas de cero le
     * dejaria rastro de trabajo y esos son justo los meses que tienen que
     * salir "Sin actividad".
     *
     * @param  array<int, string>  $cycles
     * @param  array<int, float>  $targets
     */
    private function sell(User $seller, array $cycles, array $targets, int $index, ?int $cashMethodId, Product $product, bool $sellsProducts): void
    {
        foreach ($cycles as $position => $cycle) {
            $target = (float) $targets[$position];

            if ($target <= 0) {
                continue;
            }

            $moments = $this->moments($cycle, $index);
            $amounts = $this->split($target);

            $shift = Shift::factory()->create([
                'user_id' => $seller->id,
                'branch_id' => $seller->branch_id,
                'opened_at' => $moments[0]->subHour(),
                'closed_at' => end($moments)->addHour()->min(CarbonImmutable::now()),
                'opening_float' => 50_000,
                'counted_amount' => 50_000 + $target,
                'cash_total' => $target,
                'sales_total' => $target,
                'sales_count' => count($amounts),
                'difference' => 0,
            ]);

            foreach ($amounts as $i => $amount) {
                $sale = Sale::factory()->create([
                    'shift_id' => $shift->id,
                    'user_id' => $seller->id,
                    'branch_id' => $seller->branch_id,
                    'subtotal' => $amount,
                    'surcharge_total' => 0,
                    'total' => $amount,
                    'created_at' => $moments[$i],
                ]);

                $sale->payments()->create([
                    'payment_method_id' => $cashMethodId,
                    'amount' => $amount,
                    'surcharge_type' => null,
                    'surcharge_value' => null,
                    'surcharge_amount' => 0,
                    'reference' => null,
                ]);

                // Solo la primera venta del ciclo lleva producto, y solo para
                // quien el plantel marque: hace falta un vendedor de comision
                // pura CON productos vendidos para poder ver en pantalla que a
                // ese no le aparece la linea de "Comision por productos".
                if ($i === 0 && $sellsProducts) {
                    SaleProductItem::create([
                        'sale_id' => $sale->id,
                        'product_id' => $product->id,
                        'quantity' => 1,
                        'unit_price' => 200_000,
                        'commission_per_unit' => 20_000,
                        'line_total' => 200_000,
                    ]);
                }
            }
        }
    }

    /**
     * Liquida los ciclos cerrados segun el estado que le toca a cada uno.
     *
     * Usa las acciones de verdad en vez de escribir la tabla a mano: asi el
     * monto congelado y el desglose del desprendible salen del mismo calculo
     * que usa la aplicacion, y no de numeros inventados aqui que podrian no
     * cuadrar con las ventas sembradas.
     *
     * @param  array<int, string>  $cycles
     * @param  array<int, string>  $states
     */
    private function settle(User $actor, User $seller, CompensationProfile $profile, array $cycles, array $states): void
    {
        foreach ($states as $position => $state) {
            if ($state === 'pendiente') {
                continue;
            }

            $cycle = $cycles[$position];
            $sales = Sale::summariesByUser($cycle, $seller->id)->get($seller->id) ?? CycleSales::empty();
            $calculated = Earnings::for($profile, $sales)['total'];

            [$paid, $note] = $state === 'ajustado'
                ? [round($calculated - self::ADVANCE, 2), 'Adelanto entregado el 15 en efectivo.']
                : [$calculated, null];

            $payment = app(RegisterPayrollPayment::class)->handle($actor, $seller, $cycle, $paid, $note);

            // El corte lo fija el calendario, pero liquidar toma unos dias:
            // la fecha del pago cae a comienzos del mes siguiente, como pasa
            // de verdad.
            $payment->update(['paid_at' => $this->payDay($cycle)]);

            if ($state === 'anulado') {
                app(VoidPayrollPayment::class)->handle($actor, $payment, 'Se liquidó con el esquema anterior.');
            }
        }
    }

    /**
     * Tres momentos de un mismo dia dentro del ciclo.
     *
     * Un solo dia de ventas por ciclo deja los turnos con una duracion
     * creible. En el mes en curso todo se recorta a ahora: una venta con
     * fecha futura no existe, y el widget del vendedor la sumaria igual.
     *
     * @return array<int, CarbonImmutable>
     */
    private function moments(string $cycle, int $index): array
    {
        [$start, $end] = PayCycle::bounds($cycle);
        $now = CarbonImmutable::now();

        // Cada vendedor vende un dia distinto: con todos facturando la misma
        // tarde, el registro de movimientos no sirve para probar filtros.
        $day = $start->addDays(4 + $index * 3)->setTime(14, 0)->min($end);

        return array_map(
            fn (int $hours): CarbonImmutable => $day->addHours($hours)->min($end)->min($now),
            [0, 2, 4],
        );
    }

    /**
     * Reparte el total del mes en tres ventas.
     *
     * La ultima absorbe el redondeo para que la suma sea exactamente el
     * objetivo: la comision se calcula sobre esa suma y un centavo de deriva
     * se ve en pantalla.
     *
     * @return array<int, float>
     */
    private function split(float $total): array
    {
        $first = round($total * 0.45, 2);
        $second = round($total * 0.33, 2);

        return [$first, $second, round($total - $first - $second, 2)];
    }

    /** Unos dias despues del corte, sin pasarse de hoy. */
    private function payDay(string $cycle): CarbonImmutable
    {
        return PayCycle::bounds(PayCycle::shift($cycle, 1))[0]
            ->addDays(3)
            ->addHours(15)
            ->min(CarbonImmutable::now());
    }

    /**
     * Las ventas van del ciclo mas viejo al mes en curso; los estados, solo
     * de los tres ciclos cerrados.
     *
     * En 'cycles', 'pendiente' quiere decir "no lo liquides": es el estado
     * del pago, no la insignia. Un mes sin liquidar puede salir en pantalla
     * como Pendiente, Antes del esquema o Sin actividad, y eso lo deciden la
     * fecha del esquema ('configured') y el rastro de ventas ('sales').
     *
     * 'sells_products' cuelga una unidad del producto que comisiona a la
     * primera venta de cada ciclo. Marcado en al menos un vendedor de cada
     * esquema para poder ver los tres en pantalla: en comision pura no
     * aparece la linea de "Comision por productos" (su porcentaje ya cubre
     * esa venta), y en salario fijo con o sin topes si aparece.
     *
     * @return array<int, array<string, mixed>>
     */
    private function roster(): array
    {
        return [
            [
                'name' => 'Camila Rojas',
                'email' => 'camila@aroma.test',
                'profile' => [
                    'type' => CompensationType::Commission,
                    'commission_rate' => 8,
                ],
                'sales' => [12_400_000, 9_800_000, 14_250_000, 5_600_000],
                'cycles' => ['pagado', 'pagado', 'pagado'],
                // Comision pura CON productos vendidos: la unica forma de ver
                // en pantalla que a este esquema no le sale la linea.
                'sells_products' => true,
            ],
            [
                'name' => 'Andrés Molina',
                'email' => 'andres@aroma.test',
                // Topes acumulables: con 21,4 millones cobra los tres, o sea
                // medio millon encima del salario.
                'profile' => [
                    'type' => CompensationType::Fixed,
                    'base_salary' => 1_400_000,
                    'tier_type' => CommissionType::Fixed,
                    'tiers' => [[10_000_000, 100_000], [15_000_000, 150_000], [20_000_000, 250_000]],
                ],
                'sales' => [10_500_000, 16_200_000, 21_400_000, 7_900_000],
                'cycles' => ['pagado', 'pagado', 'pendiente'],
                // Salario fijo con topes fijos: la comision por producto se ve
                // encima de los topes en el desglose.
                'sells_products' => true,
            ],
            [
                'name' => 'Valentina Suárez',
                'email' => 'valentina@aroma.test',
                'profile' => [
                    'type' => CompensationType::Fixed,
                    'base_salary' => 1_300_000,
                    'tier_type' => CommissionType::Percent,
                    'tiers' => [[12_000_000, 3]],
                ],
                // El ciclo del medio vendio 15,5 millones: 3% sobre los 3,5
                // de excedente son los $105.000 que se le adelantaron.
                'sales' => [13_000_000, 15_500_000, 11_200_000, 9_400_000],
                'cycles' => ['pagado', 'ajustado', 'pendiente'],
                // Salario fijo con tope porcentual: la comision por producto
                // se ve encima de la linea del excedente en el desglose.
                'sells_products' => true,
            ],
            [
                'name' => 'Daniela Pérez',
                'email' => 'daniela@aroma.test',
                'profile' => [
                    'type' => CompensationType::Commission,
                    'commission_rate' => 10,
                ],
                'sales' => [8_900_000, 11_300_000, 10_750_000, 4_100_000],
                // Anular devuelve el ciclo a pendiente, que es justo lo que
                // hay que poder ver sin tener que anular uno a mano.
                'cycles' => ['pagado', 'pagado', 'anulado'],
            ],
            [
                'name' => 'Mateo Ríos',
                'email' => 'mateo@aroma.test',
                // Salario fijo sin topes y con el widget apagado solo para
                // el: sirve para probar el interruptor por vendedor contra el
                // general de Ajustes.
                'profile' => [
                    'type' => CompensationType::Fixed,
                    'base_salary' => 1_200_000,
                    'shows_widget' => false,
                ],
                'sales' => [3_200_000, 2_800_000, 3_500_000, 1_900_000],
                'cycles' => ['pagado', 'pendiente', 'pendiente'],
            ],
            [
                'name' => 'Julián Ortiz',
                'email' => 'julian@aroma.test',
                // Vende, pero no tiene esquema: la pantalla lo marca "Sin
                // configurar" y no ofrece liquidarlo.
                'profile' => null,
                'sales' => [7_100_000, 6_400_000, 8_050_000, 3_300_000],
                'cycles' => [],
            ],
            [
                'name' => 'Laura Cárdenas',
                'email' => 'laura@aroma.test',
                // Llevaba meses vendiendo y apenas ahora la configuraron: el
                // esquema se escribe en el mes en curso, asi que solo rige
                // desde el ultimo ciclo cerrado. Los dos anteriores salen
                // "Antes del esquema", que es el caso normal de estrenar la
                // nomina sobre un POS que ya llevaba tiempo andando.
                'profile' => [
                    'type' => CompensationType::Commission,
                    'commission_rate' => 7,
                ],
                'configured' => self::HISTORY,
                'sales' => [6_800_000, 7_400_000, 6_950_000, 2_700_000],
                'cycles' => ['pendiente', 'pendiente', 'pendiente'],
            ],
            [
                'name' => 'Sebastián Guzmán',
                'email' => 'sebastian@aroma.test',
                // Renuncio: quedo inactivo y su ultima venta fue dos ciclos
                // atras. El ultimo ciclo cerrado y el mes en curso ya no son
                // suyos, y la pantalla los marca "Sin actividad" en vez de
                // seguir cobrandoselos al empleador todos los meses.
                'profile' => [
                    'type' => CompensationType::Fixed,
                    'base_salary' => 1_250_000,
                ],
                'is_active' => false,
                'sales' => [5_600_000, 6_100_000, 0, 0],
                'cycles' => ['pagado', 'pendiente', 'pendiente'],
            ],
        ];
    }
}
