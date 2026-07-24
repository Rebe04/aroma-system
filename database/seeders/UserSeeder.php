<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $password = env('SUPERADMIN_PASSWORD');

        if (blank($password)) {
            $this->command->error(
                'Falta SUPERADMIN_PASSWORD en el archivo .env. '
                .'Definila antes de sembrar: sembrar una contraseña conocida '
                .'dejaría la cuenta con más privilegios abierta a cualquiera.'
            );

            return;
        }

        User::updateOrCreate(
            ['email' => env('SUPERADMIN_EMAIL', 'superadmin@aroma.test')],
            [
                'name' => env('SUPERADMIN_NAME', 'Superadmin'),
                'password' => $password,
                'role' => Role::Superadmin,
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );

        $this->command->info('Superadmin listo.');

        if (! app()->environment('local')) {
            return;
        }

        User::factory()->admin()->create([
            'name' => 'Admin de prueba',
            'email' => 'admin@aroma.test',
        ]);

        User::factory()->vendedor()->create([
            'name' => 'Vendedor de prueba',
            'email' => 'vendedor@aroma.test',
        ]);

        $this->command->info('Usuarios de ejemplo creados (contraseña: password).');
    }
}
