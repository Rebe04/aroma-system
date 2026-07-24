<?php

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * Set an env var for the duration of a single seeder run and restore the
 * previous value afterwards, so tests never leak state into one another.
 */
function withEnv(array $values, Closure $callback): mixed
{
    $previous = [];

    foreach ($values as $key => $value) {
        $previous[$key] = getenv($key);

        putenv("{$key}={$value}");
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }

    try {
        return $callback();
    } finally {
        foreach ($previous as $key => $value) {
            if ($value === false) {
                putenv($key);
                unset($_ENV[$key], $_SERVER[$key]);
            } else {
                putenv("{$key}={$value}");
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
            }
        }
    }
}

test('seeder aborts and creates no user when SUPERADMIN_PASSWORD is missing', function () {
    withEnv(['SUPERADMIN_PASSWORD' => ''], function () {
        $this->seed(UserSeeder::class);
    });

    expect(User::query()->count())->toBe(0);
});

test('seeder creates the superadmin from environment variables when SUPERADMIN_PASSWORD is set', function () {
    withEnv([
        'SUPERADMIN_NAME' => 'Ana Superadmin',
        'SUPERADMIN_EMAIL' => 'ana@aroma.test',
        'SUPERADMIN_PASSWORD' => 'a-very-strong-password',
    ], function () {
        $this->seed(UserSeeder::class);
    });

    $superadmin = User::query()->where('email', 'ana@aroma.test')->first();

    expect($superadmin)->not->toBeNull()
        ->and($superadmin->name)->toBe('Ana Superadmin')
        ->and($superadmin->role)->toBe(Role::Superadmin)
        ->and($superadmin->is_active)->toBeTrue()
        ->and($superadmin->email_verified_at)->not->toBeNull()
        ->and(Hash::check('a-very-strong-password', $superadmin->password))->toBeTrue();
});

test('seeder is idempotent for the superadmin account', function () {
    withEnv([
        'SUPERADMIN_EMAIL' => 'ana@aroma.test',
        'SUPERADMIN_PASSWORD' => 'a-very-strong-password',
    ], function () {
        $this->seed(UserSeeder::class);
        $this->seed(UserSeeder::class);
    });

    expect(User::query()->where('email', 'ana@aroma.test')->count())->toBe(1);
});
