<?php

namespace App\Http\Requests;

use App\Models\Perfume;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePerfumeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Perfume::class);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
            'ounces' => ['nullable', 'numeric', 'gt:0', 'max:99999.99', 'decimal:0,2'],
            'branch_id' => ['nullable', 'required_with:ounces', 'integer', Rule::exists('branches', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('is_active', true)->whereNull('deleted_at')],
        ];
    }

    public function messages(): array
    {
        return [
            'ounces.gt' => 'Ingresa una cantidad de onzas mayor a cero.',
            'branch_id.required_with' => 'Elige la sucursal para el stock inicial.',
            'category_id.required' => 'Elige una categoría.',
            'category_id.exists' => 'La categoría seleccionada no está disponible.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_active' => $this->boolean('is_active'),
            'ounces' => $this->input('ounces') === '' ? null : $this->input('ounces'),
            'branch_id' => $this->input('branch_id') === '' ? null : $this->input('branch_id'),
        ]);
    }
}
