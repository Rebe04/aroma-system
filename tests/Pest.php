<?php

use App\Models\PaymentMethod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function (): void {
        // Feature tests render resources/views/app.blade.php via assertInertia(), and its
        // @vite directive needs a build manifest that only exists after `npm run build`
        // (Task 7). withoutVite() stubs that manifest so Blade can render in tests without
        // a real frontend build — it is test infrastructure, not a workaround for a broken
        // build, and every Feature test needs it until the frontend is built.
        $this->withoutVite();
    })
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Una unica linea de pago en efectivo, usando el medio que siembra la
 * migracion. La mayoria de las pruebas solo necesita "se pago todo en
 * efectivo"; esto evita repetir la consulta en cada llamada a RegisterSale.
 *
 * @return array<int, array{payment_method_id: int, amount: float}>
 */
function cashPayment(float $amount): array
{
    return [[
        'payment_method_id' => PaymentMethod::where('name', 'Efectivo')->value('id'),
        'amount' => $amount,
    ]];
}

/**
 * Compara un monto de una prop de Inertia sin depender del tipo.
 *
 * AssertableInertia reconstruye la pagina con json_encode/json_decode sin
 * JSON_PRESERVE_ZERO_FRACTION, asi que un float sin centavos (15000000.0)
 * vuelve como int y where() lo compara con assertSame. La holgura de medio
 * centavo es el mismo criterio que usa RegisterSale para cuadrar pagos.
 */
function money(float $expected): Closure
{
    return fn ($actual): bool => abs((float) $actual - $expected) < 0.005;
}
