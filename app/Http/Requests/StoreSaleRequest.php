<?php

namespace App\Http\Requests;

use App\Enums\SupplyType;
use App\Models\Sale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Sale::class);
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.container_id' => ['required', 'integer', Rule::exists('supplies', 'id')->where('type', SupplyType::Container->value)->where('is_active', true)->whereNull('deleted_at')],
            'items.*.perfume_id' => ['required', 'integer', Rule::exists('perfumes', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'items.*.ounces' => ['required', 'numeric', 'gt:0', 'max:99999.99', 'decimal:0,2'],
            'items.*.pheromone_drops' => ['required', 'integer', 'gte:0', 'max:100000'],
            'payments' => ['required', 'array', 'min:1', 'max:10'],
            'payments.*.payment_method_id' => ['required', 'integer', Rule::exists('payment_methods', 'id')->where('is_active', true)],
            'payments.*.amount' => ['required', 'numeric', 'gt:0', 'max:9999999999.99', 'decimal:0,2'],
            'payments.*.reference' => ['nullable', 'string', 'max:50'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Agrega al menos un ítem a la venta.',
            'items.min' => 'Agrega al menos un ítem a la venta.',
            'items.*.container_id.exists' => 'El envase seleccionado no está disponible.',
            'items.*.perfume_id.exists' => 'El perfume seleccionado no está disponible.',
            'items.*.ounces.gt' => 'Ingresa una cantidad de onzas mayor a cero.',
            'payments.required' => 'Elige al menos un medio de pago.',
            'payments.min' => 'Elige al menos un medio de pago.',
            'payments.*.payment_method_id.exists' => 'El medio de pago seleccionado no está disponible.',
            'payments.*.amount.gt' => 'Cada pago debe ser mayor a cero.',
        ];
    }
}
