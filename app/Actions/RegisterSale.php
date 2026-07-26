<?php

namespace App\Actions;

use App\Enums\OunceSource;
use App\Enums\SupplyUnit;
use App\Models\InventoryItem;
use App\Models\InventoryLog;
use App\Models\Perfume;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
use App\Models\SupplyInventoryLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RegisterSale
{
    public const OZ_IN_ML = 29.5735;

    /**
     * Register a sale and deduct every stock it consumes in one atomic
     * transaction. Nothing blocks on shortage: stock may go negative and the
     * offending components are returned so the POS can nudge a restock.
     *
     * @param  array<int, array{container_id:int, perfume_id:int, ounces:float, pheromone_drops:int}>  $lines
     * @return array{sale: Sale, shortages: array<int, string>}
     */
    public function handle(User $actor, array $lines, OunceSource $source = OunceSource::Manual): array
    {
        return DB::transaction(function () use ($actor, $lines, $source) {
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

            $itemsData = [];
            $total = 0.0;
            $fillMl = 0.0;
            $totalDrops = 0;
            $ozByPerfume = [];
            $unitsByContainer = [];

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

            $sale = Sale::create([
                'shift_id' => $shift->id,
                'user_id' => $actor->id,
                'branch_id' => $branchId,
                'total' => round($total, 2),
            ]);
            $sale->items()->createMany($itemsData);

            $shortages = [];

            // Lock rows in a deterministic order (ascending id) across both maps.
            // $ozByPerfume/$unitsByContainer are keyed in cart order, which varies
            // per sale; two concurrent sales touching the same rows in opposite
            // order would take their SELECT ... FOR UPDATE locks in opposite order
            // too, and on a real lock manager (Postgres) that is a classic ABBA
            // deadlock. Sorting by key first makes every transaction acquire locks
            // low-id-first, so they queue instead of deadlocking.
            ksort($ozByPerfume);
            ksort($unitsByContainer);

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

            return ['sale' => $sale->load('items'), 'shortages' => array_values(array_unique($shortages))];
        });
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
