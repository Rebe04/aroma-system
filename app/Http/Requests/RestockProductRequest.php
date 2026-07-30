<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Models\ProductInventoryItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RestockProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('restock', ProductInventoryItem::class);
    }

    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('is_active', true)->whereNull('deleted_at')],
            // Entero: las unidades no se parten. 2,5 frascos no existe.
            'quantity' => ['required', 'integer', 'gt:0', 'max:1000000'],
        ];
    }

    /**
     * Un Vendedor solo reabastece su propia sucursal. Se pisa la sucursal
     * enviada con la suya antes de validar, para que una peticion armada a
     * mano no pueda tocar otra. Admin y Super conservan la que mandaron.
     */
    protected function prepareForValidation(): void
    {
        if ($this->user()->role === Role::Vendedor) {
            $this->merge(['branch_id' => $this->user()->branch_id]);
        }
    }

    public function messages(): array
    {
        return [
            'quantity.gt' => 'Ingresa una cantidad mayor a cero.',
            'quantity.integer' => 'Las unidades no se parten: ingresa un número entero.',
        ];
    }
}
