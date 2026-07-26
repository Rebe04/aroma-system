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

            // Alcohol (fill volume, converted to the supply's unit).
            $alcoholId = Setting::get('alcohol_supply_id');
            if ($alcoholId !== null && $fillMl > 0) {
                $alcohol = Supply::find((int) $alcoholId);
                $amount = $alcohol === null ? null : match ($alcohol->unit) {
                    SupplyUnit::Liter => round($fillMl / 1000, 3),
                    SupplyUnit::Milliliter => round($fillMl, 3),
                    default => null,
                };
                if ($alcohol !== null && $amount !== null) {
                    $after = $this->deductSupply($branchId, $alcohol->id, $amount, $actor->id, "Relleno venta {$sale->uuid}");
                    if ($after <= 0) {
                        $shortages[] = $alcohol->name;
                    }
                }
            }

            // Pheromone (drops, 1:1).
            $pheromoneId = Setting::get('pheromone_supply_id');
            if ($pheromoneId !== null && $totalDrops > 0) {
                $pheromone = Supply::find((int) $pheromoneId);
                if ($pheromone !== null) {
                    $after = $this->deductSupply($branchId, $pheromone->id, $totalDrops, $actor->id, "Feromonas venta {$sale->uuid}");
                    if ($after <= 0) {
                        $shortages[] = $pheromone->name;
                    }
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
