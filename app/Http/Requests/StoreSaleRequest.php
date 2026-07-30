<?php

namespace App\Http\Requests;

use App\Enums\SupplyType;
use App\Models\Sale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Sale::class);
    }

    public function rules(): array
    {
        return [
            // items y products son opcionales por separado: dejar items en
            // required impediria una venta de solo productos. Que el carrito
            // no venga vacio lo exige after().
            'items' => ['nullable', 'array', 'max:100'],
            'items.*.container_id' => ['required', 'integer', Rule::exists('supplies', 'id')->where('type', SupplyType::Container->value)->where('is_active', true)->whereNull('deleted_at')],
            'items.*.perfume_id' => ['required', 'integer', Rule::exists('perfumes', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'items.*.ounces' => ['required', 'numeric', 'gt:0', 'max:99999.99', 'decimal:0,2'],
            'items.*.pheromone_drops' => ['required', 'integer', 'gte:0', 'max:100000'],
            'products' => ['nullable', 'array', 'max:100'],
            'products.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'products.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'payments' => ['required', 'array', 'min:1', 'max:10'],
            'payments.*.payment_method_id' => ['required', 'integer', Rule::exists('payment_methods', 'id')->where('is_active', true)],
            'payments.*.amount' => ['required', 'numeric', 'gt:0', 'max:9999999999.99', 'decimal:0,2'],
            'payments.*.reference' => ['nullable', 'string', 'max:50'],
        ];
    }

    /**
     * La union de las dos mitades tiene que traer al menos una linea.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                // is_array antes de comparar: las callbacks de after() corren
                // aunque las reglas de arriba hayan fallado, asi que un
                // "items=hola" armado a mano llegaria hasta aqui.
                $hasItems = is_array($this->input('items')) && $this->input('items') !== [];
                $hasProducts = is_array($this->input('products')) && $this->input('products') !== [];

                if (! $hasItems && ! $hasProducts) {
                    $validator->errors()->add('items', 'Agrega al menos un ítem a la venta.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'items.*.container_id.exists' => 'El envase seleccionado no está disponible.',
            'items.*.perfume_id.exists' => 'El perfume seleccionado no está disponible.',
            'items.*.ounces.gt' => 'Ingresa una cantidad de onzas mayor a cero.',
            'products.*.product_id.exists' => 'El producto seleccionado no está disponible.',
            'products.*.quantity.min' => 'Ingresa al menos una unidad.',
            'products.*.quantity.integer' => 'Las unidades no se parten: ingresa un número entero.',
            'payments.required' => 'Elige al menos un medio de pago.',
            'payments.min' => 'Elige al menos un medio de pago.',
            'payments.*.payment_method_id.exists' => 'El medio de pago seleccionado no está disponible.',
            'payments.*.amount.gt' => 'Cada pago debe ser mayor a cero.',
        ];
    }
}
