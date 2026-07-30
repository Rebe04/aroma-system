<?php

use App\Actions\OpenShift;
use App\Models\Branch;
use App\Models\Category;
use App\Models\InventoryItem;
use App\Models\PaymentMethod;
use App\Models\Perfume;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\Supply;
use App\Models\SupplyInventoryItem;
use App\Models\User;
use Carbon\CarbonImmutable;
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

/**
 * Una venta del vendedor en la fecha dada.
 *
 * Fija el turno al mismo vendedor a proposito: SaleFactory crea un
 * Shift::factory() propio y UserFactory nace con rol Vendedor, asi que
 * dejarlo por defecto sembraria un vendedor fantasma que despues aparece
 * en la nomina y corre las filas de sitio.
 *
 * El turno nace cerrado porque shifts tiene un indice unico parcial que
 * admite un solo turno abierto por vendedor, y una prueba que siembre dos
 * ventas de la misma persona reventaria contra el.
 *
 * El turno tambien abre en el mismo instante que la venta: el valor por
 * defecto de la fabrica es "ahora", que bajo travelTo() cae siempre en el
 * instante de la prueba y no en el ciclo que esta sembrando. WorkTrail lee
 * opened_at del turno, asi que dejarlo en su valor por defecto contaminaria
 * el rastro con un ultimo ciclo que no es el que la prueba pidio.
 *
 * Y cierra unas horas despues de abrir, por lo mismo pero al reves: el
 * closed() de la fabrica cierra en el "ahora" congelado por travelTo(). Hoy
 * ninguna prueba lo dispara porque la fecha mas tardia que se siembra es
 * anterior a ese reloj, pero el dia que alguien siembre un ciclo igual o
 * posterior el turno quedaria cerrado antes de abrir, y la migracion de
 * shifts no tiene ningun CHECK que lo impida.
 */
function sellerSale(User $seller, float $subtotal, string $createdAt): void
{
    Sale::factory()->create([
        'user_id' => $seller->id,
        'shift_id' => Shift::factory()->closed()->for($seller)->state([
            'opened_at' => $createdAt,
            'closed_at' => CarbonImmutable::parse($createdAt)->addHours(8),
        ]),
        'subtotal' => $subtotal,
        'created_at' => $createdAt,
    ]);
}

/**
 * Rastro de trabajo del vendedor en el ciclo dado, sin importar el monto.
 *
 * Desde que la nomina solo reclama meses con rastro, casi toda prueba que
 * espere una deuda necesita sembrar uno, y el monto rara vez importa. La
 * fecha cae a mitad de mes para que ningun huso la corra de ciclo.
 */
function workedIn(User $seller, string $cycle): void
{
    sellerSale($seller, 100000, "{$cycle}-15 15:00:00");
}

/**
 * El montaje minimo para vender: sucursal, vendedor con turno abierto, dos
 * categorias con sus perfumes, dos envases (uno gratis y uno de lujo), el
 * alcohol y la feromona designados, y stock de todo en la sucursal.
 *
 * Vive aqui y no en RegisterSaleTest porque la consumen tres archivos de
 * prueba mas. Con --parallel cada archivo puede caer en un proceso PHP
 * distinto, y una funcion declarada en un archivo de prueba no existe en el
 * proceso del vecino: por eso fallaba con "Call to undefined function".
 *
 * @return array{branch: Branch, user: User, perfumeD: Perfume, perfumeN: Perfume, free: Supply, luxury: Supply, alcohol: Supply, pheromone: Supply}
 */
function saleFixture(): array
{
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['branch_id' => $branch->id]);
    app(OpenShift::class)->handle($user, 1000);

    $disenador = Category::create(['name' => 'Diseñador', 'price_per_oz' => 20]);
    $nicho = Category::create(['name' => 'Nicho', 'price_per_oz' => 30]);
    $perfumeD = Perfume::factory()->create(['category_id' => $disenador->id]);
    $perfumeN = Perfume::factory()->create(['category_id' => $nicho->id]);

    $free = Supply::factory()->container(100, 0)->create();
    $luxury = Supply::factory()->container(100, 1500)->create();
    $alcohol = Supply::factory()->alcohol()->create(); // litros
    $pheromone = Supply::factory()->pheromone()->create(); // gotas

    Setting::set('pheromone_price_per_drop', '500');
    Setting::set('alcohol_supply_id', (string) $alcohol->id);
    Setting::set('pheromone_supply_id', (string) $pheromone->id);

    InventoryItem::factory()->create(['branch_id' => $branch->id, 'perfume_id' => $perfumeD->id, 'quantity_oz' => 5]);
    InventoryItem::factory()->create(['branch_id' => $branch->id, 'perfume_id' => $perfumeN->id, 'quantity_oz' => 5]);
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $free->id, 'quantity' => 10]);
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $luxury->id, 'quantity' => 10]);
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $alcohol->id, 'quantity' => 5]);
    SupplyInventoryItem::factory()->create(['branch_id' => $branch->id, 'supply_id' => $pheromone->id, 'quantity' => 100]);

    return compact('branch', 'user', 'perfumeD', 'perfumeN', 'free', 'luxury', 'alcohol', 'pheromone');
}
