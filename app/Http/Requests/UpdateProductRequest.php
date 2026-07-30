<?php

namespace App\Http\Requests;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('product'));
    }

    public function rules(): array
    {
        return [
            // Sin whereNull('deleted_at'): ver la nota de
            // StoreProductTypeRequest. La consecuencia asumida es que el SKU
            // de un producto borrado queda tomado; es visible y explicable,
            // mientras que un 500 no.
            'sku' => ['nullable', 'string', 'max:50', Rule::unique('products', 'sku')->ignore($this->route('product'))],
            'product_type_id' => ['required', 'integer', Rule::exists('product_types', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price' => ['required', 'numeric', 'gte:0', 'max:9999999999.99', 'decimal:0,2'],
            'commission_per_unit' => ['required', 'numeric', 'gte:0', 'max:9999999999.99', 'decimal:0,2'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'sku.unique' => 'Ya existe un producto con ese código.',
            'product_type_id.required' => 'Elige un tipo de producto.',
            'product_type_id.exists' => 'El tipo de producto seleccionado no está disponible.',
            'price.gte' => 'El precio no puede ser negativo.',
            'commission_per_unit.gte' => 'La comisión no puede ser negativa.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_active' => $this->boolean('is_active'),
            // Un SKU en blanco es "sin codigo", no la cadena vacia: sin esto,
            // dos productos sin codificar chocarian contra el indice unico.
            'sku' => trim((string) $this->input('sku')) === '' ? null : trim((string) $this->input('sku')),
        ]);
    }
}
