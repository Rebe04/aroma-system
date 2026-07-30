<?php

namespace Database\Seeders;

use App\Actions\OpenShift;
use App\Actions\RegisterSale;
use App\Enums\SupplyUnit;
use App\Models\Branch;
use App\Models\Category;
use App\Models\InventoryItem;
use App\Models\PaymentMethod;
use App\Models\Perfume;
use App\Models\Setting;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $branches = collect(['Centro', 'Norte', 'Shopping'])
            ->map(fn (string $name) => Branch::factory()->create(['name' => "Sucursal {$name}"]));

        // Give the local sample accounts a home branch so restock flows work.
        User::where('email', 'admin@aroma.test')->update(['branch_id' => $branches->first()->id]);
        User::where('email', 'vendedor@aroma.test')->update(['branch_id' => $branches->first()->id]);

        $disenador = Category::create(['name' => 'Diseñador', 'price_per_oz' => 20]);
        $nicho = Category::create(['name' => 'Nicho', 'price_per_oz' => 35]);

        // Assign each demo perfume a category up front (alternating) so the
        // PerfumeFactory default never fires and creates a throwaway category.
        $perfumes = collect([
            'Vainilla Noir', 'Ámbar Real', 'Sándalo Místico',
            'Cítrico Fresh', 'Oud Intenso', 'Rosa Absoluta',
        ])->map(fn (string $name, int $i) => Perfume::factory()->create([
            'name' => $name,
            'category_id' => $i % 2 === 0 ? $disenador->id : $nicho->id,
        ]));

        // Stock the first branch with a few extracts so the Stock screen and
        // movement log have something to show out of the box.
        foreach ($perfumes->take(4) as $perfume) {
            InventoryItem::factory()->create([
                'branch_id' => $branches->first()->id,
                'perfume_id' => $perfume->id,
                'quantity_oz' => fake()->randomFloat(2, 5, 60),
            ]);
        }

        $env60 = Supply::factory()->container(60, 0)->create(['name' => 'Envase 60ml']);
        $env100 = Supply::factory()->container(100, 0)->create(['name' => 'Envase 100ml']);
        $envLujo = Supply::factory()->container(100, 1800)->create(['name' => 'Envase Lujo 100ml']);
        $alcohol = Supply::factory()->alcohol()->create(['name' => 'Alcohol etílico', 'unit' => SupplyUnit::Liter]);
        $feromona = Supply::factory()->pheromone()->create(['name' => 'Feromona Attract', 'unit' => SupplyUnit::Drop]);

        Setting::set('pheromone_price_per_drop', '500');
        Setting::set('alcohol_supply_id', (string) $alcohol->id);
        Setting::set('pheromone_supply_id', (string) $feromona->id);

        $branch = $branches->first();
        foreach ([[$env60, 40], [$env100, 30], [$envLujo, 8], [$alcohol, 20], [$feromona, 500]] as [$supply, $qty]) {
            SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $supply->id, 'quantity' => $qty]);
        }

        // A demo vendor with an open shift and a couple of sample sales.
        $vendedor = User::where('email', 'vendedor@aroma.test')->first();
        if ($vendedor !== null) {
            $efectivo = PaymentMethod::where('name', 'Efectivo')->value('id');
            $datafono = PaymentMethod::where('name', 'Datáfono')->value('id');

            app(OpenShift::class)->handle($vendedor, 5000);

            // 2 oz * $20/oz (Diseñador) + envase gratis = 40
            app(RegisterSale::class)->handle($vendedor, [
                ['container_id' => $env100->id, 'perfume_id' => $perfumes->first()->id, 'ounces' => 2, 'pheromone_drops' => 0],
            ], [], [
                ['payment_method_id' => $efectivo, 'amount' => 40],
            ]);

            // 1.5 oz * $35/oz (Nicho) + $1.800 envase + 3 gotas * $500 = 3.352,50
            app(RegisterSale::class)->handle($vendedor, [
                ['container_id' => $envLujo->id, 'perfume_id' => $perfumes->get(1)->id, 'ounces' => 1.5, 'pheromone_drops' => 3],
            ], [], [
                ['payment_method_id' => $efectivo, 'amount' => 1352.50],
                ['payment_method_id' => $datafono, 'amount' => 2000, 'reference' => '004512'],
            ]);
        }
    }
}
