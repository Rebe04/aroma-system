<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(UserSeeder::class);

        if (app()->environment('local')) {
            $this->call(DemoSeeder::class);

            // Despues de DemoSeeder: reparte a sus vendedores entre las
            // sucursales que aquel crea.
            $this->call(PayrollDemoSeeder::class);
        }
    }
}
