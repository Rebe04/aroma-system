<?php

use App\Enums\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\Branding;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

// Setting::$memo es una cache estatica de vida de proceso que el rollback
// de RefreshDatabase no toca. Este archivo escribe ajustes por el
// controlador, asi que hay que limpiarla para no filtrar valores viejos a
// la prueba que corra despues en el mismo proceso.
afterEach(function (): void {
    (new ReflectionProperty(Setting::class, 'memo'))->setValue(null, null);
});

beforeEach(function (): void {
    Storage::fake('public');
    $this->admin = User::factory()->create(['role' => Role::Admin]);
});

/** El payload minimo que el formulario de ajustes ya exigia antes de esta fase. */
function settingsPayload(array $extra = []): array
{
    return [...['pheromone_price_per_drop' => 500], ...$extra];
}

it('saves the business name and nit', function () {
    $this->actingAs($this->admin)
        ->patch(route('settings.update'), settingsPayload([
            'business_name' => 'Perfumería Aroma',
            'business_nit' => '901.234.567-8',
        ]))->assertRedirect();

    expect(Setting::get('business_name'))->toBe('Perfumería Aroma')
        ->and(Setting::get('business_nit'))->toBe('901.234.567-8');
});

it('stores an uploaded logo on the public disk', function () {
    $this->actingAs($this->admin)
        ->patch(route('settings.update'), settingsPayload([
            'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
        ]))->assertRedirect();

    $path = Setting::get('business_logo_path');

    expect($path)->toStartWith('branding/');
    Storage::disk('public')->assertExists($path);
});

it('deletes the old logo when it is replaced', function () {
    $this->actingAs($this->admin)
        ->patch(route('settings.update'), settingsPayload(['logo' => UploadedFile::fake()->image('uno.png')]));

    $first = Setting::get('business_logo_path');
    (new ReflectionProperty(Setting::class, 'memo'))->setValue(null, null);

    $this->actingAs($this->admin)
        ->patch(route('settings.update'), settingsPayload(['logo' => UploadedFile::fake()->image('dos.png')]));

    Storage::disk('public')->assertMissing($first);
    Storage::disk('public')->assertExists(Setting::get('business_logo_path'));
});

it('removes the logo when asked', function () {
    $this->actingAs($this->admin)
        ->patch(route('settings.update'), settingsPayload(['logo' => UploadedFile::fake()->image('logo.png')]));

    $path = Setting::get('business_logo_path');
    (new ReflectionProperty(Setting::class, 'memo'))->setValue(null, null);

    $this->actingAs($this->admin)
        ->patch(route('settings.update'), settingsPayload(['remove_logo' => true]));

    Storage::disk('public')->assertMissing($path);
    expect(Setting::get('business_logo_path'))->toBeNull();
});

it('rejects a webp logo', function () {
    // Ni dompdf ni PhpSpreadsheet leen webp: aceptarlo dejaria un hueco en
    // el desprendible sin explicacion visible.
    $this->actingAs($this->admin)
        ->patch(route('settings.update'), settingsPayload([
            'logo' => UploadedFile::fake()->image('logo.webp'),
        ]))->assertSessionHasErrors('logo');
});

it('saves the global earnings widget switch', function () {
    $this->actingAs($this->admin)
        ->patch(route('settings.update'), settingsPayload(['show_earnings_widget' => false]))
        ->assertRedirect();

    expect(Setting::get('show_earnings_widget'))->toBe('0');
});

it('returns the logo as a data uri', function () {
    $this->actingAs($this->admin)
        ->patch(route('settings.update'), settingsPayload([
            'business_name' => 'Perfumería Aroma',
            'logo' => UploadedFile::fake()->image('logo.png'),
        ]));

    (new ReflectionProperty(Setting::class, 'memo'))->setValue(null, null);
    $branding = Branding::current();

    expect($branding['name'])->toBe('Perfumería Aroma')
        ->and($branding['logo'])->toStartWith('data:image/png;base64,');
});

it('falls back when nothing has been configured', function () {
    $branding = Branding::current();

    expect($branding['name'])->toBe('Aroma')
        ->and($branding['nit'])->toBeNull()
        ->and($branding['logo'])->toBeNull();
});
