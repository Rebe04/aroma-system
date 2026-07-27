<?php

use App\Enums\Role;
use App\Models\PaymentMethod;
use App\Models\SalePayment;
use App\Models\User;

// Pest expone las funciones de todos los archivos de prueba en el mismo
// espacio global, asi que el nombre lleva prefijo: `manager()` a secas se
// choca con el primer archivo futuro que quiera el mismo helper.
function paymentManager(): User
{
    return User::factory()->create(['role' => Role::Admin]);
}

it('lists payment methods for a manager', function () {
    $this->actingAs(paymentManager())->get(route('payment-methods.index'))->assertOk();
});

it('forbids a vendedor', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Vendedor]))
        ->get(route('payment-methods.index'))->assertForbidden();
});

it('creates a payment method', function () {
    $this->actingAs(paymentManager())->post(route('payment-methods.store'), [
        'name' => 'Nequi', 'sort_order' => 4, 'is_active' => true,
        'counts_as_cash' => false, 'collects_reference' => true, 'reference_required' => false,
        'surcharge_type' => null, 'surcharge_value' => null,
    ])->assertRedirect(route('payment-methods.index'));

    $method = PaymentMethod::where('name', 'Nequi')->first();
    expect($method->collects_reference)->toBeTrue()
        ->and($method->reference_required)->toBeFalse();
});

it('rejects a duplicate name', function () {
    $this->actingAs(paymentManager())->post(route('payment-methods.store'), [
        'name' => 'Efectivo', 'sort_order' => 5, 'is_active' => true,
        'counts_as_cash' => false, 'collects_reference' => false, 'reference_required' => false,
    ])->assertSessionHasErrors('name');
});

it('rejects requiring a reference the method never collects', function () {
    $this->actingAs(paymentManager())->post(route('payment-methods.store'), [
        'name' => 'Bono', 'sort_order' => 5, 'is_active' => true,
        'counts_as_cash' => false, 'collects_reference' => false, 'reference_required' => true,
    ])->assertSessionHasErrors('reference_required');

    expect(PaymentMethod::where('name', 'Bono')->exists())->toBeFalse();
});

it('requires a value when a surcharge type is chosen', function () {
    $this->actingAs(paymentManager())->post(route('payment-methods.store'), [
        'name' => 'Bono', 'sort_order' => 5, 'is_active' => true,
        'counts_as_cash' => false, 'collects_reference' => false, 'reference_required' => false,
        'surcharge_type' => 'porcentual', 'surcharge_value' => null,
    ])->assertSessionHasErrors('surcharge_value');
});

it('caps a percentage surcharge at 100', function () {
    $this->actingAs(paymentManager())->post(route('payment-methods.store'), [
        'name' => 'Bono', 'sort_order' => 5, 'is_active' => true,
        'counts_as_cash' => false, 'collects_reference' => false, 'reference_required' => false,
        'surcharge_type' => 'porcentual', 'surcharge_value' => 101,
    ])->assertSessionHasErrors('surcharge_value');
});

it('accepts a fixed surcharge above 100', function () {
    $this->actingAs(paymentManager())->post(route('payment-methods.store'), [
        'name' => 'Bono', 'sort_order' => 5, 'is_active' => true,
        'counts_as_cash' => false, 'collects_reference' => false, 'reference_required' => false,
        'surcharge_type' => 'fijo', 'surcharge_value' => 2000,
    ])->assertRedirect(route('payment-methods.index'));

    expect((float) PaymentMethod::where('name', 'Bono')->value('surcharge_value'))->toBe(2000.00);
});

it('updates a payment method and lets it keep its own name', function () {
    $method = PaymentMethod::factory()->create(['name' => 'Nequi']);

    $this->actingAs(paymentManager())->put(route('payment-methods.update', $method), [
        'name' => 'Nequi', 'sort_order' => 7, 'is_active' => false,
        'counts_as_cash' => false, 'collects_reference' => false, 'reference_required' => false,
    ])->assertRedirect(route('payment-methods.index'));

    expect($method->fresh()->is_active)->toBeFalse()
        ->and($method->fresh()->sort_order)->toBe(7);
});

it('deletes an unused payment method', function () {
    $method = PaymentMethod::factory()->create();

    $this->actingAs(paymentManager())->delete(route('payment-methods.destroy', $method))
        ->assertRedirect(route('payment-methods.index'));

    expect(PaymentMethod::find($method->id))->toBeNull();
});

it('refuses to delete a payment method that already has sales', function () {
    $method = PaymentMethod::factory()->create();
    SalePayment::factory()->create(['payment_method_id' => $method->id]);

    $this->actingAs(paymentManager())->delete(route('payment-methods.destroy', $method));

    expect(PaymentMethod::find($method->id))->not->toBeNull()
        ->and(session('error'))->toContain('Desactívalo');
});
