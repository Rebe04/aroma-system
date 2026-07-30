<?php

namespace App\Http\Requests;

use App\Models\ProductType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', ProductType::class);
    }

    public function rules(): array
    {
        return [
            // Sin whereNull('deleted_at'): el indice unico de la tabla cuenta
            // los borrados, asi que excluirlos aqui dejaria pasar un nombre
            // que la base rechaza con un 500 en vez de un mensaje de campo.
            'name' => ['required', 'string', 'max:255', Rule::unique('product_types', 'name')],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return ['name.unique' => 'Ya existe un tipo de producto con ese nombre.'];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['is_active' => $this->boolean('is_active')]);
    }
}
