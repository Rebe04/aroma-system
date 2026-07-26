<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Models\SupplyInventoryItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdjustSupplyInventoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('adjust', SupplyInventoryItem::class);
    }

    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'supply_id' => ['required', 'integer', Rule::exists('supplies', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'quantity' => ['required', 'numeric', 'gte:0', 'max:9999999999.999', 'decimal:0,3'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Adjust is manager-only per SupplyInventoryItemPolicy, so a Vendedor
     * never reaches this request in practice — but force their branch anyway
     * as defense in depth, mirroring RestockSupplyRequest.
     */
    protected function prepareForValidation(): void
    {
        if ($this->user()->role === Role::Vendedor) {
            $this->merge(['branch_id' => $this->user()->branch_id]);
        }
    }

    public function messages(): array
    {
        return ['quantity.gte' => 'La cantidad no puede ser negativa.'];
    }
}
