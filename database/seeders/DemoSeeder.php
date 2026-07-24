<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\Perfume;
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

        $perfumes = collect([
            'Vainilla Noir', 'Ámbar Real', 'Sándalo Místico',
            'Cítrico Fresh', 'Oud Intenso', 'Rosa Absoluta',
        ])->map(fn (string $name) => Perfume::factory()->create(['name' => $name]));

        // Stock the first branch with a few extracts so the Stock screen and
        // movement log have something to show out of the box.
        foreach ($perfumes->take(4) as $perfume) {
            InventoryItem::factory()->create([
                'branch_id' => $branches->first()->id,
                'perfume_id' => $perfume->id,
                'quantity_oz' => fake()->randomFloat(2, 5, 60),
            ]);
        }
    }
}
