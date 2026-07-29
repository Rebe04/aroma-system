<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Se corre despues de crear la aplicacion y antes de que arranquen los
     * traits, o sea antes del migrate:fresh de RefreshDatabase.
     *
     * Un config cacheado le gana a los <env> de phpunit.xml: despues de un
     * "php artisan optimize" la suite apunta a la base de desarrollo y
     * RefreshDatabase la vacia sin preguntar. Ya paso una vez y no hay
     * deshacer, asi que aqui se para en seco.
     */
    protected function refreshApplication(): void
    {
        parent::refreshApplication();

        $connection = config('database.default');
        $database = config("database.connections.{$connection}.database");

        if ($database !== ':memory:') {
            throw new RuntimeException(
                "Las pruebas apuntan a la base '{$database}' por la conexion '{$connection}', "
                .'no a SQLite en memoria. Corre "php artisan config:clear" antes de seguir: '
                .'con este config, RefreshDatabase borraria esa base con un migrate:fresh.'
            );
        }
    }
}
