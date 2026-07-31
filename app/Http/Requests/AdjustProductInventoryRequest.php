<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Models\ProductInventoryItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdjustProductInventoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('adjust', ProductInventoryItem::class);
    }

    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)->whereNull('deleted_at')],
            // where('is_active', true): igual que AdjustInventoryRequest y
            // AdjustSupplyInventoryRequest. Consecuencia: para dar de baja
            // stock de un producto descontinuado hay que reactivarlo primero.
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('is_active', true)->whereNull('deleted_at')],
            // La cantidad nueva, absoluta. Cero es valido: contar el fisico y
            // encontrar que no queda ninguno es un ajuste legitimo. No se
            // admite negativa a mano: el stock solo baja de cero vendiendo.
            'quantity' => ['required', 'integer', 'gte:0', 'max:1000000'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Adjust is manager-only per ProductInventoryItemPolicy, so a Vendedor
     * never reaches this request in practice — but force their branch anyway
     * as defense in depth, mirroring AdjustSupplyInventoryRequest.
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
            'reason.required' => 'Escribe el motivo del ajuste.',
            'quantity.integer' => 'Las unidades no se parten: ingresa un número entero.',
        ];
    }
}
