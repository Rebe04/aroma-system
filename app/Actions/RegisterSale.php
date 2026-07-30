<?php

namespace App\Actions;

use App\Enums\OunceSource;
use App\Enums\SupplyUnit;
use App\Models\InventoryItem;
use App\Models\InventoryLog;
use App\Models\PaymentMethod;
use App\Models\Perfume;
use App\Models\Product;
use App\Models\ProductInventoryItem;
use App\Models\ProductInventoryLog;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
use App\Models\SupplyInventoryLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class RegisterSale
{
    public const OZ_IN_ML = 29.5735;

    /**
     * Register a sale and deduct every stock it consumes in one atomic
     * transaction. Nothing blocks on shortage: stock may go negative and the
     * offending components are returned so the POS can nudge a restock.
     *
     * @param  array<int, array{container_id:int, perfume_id:int, ounces:float, pheromone_drops:int}>  $lines
     * @param  array<int, array{product_id:int, quantity:int}>  $productLines
     * @param  array<int, array{payment_method_id:int, amount:float, reference?:?string}>  $payments
     * @return array{sale: Sale, shortages: array<int, string>}
     *
     * @throws ValidationException if the cart is empty, the payments do not
     *                             add up to the subtotal, a required
     *                             reference is missing, an unknown payment
     *                             method slips through, or no payment is
     *                             given.
     */
    public function handle(User $actor, array $lines, array $productLines, array $payments, OunceSource $source = OunceSource::Manual): array
    {
        // Un llamado directo (DemoSeeder, pruebas) no pasa por
        // StoreSaleRequest::after(). Mismo razonamiento que el guardia de
        // $payments en resolvePayments(): sin esto, un carrito vacio deja
        // pasar en silencio una venta de cero pesos sin una sola linea.
        if ($lines === [] && $productLines === []) {
            throw ValidationException::withMessages([
                'items' => 'Agrega al menos un ítem a la venta.',
            ]);
        }

        return DB::transaction(function () use ($actor, $lines, $productLines, $payments, $source) {
            $shift = Shift::query()
                ->where('user_id', $actor->id)
                ->whereNull('closed_at')
                ->lockForUpdate()
                ->firstOrFail();

            $branchId = $shift->branch_id;

            $perfumes = Perfume::query()->with('category')
                ->whereIn('id', collect($lines)->pluck('perfume_id')->unique())
                ->get()->keyBy('id');
            $containers = Supply::query()
                ->whereIn('id', collect($lines)->pluck('container_id')->unique())
                ->get()->keyBy('id');
            $dropPrice = (float) Setting::get('pheromone_price_per_drop', '0');
            $products = Product::query()
                ->whereIn('id', collect($productLines)->pluck('product_id')->unique())
                ->get()->keyBy('id');

            $itemsData = [];
            $productItemsData = [];
            $total = 0.0;
            $fillMl = 0.0;
            $totalDrops = 0;
            $ozByPerfume = [];
            $unitsByContainer = [];
            $unitsByProduct = [];

            foreach ($lines as $line) {
                $perfume = $perfumes[$line['perfume_id']];
                $container = $containers[$line['container_id']];
                $ounces = round((float) $line['ounces'], 2);
                $drops = (int) $line['pheromone_drops'];

                $pricePerOz = (float) ($perfume->category?->price_per_oz ?? 0);
                $containerPrice = (float) ($container->price ?? 0);
                $lineTotal = round($ounces * $pricePerOz + $containerPrice + $drops * $dropPrice, 2);

                $total += $lineTotal;
                $totalDrops += $drops;
                $fillMl += max(0, (float) $container->capacity_ml - $ounces * self::OZ_IN_ML);
                $ozByPerfume[$perfume->id] = ($ozByPerfume[$perfume->id] ?? 0) + $ounces;
                $unitsByContainer[$container->id] = ($unitsByContainer[$container->id] ?? 0) + 1;

                $itemsData[] = [
                    'container_id' => $container->id,
                    'perfume_id' => $perfume->id,
                    'ounces' => $ounces,
                    'pheromone_drops' => $drops,
                    'price_per_oz' => $pricePerOz,
                    'container_price' => $containerPrice,
                    'pheromone_price_per_drop' => $dropPrice,
                    'line_total' => $lineTotal,
                    'ounce_source' => $source->value,
                ];
            }

            foreach ($productLines as $line) {
                $product = $products[$line['product_id']];
                $quantity = (int) $line['quantity'];
                // El precio lo pone el servidor: el cliente dice que producto
                // y cuantas unidades, nunca a cuanto.
                $unitPrice = (float) $product->price;
                $lineTotal = round($quantity * $unitPrice, 2);

                $total += $lineTotal;
                $unitsByProduct[$product->id] = ($unitsByProduct[$product->id] ?? 0) + $quantity;

                $productItemsData[] = [
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    // La comision se congela junto con el precio: subirla
                    // manana en el catalogo no puede reescribir la nomina de
                    // un mes ya trabajado.
                    'commission_per_unit' => (float) $product->commission_per_unit,
                    'line_total' => $lineTotal,
                ];
            }

            $subtotal = round($total, 2);
            [$paymentsData, $surchargeTotal] = $this->resolvePayments($payments, $subtotal);

            $sale = Sale::create([
                'shift_id' => $shift->id,
                'user_id' => $actor->id,
                'branch_id' => $branchId,
                'subtotal' => $subtotal,
                'surcharge_total' => $surchargeTotal,
                'total' => round($subtotal + $surchargeTotal, 2),
            ]);
            $sale->items()->createMany($itemsData);
            $sale->productItems()->createMany($productItemsData);
            $sale->payments()->createMany($paymentsData);

            $shortages = [];

            // Lock rows in a deterministic order (ascending id) across all three
            // maps. $ozByPerfume/$unitsByContainer/$unitsByProduct are keyed in
            // cart order, which varies per sale; two concurrent sales touching
            // the same rows in opposite order would take their SELECT ... FOR
            // UPDATE locks in opposite order too, and on a real lock manager
            // (Postgres) that is a classic ABBA deadlock. Sorting by key first
            // makes every transaction acquire locks low-id-first, so they queue
            // instead of deadlocking.
            ksort($ozByPerfume);
            ksort($unitsByContainer);
            ksort($unitsByProduct);

            // Extracts (oz).
            foreach ($ozByPerfume as $perfumeId => $oz) {
                $item = InventoryItem::query()
                    ->where('branch_id', $branchId)->where('perfume_id', $perfumeId)
                    ->lockForUpdate()->first()
                    ?? InventoryItem::create(['branch_id' => $branchId, 'perfume_id' => $perfumeId, 'quantity_oz' => 0]);
                $before = (float) $item->quantity_oz;
                $after = round($before - $oz, 2);
                $item->update(['quantity_oz' => $after]);
                InventoryLog::create([
                    'inventory_item_id' => $item->id,
                    'user_id' => $actor->id,
                    'quantity_before' => $before,
                    'quantity_after' => $after,
                    'note' => "Venta {$sale->uuid}",
                ]);
                if ($after <= 0) {
                    $shortages[] = $perfumes[$perfumeId]->name;
                }
            }

            // Containers (units).
            foreach ($unitsByContainer as $containerId => $units) {
                $after = $this->deductSupply($branchId, $containerId, $units, $actor->id, "Venta {$sale->uuid}");
                if ($after <= 0) {
                    $shortages[] = $containers[$containerId]->name;
                }
            }

            // Products (units). Un producto terminado se vende entero: no
            // consume envase, ni alcohol, ni feromonas, asi que este bucle no
            // alimenta $fillMl ni $totalDrops.
            foreach ($unitsByProduct as $productId => $units) {
                $item = ProductInventoryItem::query()
                    ->where('branch_id', $branchId)->where('product_id', $productId)
                    ->lockForUpdate()->first()
                    ?? ProductInventoryItem::create(['branch_id' => $branchId, 'product_id' => $productId, 'quantity' => 0]);
                $before = (int) $item->quantity;
                $after = $before - $units;
                $item->update(['quantity' => $after]);
                ProductInventoryLog::create([
                    'product_inventory_item_id' => $item->id,
                    'user_id' => $actor->id,
                    'quantity_before' => $before,
                    'quantity_after' => $after,
                    'note' => "Venta {$sale->uuid}",
                ]);
                if ($after <= 0) {
                    $shortages[] = $products[$productId]->name;
                }
            }

            // Alcohol (fill volume, converted to the supply's unit). A designated
            // supply measured in anything but liters/ml has no sane conversion, so
            // the deduction is skipped rather than guessed — but silently is not
            // acceptable ("never blocks" must not mean "never tells anyone"), so a
            // mismatch is logged loudly instead.
            $alcoholId = Setting::get('alcohol_supply_id');
            if ($alcoholId !== null && $fillMl > 0) {
                $alcohol = Supply::find((int) $alcoholId);
                if ($alcohol !== null) {
                    $amount = match ($alcohol->unit) {
                        SupplyUnit::Liter => round($fillMl / 1000, 3),
                        SupplyUnit::Milliliter => round($fillMl, 3),
                        default => null,
                    };
                    if ($amount !== null) {
                        $after = $this->deductSupply($branchId, $alcohol->id, $amount, $actor->id, "Relleno venta {$sale->uuid}");
                        if ($after <= 0) {
                            $shortages[] = $alcohol->name;
                        }
                    } else {
                        Log::warning("El insumo de alcohol designado (id {$alcohol->id}) tiene unidad '{$alcohol->unit->value}'; no se registró el consumo de alcohol de la venta {$sale->uuid}.");
                    }
                } else {
                    Log::warning("El insumo de alcohol designado en Setting 'alcohol_supply_id' (id {$alcoholId}) ya no existe; no se registró el consumo de alcohol de la venta {$sale->uuid}.");
                }
            }

            // Pheromone (drops, 1:1). Only valid when the designated supply is
            // measured in drops — deducting drop counts from a supply measured in
            // ml/g/units would mis-scale the stock, so a mismatch is skipped and
            // logged loudly, mirroring the alcohol path above.
            $pheromoneId = Setting::get('pheromone_supply_id');
            if ($pheromoneId !== null && $totalDrops > 0) {
                $pheromone = Supply::find((int) $pheromoneId);
                if ($pheromone !== null) {
                    if ($pheromone->unit === SupplyUnit::Drop) {
                        $after = $this->deductSupply($branchId, $pheromone->id, $totalDrops, $actor->id, "Feromonas venta {$sale->uuid}");
                        if ($after <= 0) {
                            $shortages[] = $pheromone->name;
                        }
                    } else {
                        Log::warning("El insumo de feromona designado (id {$pheromone->id}) tiene unidad '{$pheromone->unit->value}'; no se registró el consumo de feromona de la venta {$sale->uuid}.");
                    }
                } else {
                    Log::warning("El insumo de feromona designado en Setting 'pheromone_supply_id' (id {$pheromoneId}) ya no existe; no se registró el consumo de feromona de la venta {$sale->uuid}.");
                }
            }

            return ['sale' => $sale->load('items', 'productItems', 'payments'), 'shortages' => array_values(array_unique($shortages))];
        });
    }

    /**
     * Valida las lineas de pago contra el subtotal que calculo el servidor y
     * congela el recargo de cada una.
     *
     * @param  array<int, array{payment_method_id:int, amount:float, reference?:?string}>  $payments
     * @return array{0: array<int, array<string, mixed>>, 1: float}
     *
     * @throws ValidationException
     */
    private function resolvePayments(array $payments, float $subtotal): array
    {
        // Un llamado directo (DemoSeeder, pruebas) no pasa por
        // StoreSaleRequest::payments.required — sin este guardia, un arreglo
        // vacio deja pasar en silencio la venta sin pagos que el argumento
        // obligatorio de handle() existe justamente para impedir.
        if ($payments === []) {
            throw ValidationException::withMessages([
                'payments' => 'Elige al menos un medio de pago.',
            ]);
        }

        $methods = PaymentMethod::query()
            ->whereIn('id', array_unique(array_map(fn (array $p): int => (int) $p['payment_method_id'], $payments)))
            ->get()->keyBy('id');

        $paid = 0.0;
        $surchargeTotal = 0.0;
        $data = [];

        foreach ($payments as $payment) {
            $method = $methods->get((int) $payment['payment_method_id']);

            // Alcanzable solo desde un llamado directo: StoreSaleRequest ya
            // exige que el medio exista y este activo. Sin este guardia, un
            // id inexistente (p. ej. tras renombrar un medio en DemoSeeder o
            // una prueba) devuelve null aqui y $method->surchargeOn() falla
            // con un error fatal en vez de este ValidationException limpio.
            if ($method === null) {
                throw ValidationException::withMessages([
                    'payments' => 'El medio de pago seleccionado no está disponible.',
                ]);
            }

            $amount = round((float) $payment['amount'], 2);
            $reference = trim((string) ($payment['reference'] ?? ''));

            if ($method->reference_required && $reference === '') {
                throw ValidationException::withMessages([
                    'payments' => "El medio de pago {$method->name} exige el número de recibo.",
                ]);
            }

            $surcharge = $method->surchargeOn($amount);
            $paid = round($paid + $amount, 2);
            $surchargeTotal = round($surchargeTotal + $surcharge, 2);

            $data[] = [
                'payment_method_id' => $method->id,
                'amount' => $amount,
                // El tipo y el valor se guardan junto al resultado: reimprimir
                // la tirilla de una venta vieja tiene que poder explicar de
                // donde salio el recargo, aunque la tasa ya haya cambiado.
                'surcharge_type' => $method->surcharge_type?->value,
                'surcharge_value' => $method->surcharge_type === null ? null : $method->surcharge_value,
                'surcharge_amount' => $surcharge,
                // Un recibo en un medio que no los pide es basura: se descarta
                // en vez de guardarse donde nadie lo va a mirar.
                'reference' => $method->collects_reference && $reference !== '' ? $reference : null,
            ];
        }

        // El cliente dice cuanto cobro; el servidor decide cuanto vale la
        // venta. Si un precio se movio mientras el POS estaba abierto los dos
        // numeros dejan de coincidir, y un pago mal registrado que nadie nota
        // hasta el arqueo es peor que un error visible.
        if (abs($paid - $subtotal) >= 0.005) {
            // Un desajuste de un centavo entre el subtotal del cliente y el
            // del servidor (p. ej. un round(x, 2) que cae distinto justo en
            // un borde de medio centavo) deja al cajero con un monto
            // precargado que el servidor nunca va a aceptar. Sin la cifra
            // exacta aqui no tiene como corregirlo a mano.
            $subtotalFormatted = number_format($subtotal, 2, '.', '');

            throw ValidationException::withMessages([
                'payments' => "El total de los pagos no coincide con el de la venta (\${$subtotalFormatted}). Vuelve a abrir el cobro.",
            ]);
        }

        return [$data, $surchargeTotal];
    }

    private function deductSupply(int $branchId, int $supplyId, float $amount, int $actorId, string $note): float
    {
        $item = SupplyInventoryItem::query()
            ->where('branch_id', $branchId)->where('supply_id', $supplyId)
            ->lockForUpdate()->first()
            ?? SupplyInventoryItem::create(['branch_id' => $branchId, 'supply_id' => $supplyId, 'quantity' => 0]);
        $before = (float) $item->quantity;
        $after = round($before - $amount, 3);
        $item->update(['quantity' => $after]);
        SupplyInventoryLog::create([
            'supply_inventory_item_id' => $item->id,
            'user_id' => $actorId,
            'quantity_before' => $before,
            'quantity_after' => $after,
            'note' => $note,
        ]);

        return $after;
    }
}
